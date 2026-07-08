<?php

namespace App\Services\Expenditure;

use App\Enums\EngagementType;
use App\Models\BudgetLine;
use App\Models\Commitment;
use App\Models\CommitmentLine;
use App\Models\DocumentLink;
use App\Models\DocumentType;
use App\Models\Need;
use App\Models\ThirdParty;
use App\Models\User;
use App\Notifications\CommitmentDecisionNotification;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Expenditure\Concerns\GeneratesDocumentReference;
use App\Services\ThirdParty\ThirdPartyRiskService;
use App\Services\Workflow\SodService;
use App\Services\Workflow\WorkflowCoordinator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class CommitmentService
{
    use GeneratesDocumentReference;

    public function __construct(
        private readonly CreditReservationService $reservationService,
        private readonly BudgetLedgerService $ledger,
        private readonly WorkflowCoordinator $workflow,
        private readonly SodService $sod,
    ) {}

    public function generateReference(int $fiscalYear): string
    {
        return $this->nextReference(Commitment::class, 'ENG', $fiscalYear);
    }

    /**
     * Crée un engagement à partir d'un besoin approuvé. Supporte les ENGAGEMENTS PARTIELS
     * (Lot 5) : un même besoin peut engendrer plusieurs engagements tant que le cumul net des
     * engagements actifs ne dépasse pas le montant validé du besoin. Le premier engagement
     * couvrant la totalité reste « initial » (lignes reprises du besoin) ; un engagement partiel
     * ou complémentaire porte une ligne unique du montant demandé, rattachée à l'engagement initial.
     *
     * @param  float|null  $amount  montant à engager (null = solde restant à engager)
     */
    public function createFromNeed(Need $need, string $thirdPartyId, string $userId, ?float $amount = null, ?string $parentId = null, string $kind = 'initial'): Commitment
    {
        if ($need->status !== 'approved') {
            throw ValidationException::withMessages(['need' => 'Le besoin doit être approuvé avant engagement.']);
        }

        if (! $need->budget_line_id) {
            throw ValidationException::withMessages(['budget_line_id' => 'Imputation budgétaire requise sur le besoin.']);
        }

        // Référentiel Tiers : le fournisseur/bénéficiaire doit être éligible (validé/actif/qualifié) et
        // non bloqué avant tout engagement (un tiers non validé/bloqué n'est pas sélectionnable).
        app(ThirdPartyRiskService::class)->assertUsable(ThirdParty::query()->findOrFail($thirdPartyId));

        // Homogénéité de devise : le contrôle du disponible n'a de sens que si le besoin et la
        // ligne budgétaire d'imputation sont dans la même devise (pas de conversion implicite).
        $budgetLine = BudgetLine::query()->find($need->budget_line_id);
        if ($budgetLine && $need->currency_id && $budgetLine->currency_id !== $need->currency_id) {
            throw ValidationException::withMessages([
                'currency' => 'La devise du besoin diffère de celle de la ligne budgétaire d\'imputation.',
            ]);
        }

        return DB::transaction(function () use ($need, $thirdPartyId, $userId, $amount, $parentId, $kind) {
            // Verrou : sérialise les créations concurrentes (double-clic, deux opérateurs) pour que
            // le contrôle du cumul engagé ≤ montant du besoin reste fiable.
            $need = Need::query()->whereKey($need->getKey())->lockForUpdate()->firstOrFail();

            if ($need->status !== 'approved') {
                throw ValidationException::withMessages(['need' => 'Le besoin doit être approuvé avant engagement.']);
            }

            // Cumul des engagements actifs déjà passés sur ce besoin → solde restant à engager.
            $needTotal = (float) $need->estimated_amount;
            $committed = $this->committedAmount($need);
            $remaining = round($needTotal - $committed, 4);
            if ($remaining <= 0.0001) {
                throw ValidationException::withMessages(['need' => 'Ce besoin est déjà entièrement engagé.']);
            }

            $engageAmount = $amount !== null ? round((float) $amount, 4) : $remaining;
            if ($engageAmount <= 0 || $engageAmount > $remaining + 0.0001) {
                throw ValidationException::withMessages([
                    'amount' => 'Montant à engager invalide (reste à engager : '.number_format($remaining, 0, ',', ' ').').',
                ]);
            }

            // Un engagement « initial » reprend fidèlement les lignes du besoin ; il n'est possible
            // que s'il couvre la totalité et qu'aucun autre engagement n'existe encore.
            $isFullInitial = $committed <= 0.0001 && abs($engageAmount - $needTotal) < 0.01;
            $kind = $isFullInitial ? 'initial' : ($kind === 'initial' ? 'partial' : $kind);

            $need->load('lines', 'exercise');

            // Cohérence devise des imputations par ligne : une ligne imputée sur une autre ligne
            // budgétaire doit rester dans la devise du besoin (pas de conversion implicite).
            $lineBudgetIds = $need->lines->pluck('budget_line_id')->filter()->unique();
            if ($lineBudgetIds->isNotEmpty() && $need->currency_id) {
                $mismatch = BudgetLine::query()
                    ->whereIn('id', $lineBudgetIds)
                    ->where('currency_id', '!=', $need->currency_id)
                    ->exists();
                if ($mismatch) {
                    throw ValidationException::withMessages([
                        'currency' => 'Une imputation de ligne utilise une devise différente de celle du besoin.',
                    ]);
                }
            }

            $commitment = Commitment::query()->create([
                'exercise_id' => $need->exercise_id,
                'need_id' => $need->id,
                'parent_commitment_id' => $parentId,
                'engagement_kind' => $kind,
                // Reprise sans ressaisie des données du besoin validé (objet, imputation PAP).
                'subject' => $need->subject,
                'pap_item_id' => $need->pap_item_id,
                'pap_status' => $need->pap_status,
                'third_party_id' => $thirdPartyId,
                'reference' => $this->generateReference($need->exercise->fiscal_year),
                'commitment_type' => 'administrative',
                'commitment_date' => now()->toDateString(),
                'total_amount' => $engageAmount,
                // Décomposition financière initiale (HT = TTC = net tant qu'aucune taxe n'est saisie).
                'amount_ht' => $engageAmount,
                'amount_ttc' => $engageAmount,
                'net_amount' => $engageAmount,
                'currency_id' => $need->currency_id,
                'status' => 'draft',
                'current_step' => 1,
                'created_by' => $userId,
                'manager_id' => $userId,
            ]);

            if ($isFullInitial) {
                foreach ($need->lines as $needLine) {
                    // Imputation par ligne (Lot 3) : la ligne conserve sa propre imputation si elle
                    // en a une, sinon elle hérite de l'imputation d'en-tête du besoin.
                    CommitmentLine::query()->create([
                        'commitment_id' => $commitment->id,
                        'need_line_id' => $needLine->id,
                        'budget_line_id' => $needLine->budget_line_id ?? $need->budget_line_id,
                        'description' => $needLine->description,
                        'amount' => $needLine->estimated_amount,
                        'status' => 'active',
                    ]);
                }
            } else {
                // Engagement partiel/complémentaire : une ligne synthétique du montant demandé,
                // imputée sur la ligne d'en-tête du besoin.
                $label = $kind === 'complement' ? 'Engagement complémentaire' : 'Engagement partiel';
                CommitmentLine::query()->create([
                    'commitment_id' => $commitment->id,
                    'need_line_id' => null,
                    'budget_line_id' => $need->budget_line_id,
                    'description' => $label.' — '.$need->subject,
                    'amount' => $engageAmount,
                    'status' => 'active',
                ]);
            }

            $this->workflow->transition($commitment, 'WF-COMMITMENT', null, 'draft', 'created', 'info_generales', 'commitments.create');

            return $commitment->load(['lines', 'thirdParty', 'need']);
        });
    }

    /**
     * Transforme automatiquement un besoin validé en engagement « à traiter » : reprise des données,
     * des lignes et des pièces jointes. Idempotent (un seul engagement à traiter par besoin).
     */
    public function spawnFromApprovedNeed(Need $need, string $userId): Commitment
    {
        if ($need->status !== 'approved') {
            throw ValidationException::withMessages(['need' => 'Seul un besoin approuvé peut être transformé en engagement.']);
        }

        if (! $need->budget_line_id) {
            throw ValidationException::withMessages(['budget_line_id' => 'Imputation budgétaire requise sur le besoin.']);
        }

        return DB::transaction(function () use ($need, $userId) {
            $need = Need::query()->whereKey($need->getKey())->lockForUpdate()->firstOrFail();

            $existing = Commitment::query()
                ->where('need_id', $need->id)
                ->whereNotIn('status', ['cancelled', 'rejected', 'visa_refused'])
                ->first();

            if ($existing) {
                return $existing->load(['lines', 'need']);
            }

            if ($this->committedAmount($need) > 0.0001) {
                throw ValidationException::withMessages(['need' => 'Ce besoin possède déjà un engagement actif.']);
            }

            $need->load('lines', 'exercise', 'documentLinks');

            $budgetLine = BudgetLine::query()->find($need->budget_line_id);
            if ($budgetLine && $need->currency_id && $budgetLine->currency_id !== $need->currency_id) {
                throw ValidationException::withMessages([
                    'currency' => 'La devise du besoin diffère de celle de la ligne budgétaire d\'imputation.',
                ]);
            }

            $engageAmount = (float) $need->estimated_amount;

            $commitment = Commitment::query()->create([
                'exercise_id' => $need->exercise_id,
                'need_id' => $need->id,
                'engagement_kind' => 'initial',
                'subject' => $need->subject,
                'pap_item_id' => $need->pap_item_id,
                'pap_status' => $need->pap_status,
                'third_party_id' => null,
                'reference' => $this->generateReference($need->exercise->fiscal_year),
                'commitment_type' => 'administrative',
                'commitment_date' => now()->toDateString(),
                'total_amount' => $engageAmount,
                'amount_ht' => $engageAmount,
                'amount_ttc' => $engageAmount,
                'net_amount' => $engageAmount,
                'currency_id' => $need->currency_id,
                'status' => 'to_process',
                'current_step' => 1,
                'created_by' => $userId,
                'manager_id' => $need->requester_id,
            ]);

            foreach ($need->lines as $needLine) {
                CommitmentLine::query()->create([
                    'commitment_id' => $commitment->id,
                    'need_line_id' => $needLine->id,
                    'budget_line_id' => $needLine->budget_line_id ?? $need->budget_line_id,
                    'description' => $needLine->description,
                    'amount' => $needLine->estimated_amount,
                    'status' => 'active',
                ]);
            }

            foreach ($need->documentLinks as $link) {
                DocumentLink::query()->create([
                    'document_id' => $link->document_id,
                    'entity_type' => 'Commitment',
                    'entity_id' => $commitment->id,
                    'relation_type' => $link->relation_type,
                    'is_mandatory' => $link->is_mandatory,
                ]);
            }

            $this->workflow->transition($commitment, 'WF-COMMITMENT', null, 'to_process', 'spawn_from_need', 'info_generales', null, 'commitments.create');

            $this->notifyCommitmentHandlers($commitment);

            return $commitment->load(['lines', 'need']);
        });
    }

    /** Notifie les gestionnaires habilités à traiter le nouvel engagement. */
    private function notifyCommitmentHandlers(Commitment $commitment): void
    {
        $handlers = User::query()
            ->where('status', 'active')
            ->permission('commitments.create')
            ->get();

        if ($handlers->isEmpty()) {
            return;
        }

        Notification::send(
            $handlers,
            new CommitmentDecisionNotification(
                $commitment->reference,
                'to_process',
                "Engagement à traiter généré depuis le besoin {$commitment->need?->reference}."
            )
        );
    }

    /**
     * Cumul NET des engagements actifs déjà passés sur un besoin (total − dégagements), en
     * excluant les engagements annulés/rejetés/refusés. Sert au contrôle « cumul ≤ montant validé ».
     */
    public function committedAmount(Need $need): float
    {
        return (float) Commitment::query()
            ->where('need_id', $need->id)
            ->whereNotIn('status', ['cancelled', 'rejected', 'visa_refused'])
            ->selectRaw('COALESCE(SUM(total_amount - reduced_amount), 0) as net')
            ->value('net');
    }

    /** Solde du besoin restant à engager (montant validé − cumul net des engagements actifs). */
    public function remainingToCommit(Need $need): float
    {
        return round((float) $need->estimated_amount - $this->committedAmount($need), 4);
    }

    /**
     * ENGAGEMENT COMPLÉMENTAIRE (Lot 5) : engagement additionnel rattaché à un engagement initial,
     * dans la limite du solde du besoin restant à engager. Modélisé comme un engagement partiel
     * « complement » lié au parent, à préparer et viser selon le circuit normal.
     */
    public function createComplement(Commitment $parent, string $userId, ?float $amount = null): Commitment
    {
        $parent->loadMissing('need');
        if (! $parent->need) {
            throw ValidationException::withMessages(['need' => 'Engagement sans besoin rattaché.']);
        }

        return $this->createFromNeed($parent->need, $parent->third_party_id, $userId, $amount, $parent->id, 'complement');
    }

    /**
     * RÉDUCTION / DÉGAGEMENT (Lot 5) : réduit le montant engagé d'un engagement visé et DÉGAGE
     * le crédit correspondant (écriture d'engagement négative → le disponible remonte). Le
     * total_amount d'origine reste immuable ; la réduction est tracée dans reduced_amount.
     * Règle : on ne peut pas descendre sous le montant déjà liquidé.
     */
    public function reduce(Commitment $commitment, float $newAmount, string $userId, string $reason): Commitment
    {
        if ($commitment->status !== 'approved') {
            throw ValidationException::withMessages(['status' => 'Seul un engagement visé peut être réduit ou dégagé.']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de réduction est obligatoire.']);
        }

        $effective = $commitment->netEngagedAmount();
        $newAmount = round((float) $newAmount, 4);
        if ($newAmount < 0 || $newAmount >= $effective - 0.0001) {
            throw ValidationException::withMessages(['amount' => 'Le nouveau montant doit être strictement inférieur au montant engagé.']);
        }

        $liquidated = (float) $commitment->liquidations()->whereNotIn('status', ['rejected', 'cancelled'])->sum('net_amount');
        if ($newAmount < $liquidated - 0.0001) {
            throw ValidationException::withMessages([
                'amount' => 'La réduction ne peut pas ramener l\'engagement sous le montant déjà liquidé ('.number_format($liquidated, 0, ',', ' ').').',
            ]);
        }

        $released = round($effective - $newAmount, 4);

        return DB::transaction(function () use ($commitment, $released, $userId, $reason) {
            $commitment = Commitment::query()->whereKey($commitment->getKey())->lockForUpdate()->firstOrFail();
            if ($commitment->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'Engagement non éligible à la réduction (déjà traité).']);
            }
            $commitment->load('lines.budgetLine');

            // Répartit le dégagement au prorata des lignes et poste des écritures d'engagement
            // NÉGATIVES → l'engagé de la ligne budgétaire diminue, le disponible remonte.
            $lines = $commitment->lines->values();
            $totalLines = (float) $lines->sum('amount');
            $distributed = 0.0;
            $last = $lines->count() - 1;
            foreach ($lines as $i => $line) {
                $share = $i === $last
                    ? round($released - $distributed, 4)
                    : round($released * ((float) $line->amount / $totalLines), 4);
                $distributed = round($distributed + $share, 4);
                if ($share <= 0 || ! $line->budgetLine) {
                    continue;
                }
                $this->ledger->postEngagementEntry(
                    $line->budgetLine,
                    -$share,
                    'DEG-'.$commitment->reference,
                    Commitment::class,
                    $commitment->id
                );
            }

            $old = $commitment->status;
            $commitment->update([
                'reduced_amount' => round((float) $commitment->reduced_amount + $released, 4),
                'status' => 'reduced',
                'reduced_at' => now(),
                'reduced_by' => $userId,
                'reduction_reason' => $reason,
            ]);
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, 'reduced', 'reduce', null, 'commitments.validate', null, $reason);

            return $commitment->fresh(['lines', 'need']);
        });
    }

    /**
     * Enregistre l'ENGAGEMENT ADMINISTRATIF : décision interne autorisant la dépense (mode
     * d'acquisition, autorité compétente, note justificative). Composante distincte des
     * engagements juridique et comptable ; se prend tant que le dossier n'est pas soumis.
     *
     * @param  array{acquisition_mode?: ?string, engagement_type?: ?string, authority_id?: ?string, description?: ?string}  $data
     */
    public function recordAdministrative(Commitment $commitment, array $data, string $userId): Commitment
    {
        if (! in_array($commitment->status, ['draft', 'reserved', 'in_control', 'returned'], true)) {
            throw ValidationException::withMessages(['status' => 'La décision administrative se prend avant la soumission au visa.']);
        }

        return DB::transaction(function () use ($commitment, $data, $userId) {
            $commitment->update([
                'acquisition_mode' => $data['acquisition_mode'] ?? $commitment->acquisition_mode,
                // Type d'engagement (Lot 6) : détermine les pièces justificatives obligatoires.
                'engagement_type' => $data['engagement_type'] ?? $commitment->engagement_type,
                'authority_id' => $data['authority_id'] ?? $commitment->authority_id,
                'description' => $data['description'] ?? $commitment->description,
                'administrative_at' => now(),
                'manager_id' => $commitment->manager_id ?? $userId,
            ]);

            return $commitment->fresh();
        });
    }

    /**
     * PIÈCES JUSTIFICATIVES CONDITIONNELLES (Lot 6) : types de documents obligatoires pour le type
     * d'engagement retenu. Retourne une collection vide si aucun type d'engagement n'est fixé.
     *
     * @return Collection<int, DocumentType>
     */
    public function requiredDocumentTypes(Commitment $commitment): Collection
    {
        $type = EngagementType::tryFrom((string) $commitment->engagement_type);
        if (! $type) {
            return collect();
        }

        $codes = $type->requiredDocumentCodes();
        if ($codes === []) {
            return collect();
        }

        return DocumentType::query()->whereIn('code', $codes)->get();
    }

    /**
     * Pièces obligatoires MANQUANTES : types requis dont aucun document du bon code n'est encore
     * rattaché à l'engagement (GED). Base du contrôle bloquant au visa et de la checklist UI.
     *
     * @return Collection<int, DocumentType>
     */
    public function missingRequiredDocuments(Commitment $commitment): Collection
    {
        $required = $this->requiredDocumentTypes($commitment);
        if ($required->isEmpty()) {
            return collect();
        }

        // Codes des types de documents effectivement attachés à l'engagement (via la GED).
        $providedCodes = DocumentType::query()
            ->whereHas('documents.links', function ($q) use ($commitment) {
                $q->where('entity_type', 'Commitment')->where('entity_id', $commitment->getKey());
            })
            ->pluck('code')
            ->all();

        return $required->reject(fn (DocumentType $t) => in_array($t->code, $providedCodes, true))->values();
    }

    /**
     * Décomposition financière calculée CÔTÉ SERVEUR (Lot 4) : à partir du montant engagé HT
     * (base = total des lignes), applique le taux de TVA puis retenues, avances, remises et
     * pénalités pour obtenir TTC et net prévisionnel. Se saisit avant le visa (données figées
     * ensuite par l'immuabilité). Le montant ENGAGÉ au budget reste le HT (cohérent avec le besoin).
     *
     * @param  array{tva_rate?: float|int, deductions_amount?: float|int, advances_amount?: float|int, discounts_amount?: float|int, penalties_amount?: float|int, exchange_rate?: float|int|null}  $data
     */
    public function updateFinancials(Commitment $commitment, array $data, string $userId): Commitment
    {
        if (! in_array($commitment->status, ['draft', 'reserved', 'in_control', 'returned'], true)) {
            throw ValidationException::withMessages(['status' => 'La décomposition financière se saisit avant le visa.']);
        }

        $ht = (float) $commitment->total_amount;
        $taxes = round($ht * max(0, (float) ($data['tva_rate'] ?? 0)) / 100, 4);
        $ttc = round($ht + $taxes, 4);
        $deductions = max(0, (float) ($data['deductions_amount'] ?? 0));
        $advances = max(0, (float) ($data['advances_amount'] ?? 0));
        $discounts = max(0, (float) ($data['discounts_amount'] ?? 0));
        $penalties = max(0, (float) ($data['penalties_amount'] ?? 0));

        if ($deductions + $discounts + $penalties > $ttc + 0.0001) {
            throw ValidationException::withMessages(['deductions_amount' => 'Les retenues, remises et pénalités dépassent le montant TTC.']);
        }
        $net = round($ttc - $deductions - $discounts - $penalties, 4);

        return DB::transaction(function () use ($commitment, $ht, $taxes, $ttc, $deductions, $advances, $discounts, $penalties, $net, $data) {
            $commitment->update([
                'amount_ht' => $ht,
                'taxes_amount' => $taxes,
                'amount_ttc' => $ttc,
                'deductions_amount' => $deductions,
                'advances_amount' => $advances,
                'discounts_amount' => $discounts,
                'penalties_amount' => $penalties,
                'net_amount' => $net,
                'exchange_rate' => $data['exchange_rate'] ?? $commitment->exchange_rate,
            ]);

            return $commitment->fresh();
        });
    }

    public function reserveAll(Commitment $commitment, string $userId): Commitment
    {
        if (! in_array($commitment->status, ['draft', 'in_control'], true)) {
            throw ValidationException::withMessages(['status' => 'Engagement non éligible à la réservation.']);
        }

        return DB::transaction(function () use ($commitment, $userId) {
            $commitment->load('lines');

            foreach ($commitment->lines as $line) {
                $this->reservationService->reserve($line, $userId);
            }

            $old = $commitment->status;
            $commitment->update([
                'status' => 'reserved',
                'current_step' => 2,
            ]);
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, 'reserved', 'reserve', 'reservation', 'commitments.reserve', 'commitments.validate');

            return $commitment->fresh(['lines.creditReservation', 'thirdParty']);
        });
    }

    public function recordLegal(Commitment $commitment, string $contractId, string $userId): Commitment
    {
        if ($commitment->status !== 'reserved') {
            throw ValidationException::withMessages(['status' => 'La réservation budgétaire doit être effectuée avant l\'engagement juridique.']);
        }

        return DB::transaction(function () use ($commitment, $contractId) {
            $old = $commitment->status;
            $commitment->update([
                'contract_id' => $contractId,
                'status' => 'in_control',
                'current_step' => 3,
            ]);
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, 'in_control', 'legal', 'juridique', 'commitments.legal', 'commitments.account');

            return $commitment->fresh(['contract', 'thirdParty', 'lines']);
        });
    }

    public function recordAccounting(Commitment $commitment, string $userId): Commitment
    {
        if ($commitment->status !== 'in_control' || $commitment->current_step < 3) {
            throw ValidationException::withMessages(['status' => 'L\'engagement juridique doit être enregistré avant l\'engagement comptable.']);
        }

        if (! $commitment->contract_id) {
            throw ValidationException::withMessages(['contract' => 'Contrat requis pour l\'engagement comptable.']);
        }

        return DB::transaction(function () use ($commitment) {
            $old = $commitment->status;
            $commitment->update(['current_step' => 4]);
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, 'in_control', 'account', 'comptable', 'commitments.account', 'commitments.validate');

            return $commitment->fresh(['contract', 'lines', 'thirdParty']);
        });
    }

    public function approve(Commitment $commitment, string $userId): Commitment
    {
        if (! $this->isVisaEligible($commitment)) {
            throw ValidationException::withMessages(['status' => 'Les étapes juridique et comptable doivent être complétées avant le visa.']);
        }

        // Séparation des fonctions : le viseur ne peut pas être le créateur de l'engagement…
        $this->sod->assertDistinctActor($commitment->created_by, $userId, 'le visa');
        // …ni le responsable qui a assuré le contrôle budgétaire (visa distinct du contrôle budgétaire).
        $this->sod->assertDistinctActor($commitment->budget_controlled_by, $userId, 'le visa (déjà contrôleur budgétaire)');

        // Pièces justificatives conditionnelles (Lot 6) : le visa est bloqué tant que les pièces
        // obligatoires du type d'engagement retenu ne sont pas rattachées à la GED.
        $missing = $this->missingRequiredDocuments($commitment);
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'documents' => 'Pièces justificatives obligatoires manquantes : '.$missing->pluck('label')->join(', ').'.',
            ]);
        }

        $result = DB::transaction(function () use ($commitment, $userId) {
            // Verrou pessimiste + recontrôle du statut DANS la transaction : empêche deux visas
            // concurrents de double-poster l'écriture d'engagement au grand livre.
            $commitment = Commitment::query()->whereKey($commitment->getKey())->lockForUpdate()->firstOrFail();
            if (! $this->isVisaEligible($commitment)) {
                throw ValidationException::withMessages(['status' => 'Engagement non éligible au visa (déjà traité).']);
            }

            $commitment->load(['lines.creditReservation', 'lines.budgetLine', 'need']);

            foreach ($commitment->lines as $line) {
                $reservation = $line->creditReservation;
                if (! $reservation || $reservation->status !== 'active') {
                    throw ValidationException::withMessages(['reservation' => 'Réservation manquante sur une ligne.']);
                }
                if ($reservation->isExpired()) {
                    throw ValidationException::withMessages(['reservation' => 'Réservation expirée : régénérez la réservation avant de viser.']);
                }

                $this->ledger->postEngagementEntry(
                    $line->budgetLine,
                    (float) $line->amount,
                    'ENG-'.$commitment->reference,
                    Commitment::class,
                    $commitment->id
                );

                $this->reservationService->release($reservation);
            }

            $old = $commitment->status;
            $commitment->update([
                'status' => 'approved',
                'current_step' => 5,
                'validated_by' => $userId,
                'approved_at' => now(),
                'engaged_at' => now()->toDateString(),
            ]);
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, 'approved', 'approve', 'validation', 'commitments.validate');

            // Le besoin n'est marqué « transformé » (clos pour engagement) que lorsqu'il est
            // ENTIÈREMENT engagé : les engagements partiels laissent le besoin engageable pour
            // le solde restant.
            if ($commitment->need && $this->remainingToCommit($commitment->need) <= 0.0001) {
                $commitment->need->update(['status' => 'transformed']);
            }

            return $commitment->fresh(['lines', 'thirdParty', 'need']);
        });

        $this->notifyManager($commitment, 'approved');

        return $result;
    }

    /** Éligibilité au visa : préparation complète, dossier soumis ou contrôle budgétaire passé. */
    private function isVisaEligible(Commitment $commitment): bool
    {
        return in_array($commitment->status, ['submitted', 'budget_control'], true)
            || ($commitment->status === 'in_control' && $commitment->current_step >= 4);
    }

    /**
     * CONTRÔLE BUDGÉTAIRE (responsable budgétaire) : acte distinct du visa validant l'imputation
     * et la disponibilité d'un dossier soumis. Acteur ≠ créateur (SoD).
     */
    public function budgetControl(Commitment $commitment, string $userId): Commitment
    {
        if ($commitment->status !== 'submitted') {
            throw ValidationException::withMessages(['status' => 'Seul un engagement soumis peut faire l\'objet d\'un contrôle budgétaire.']);
        }
        $this->sod->assertDistinctActor($commitment->created_by, $userId, 'le contrôle budgétaire');

        return DB::transaction(function () use ($commitment, $userId) {
            $old = $commitment->status;
            $commitment->update([
                'status' => 'budget_control',
                'budget_controlled_by' => $userId,
                'budget_controlled_at' => now(),
            ]);
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, 'budget_control', 'budget_control', null, 'commitments.validate', 'commitments.validate');

            return $commitment->fresh(['lines', 'need']);
        });
    }

    /**
     * Soumission du dossier préparé au circuit de validation : in_control (juridique+comptable
     * complétés) ou dossier retourné → « soumis ». Notifie les valideurs.
     */
    public function submit(Commitment $commitment, string $userId): Commitment
    {
        if (! (($commitment->status === 'in_control' && $commitment->current_step >= 4) || $commitment->status === 'returned')) {
            throw ValidationException::withMessages(['status' => 'Le dossier doit être préparé (juridique et comptable) avant soumission.']);
        }

        return DB::transaction(function () use ($commitment) {
            $old = $commitment->status;
            $commitment->update([
                'status' => 'submitted',
                'submitted_at' => $commitment->submitted_at ?? now(),
            ]);
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, 'submitted', 'submit', null, 'commitments.create', 'commitments.validate');

            return $commitment->fresh(['lines', 'thirdParty', 'need']);
        });
    }

    /**
     * Retour pour correction (motivé) par un contrôleur : le dossier repart au gestionnaire.
     * Les réservations sont CONSERVÉES (le dossier reste vivant). Acteur ≠ créateur (SoD).
     */
    public function returnForCorrection(Commitment $commitment, string $userId, string $reason): Commitment
    {
        if (! in_array($commitment->status, ['reserved', 'in_control', 'submitted', 'budget_control'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un engagement en cours de contrôle peut être retourné.']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de retour est obligatoire.']);
        }
        $this->sod->assertDistinctActor($commitment->created_by, $userId, 'le retour pour correction');

        $result = DB::transaction(function () use ($commitment, $reason) {
            $old = $commitment->status;
            $commitment->update(['status' => 'returned']);
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, 'returned', 'return', null, 'commitments.validate', 'commitments.create', $reason);

            return $commitment->fresh(['lines', 'need']);
        });

        $this->notifyManager($commitment, 'returned', $reason);

        return $result;
    }

    /**
     * Rejet définitif (motivé) par le responsable budgétaire : le processus est arrêté et les
     * crédits réservés sont libérés. Acteur ≠ créateur (SoD).
     */
    public function reject(Commitment $commitment, string $userId, string $reason): Commitment
    {
        return $this->terminate($commitment, $userId, 'rejected', 'le rejet', $reason,
            ['reserved', 'in_control', 'submitted', 'budget_control', 'returned']);
    }

    /**
     * Refus de visa (motivé) par le contrôleur financier : dossier bloqué et crédits libérés.
     * Acteur ≠ créateur (SoD).
     */
    public function refuseVisa(Commitment $commitment, string $userId, string $reason): Commitment
    {
        if (! $this->isVisaEligible($commitment)) {
            throw ValidationException::withMessages(['status' => 'Refus de visa impossible : dossier non éligible au visa.']);
        }

        return $this->terminate($commitment, $userId, 'visa_refused', 'le refus de visa', $reason, null);
    }

    /**
     * Transition terminale motivée (rejet / refus de visa) : libère les crédits réservés,
     * consigne le motif et notifie le gestionnaire. Acteur ≠ créateur (SoD).
     *
     * @param  ?array<int, string>  $fromStatuses  états de départ autorisés (null = pas de contrôle supplémentaire)
     */
    private function terminate(Commitment $commitment, string $userId, string $target, string $label, string $reason, ?array $fromStatuses): Commitment
    {
        if ($fromStatuses !== null && ! in_array($commitment->status, $fromStatuses, true)) {
            throw ValidationException::withMessages(['status' => 'Statut incompatible avec cette décision.']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif est obligatoire.']);
        }
        $this->sod->assertDistinctActor($commitment->created_by, $userId, $label);

        $result = DB::transaction(function () use ($commitment, $target, $reason) {
            $commitment = Commitment::query()->whereKey($commitment->getKey())->lockForUpdate()->firstOrFail();
            $this->releaseReservations($commitment);

            $old = $commitment->status;
            $commitment->update(['status' => $target]);
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, $target, $target, null, 'commitments.validate', null, $reason);

            return $commitment->fresh(['lines', 'need']);
        });

        $this->notifyManager($commitment, $target, $reason);

        return $result;
    }

    /** Libère toutes les réservations actives d'un engagement (dégèle le crédit budgétaire). */
    private function releaseReservations(Commitment $commitment): void
    {
        $commitment->load('lines.creditReservation');
        foreach ($commitment->lines as $line) {
            $reservation = $line->creditReservation;
            if ($reservation && $reservation->status === 'active') {
                $this->reservationService->release($reservation);
            }
        }
    }

    /** Notifie le gestionnaire (ou le créateur) de la décision prise sur l'engagement. */
    private function notifyManager(Commitment $commitment, string $decision, ?string $reason = null): void
    {
        $manager = $commitment->manager()->first()
            ?? User::query()->find($commitment->created_by);
        if ($manager) {
            Notification::send($manager, new CommitmentDecisionNotification($commitment->reference, $decision, $reason));
        }
    }

    /**
     * Annule un engagement NON encore visé et libère les réservations de crédit associées
     * (dégèle le crédit budgétaire). Le besoin lié redevient engageable.
     */
    public function cancel(Commitment $commitment, string $userId, ?string $reason = null): Commitment
    {
        return DB::transaction(function () use ($commitment, $reason) {
            $commitment = Commitment::query()->whereKey($commitment->getKey())->lockForUpdate()->firstOrFail();

            // Annulation possible tant que l'écriture d'engagement n'a pas été postée (avant visa).
            if (! in_array($commitment->status, ['draft', 'to_process', 'reserved', 'in_control'], true)) {
                throw ValidationException::withMessages(['status' => 'Seul un engagement non encore visé peut être annulé.']);
            }

            // Défensif : aucun aval ne doit exister (une liquidation exige un engagement visé,
            // donc ce cas ne devrait pas survenir, mais on le bloque explicitement).
            if ($commitment->liquidations()->whereNotIn('status', ['rejected', 'cancelled'])->exists()) {
                throw ValidationException::withMessages(['status' => 'Des liquidations existent : annulation impossible.']);
            }

            // Libère toutes les réservations actives → le crédit réservé est dégelé.
            $this->releaseReservations($commitment);

            $old = $commitment->status;
            $commitment->update(['status' => 'cancelled']);
            // stepCode null → l'action est consignée sur l'étape courante de l'instance
            // ('cancelled' n'est pas une étape définie du workflow WF-COMMITMENT).
            $this->workflow->transition($commitment, 'WF-COMMITMENT', $old, 'cancelled', 'cancel', null, 'commitments.validate', null, $reason);

            return $commitment->fresh(['lines', 'need']);
        });
    }
}
