<?php

namespace App\Services\Budget;

use App\Models\BudgetLedgerEntry;
use App\Models\BudgetLine;
use App\Models\CreditReservation;
use Illuminate\Support\Facades\DB;

class BudgetLedgerService
{
    /**
     * Soldes d'une ligne budgétaire calculés depuis le grand livre et les réservations.
     *
     * @return array{revised: float, engaged: float, paid: float, executed: float, reserved: float, available: float, overrun: float, is_overrun: bool, engagement_rate: float}
     */
    public function lineBalances(BudgetLine $line): array
    {
        $revised = (float) ($line->allocation?->revised_amount ?? 0);

        $engaged = (float) BudgetLedgerEntry::query()
            ->where('budget_line_id', $line->id)
            ->where('entry_type', 'engagement')
            ->sum('debit');

        $paid = (float) BudgetLedgerEntry::query()
            ->where('budget_line_id', $line->id)
            ->where('entry_type', 'payment')
            ->sum('debit');

        $executed = $engaged;

        $reserved = (float) CreditReservation::query()
            ->where('budget_line_id', $line->id)
            ->where('status', 'active')
            ->selectRaw('SUM(amount - released_amount) as net')
            ->value('net') ?? 0;

        $movementsOut = (float) BudgetLedgerEntry::query()
            ->where('budget_line_id', $line->id)
            ->where('entry_type', 'transfer_out')
            ->sum('debit');

        $movementsIn = (float) BudgetLedgerEntry::query()
            ->where('budget_line_id', $line->id)
            ->where('entry_type', 'transfer_in')
            ->sum('credit');

        $rawAvailable = $revised - $executed - $reserved - $movementsOut + $movementsIn;
        $available = max(0, $rawAvailable);
        // Dépassement rendu explicite (au lieu d'être masqué par le plancher à 0) :
        // part de crédit consommée au-delà du révisé.
        $overrun = max(0, -$rawAvailable);

        $engagementRate = $revised > 0 ? round(($executed / $revised) * 100, 2) : 0;

        return [
            'revised' => $revised,
            'engaged' => $engaged,
            'paid' => $paid,
            'executed' => $executed,
            'reserved' => $reserved,
            'available' => $available,
            'overrun' => $overrun,
            'is_overrun' => $overrun > 0,
            'engagement_rate' => $engagementRate,
        ];
    }

    /** @return array{adopted: float, revised: float, engaged: float, paid: float, executed: float, reserved: float, available: float} */
    public function versionTotals(string $budgetVersionId): array
    {
        $lines = BudgetLine::query()
            ->where('budget_version_id', $budgetVersionId)
            ->with('allocation')
            ->get();

        $adopted = $lines->sum(fn ($l) => (float) ($l->allocation?->original_amount ?? 0));
        $revised = $lines->sum(fn ($l) => (float) ($l->allocation?->revised_amount ?? 0));
        $engaged = 0;
        $paid = 0;
        $executed = 0;
        $reserved = 0;
        $available = 0;

        foreach ($lines as $line) {
            $b = $this->lineBalances($line);
            $engaged += $b['engaged'];
            $paid += $b['paid'];
            $executed += $b['executed'];
            $reserved += $b['reserved'];
            $available += $b['available'];
        }

        return compact('adopted', 'revised', 'engaged', 'paid', 'executed', 'reserved', 'available');
    }

    /**
     * Totaux budgétaires partitionnés « hors PAP / PAP / global » pour une version.
     * Le budget PAP = lignes dont pap_item_id est renseigné ; hors PAP = le reste.
     * Calcul par agrégation SQL (performant) directement depuis la base.
     *
     * @return array{hors_pap: array<string,float>, pap: array<string,float>, global: array<string,float>}
     */
    public function partitionedTotals(string $budgetVersionId): array
    {
        $isPapExpr = 'CASE WHEN budget_lines.pap_item_id IS NOT NULL THEN 1 ELSE 0 END';

        $alloc = DB::table('budget_allocations')
            ->join('budget_lines', 'budget_lines.id', '=', 'budget_allocations.budget_line_id')
            ->where('budget_lines.budget_version_id', $budgetVersionId)
            ->selectRaw("$isPapExpr as is_pap")
            ->selectRaw('SUM(budget_allocations.revised_amount) as revised, SUM(budget_allocations.original_amount) as adopted')
            ->groupByRaw($isPapExpr)
            ->get();

        $ledger = DB::table('budget_ledger_entries')
            ->join('budget_lines', 'budget_lines.id', '=', 'budget_ledger_entries.budget_line_id')
            ->where('budget_lines.budget_version_id', $budgetVersionId)
            ->selectRaw("$isPapExpr as is_pap, budget_ledger_entries.entry_type")
            ->selectRaw('SUM(budget_ledger_entries.debit) as debit, SUM(budget_ledger_entries.credit) as credit')
            ->groupByRaw("$isPapExpr, budget_ledger_entries.entry_type")
            ->get()
            ->map(fn ($r) => (object) ['is_pap' => (int) $r->is_pap, 'entry_type' => $r->entry_type, 'debit' => (float) $r->debit, 'credit' => (float) $r->credit]);

        $reservations = DB::table('credit_reservations')
            ->join('budget_lines', 'budget_lines.id', '=', 'credit_reservations.budget_line_id')
            ->where('budget_lines.budget_version_id', $budgetVersionId)
            ->where('credit_reservations.status', 'active')
            ->selectRaw("$isPapExpr as is_pap")
            ->selectRaw('SUM(credit_reservations.amount - credit_reservations.released_amount) as reserved')
            ->groupByRaw($isPapExpr)
            ->get();

        $partition = function (int $isPap) use ($alloc, $ledger, $reservations): array {
            $a = $alloc->first(fn ($r) => (int) $r->is_pap === $isPap);
            $revised = (float) ($a->revised ?? 0);
            $adopted = (float) ($a->adopted ?? 0);

            $led = $ledger->where('is_pap', $isPap);
            $sum = fn (string $type, string $col) => (float) $led->where('entry_type', $type)->sum($col);
            $engaged = $sum('engagement', 'debit');
            $paid = $sum('payment', 'debit');
            $transferOut = $sum('transfer_out', 'debit');
            $transferIn = $sum('transfer_in', 'credit');
            $executed = $engaged;

            $r = $reservations->first(fn ($x) => (int) $x->is_pap === $isPap);
            $reserved = (float) ($r->reserved ?? 0);

            $available = max(0, $revised - $executed - $reserved - $transferOut + $transferIn);
            $rate = $revised > 0 ? round(($executed / $revised) * 100, 2) : 0.0;

            return compact('adopted', 'revised', 'engaged', 'paid', 'executed', 'reserved', 'available', 'rate');
        };

        $horsPap = $partition(0);
        $pap = $partition(1);

        $global = [];
        foreach (['adopted', 'revised', 'engaged', 'paid', 'executed', 'reserved', 'available'] as $k) {
            $global[$k] = $horsPap[$k] + $pap[$k];
        }
        $global['rate'] = $global['revised'] > 0 ? round(($global['executed'] / $global['revised']) * 100, 2) : 0.0;

        return ['hors_pap' => $horsPap, 'pap' => $pap, 'global' => $global];
    }

    public function postOpeningEntry(BudgetLine $line, float $amount, string $reference): BudgetLedgerEntry
    {
        $line->loadMissing('version.budget');

        return BudgetLedgerEntry::query()->create([
            'exercise_id' => $line->version->budget->exercise_id,
            'budget_line_id' => $line->id,
            'entry_type' => 'opening',
            'business_date' => now()->toDateString(),
            'credit' => $amount,
            'debit' => 0,
            'source_type' => BudgetLine::class,
            'source_id' => $line->id,
            'reference' => $reference,
        ]);
    }

    public function postMovementEntries(
        BudgetLine $source,
        BudgetLine $target,
        float $amount,
        string $reference,
        string $movementId
    ): void {
        $source->loadMissing('version.budget');
        $exerciseId = $source->version->budget->exercise_id;

        BudgetLedgerEntry::query()->create([
            'exercise_id' => $exerciseId,
            'budget_line_id' => $source->id,
            'entry_type' => 'transfer_out',
            'business_date' => now()->toDateString(),
            'debit' => $amount,
            'credit' => 0,
            'source_type' => 'budget_movement',
            'source_id' => $movementId,
            'reference' => $reference,
        ]);

        BudgetLedgerEntry::query()->create([
            'exercise_id' => $exerciseId,
            'budget_line_id' => $target->id,
            'entry_type' => 'transfer_in',
            'business_date' => now()->toDateString(),
            'debit' => 0,
            'credit' => $amount,
            'source_type' => 'budget_movement',
            'source_id' => $movementId,
            'reference' => $reference,
        ]);

        $source->allocation?->decrement('revised_amount', $amount);
        $targetAllocation = $target->allocation;
        if ($targetAllocation) {
            $targetAllocation->increment('revised_amount', $amount);
        }
    }

    public function postEngagementEntry(
        BudgetLine $line,
        float $amount,
        string $reference,
        string $sourceType,
        string $sourceId
    ): BudgetLedgerEntry {
        $line->loadMissing('version.budget');

        return BudgetLedgerEntry::query()->create([
            'exercise_id' => $line->version->budget->exercise_id,
            'budget_line_id' => $line->id,
            'entry_type' => 'engagement',
            'business_date' => now()->toDateString(),
            'debit' => $amount,
            'credit' => 0,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'reference' => $reference,
        ]);
    }

    public function postPaymentEntry(
        BudgetLine $line,
        float $amount,
        string $reference,
        string $sourceType,
        string $sourceId
    ): BudgetLedgerEntry {
        $line->loadMissing('version.budget');

        return BudgetLedgerEntry::query()->create([
            'exercise_id' => $line->version->budget->exercise_id,
            'budget_line_id' => $line->id,
            'entry_type' => 'payment',
            'business_date' => now()->toDateString(),
            'debit' => $amount,
            'credit' => 0,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'reference' => $reference,
        ]);
    }
}
