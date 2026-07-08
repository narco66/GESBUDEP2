<?php

namespace App\Livewire\Besoins;

use App\Enums\NeedStatus;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationVersion;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Assistant de saisie d'une expression de besoin (refonte). Plein écran, multi-étapes,
 * avec calculs temps réel, disponibilité budgétaire, comportement conditionnel PAP / hors-PAP,
 * indicateur de complétude et panneau récapitulatif permanent.
 *
 * Modes : création (route sans paramètre), édition (brouillon/retourné) et duplication
 * (query « ?duplicate=<id> »). Toute la logique métier reste déléguée à NeedService ;
 * le périmètre organisationnel est appliqué à chaque résolution de besoin (anti-IDOR).
 */
#[Layout('layouts.app')]
#[Title('Expression de besoin — GESBUDEP')]
class Form extends Component
{
    public const STEPS = 4;

    public ?string $editingId = null;

    public int $step = 1;

    // --- Étape 1 : informations générales -----------------------------------
    public string $subject = '';

    public string $need_type = 'goods';

    public string $priority = 'medium';

    public ?string $organization_unit_id = null;

    public ?string $beneficiary = null;

    public ?string $desired_date = null;

    // --- Étape 2 : rattachement budgétaire & PAP ----------------------------
    public ?string $budget_line_id = null;

    public string $justification = '';

    // --- Étape 3 : lignes de besoin -----------------------------------------
    /** @var array<int, array<string, mixed>> */
    public array $lines = [];

    /** Taux de TVA indicatif (affichage uniquement — le montant imputé reste HT). */
    public float $vat_rate = 0;

    // --- Étape 4 : observations ---------------------------------------------
    public string $observations = '';

    public function mount(?Need $need = null): void
    {
        $scope = app(OrganizationScopeService::class);

        if ($need && $need->exists) {
            $scoped = $this->scopedFind($need->getKey());
            abort_if($scoped === null, 404);

            if (in_array($scoped->status, ['returned', 'awaiting_completion'], true)) {
                if ($scoped->status === 'awaiting_completion') {
                    abort_unless(auth()->user()?->can('correct', $scoped), 403);
                    $this->redirectRoute('depense.besoins.correct', ['need' => $scoped->id], navigate: true);

                    return;
                }
                $this->authorize('correct', $scoped);
            } elseif (! auth()->user()?->can('editViaForm', $scoped)) {
                session()->flash('error', 'Ce besoin n\'est pas modifiable via le formulaire standard.');
                $this->redirectRoute('depense.besoins.show', ['need' => $scoped->id], navigate: true);

                return;
            } else {
                $this->authorize('editViaForm', $scoped);
            }

            if (! in_array($scoped->status, NeedStatus::FORM_EDITABLE, true)) {
                session()->flash('error', 'Ce besoin n\'est pas modifiable via le formulaire standard.');
                $this->redirectRoute('depense.besoins.show', ['need' => $scoped->id], navigate: true);

                return;
            }

            $this->fillFromNeed($scoped);
        } else {
            $this->authorize('needs.create');

            if (! $this->organization_unit_id) {
                $this->organization_unit_id = $scope->primaryOrganizationUnitId();
            }

            $duplicateId = request()->query('duplicate');
            if ($duplicateId) {
                $source = $this->scopedFind((string) $duplicateId);
                if ($source) {
                    $this->fillFromNeed($source, duplicate: true);
                    if (! $this->organization_unit_id) {
                        $this->organization_unit_id = $scope->primaryOrganizationUnitId();
                    }
                }
            }
        }

        if ($this->lines === []) {
            $this->lines = [$this->blankLine()];
        }
    }

    private function fillFromNeed(Need $need, bool $duplicate = false): void
    {
        $need->loadMissing('lines');

        $this->editingId = $duplicate ? null : $need->id;
        $this->subject = $duplicate ? trim($need->subject.' (copie)') : $need->subject;
        $this->need_type = $need->need_type;
        $this->priority = $need->priority;
        $this->organization_unit_id = $need->organization_unit_id;
        $this->beneficiary = $need->beneficiary;
        $this->desired_date = $need->desired_date?->toDateString();
        $this->budget_line_id = $need->budget_line_id;
        $this->justification = (string) $need->justification;
        $this->observations = (string) $need->observations;
        $this->lines = $need->lines->map(fn ($l) => [
            'description' => $l->description,
            'item_type' => $l->item_type,
            'unit_of_measure' => (string) $l->unit_of_measure,
            'quantity' => (string) (float) $l->quantity,
            'unit_price' => (string) (float) $l->unit_price,
            'budget_line_id' => (string) $l->budget_line_id,
            'specifications' => (string) $l->specifications,
        ])->values()->all();
    }

    private function blankLine(): array
    {
        return [
            'description' => '', 'item_type' => 'goods', 'unit_of_measure' => '',
            'quantity' => '1', 'unit_price' => '', 'budget_line_id' => '', 'specifications' => '',
        ];
    }

    public function addLine(): void
    {
        $this->lines[] = $this->blankLine();
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        if ($this->lines === []) {
            $this->lines = [$this->blankLine()];
        }
    }

    public function goToStep(int $step): void
    {
        if ($step >= 1 && $step <= self::STEPS) {
            $this->step = $step;
        }
    }

    public function nextStep(): void
    {
        // Validation guidée de l'étape courante avant de progresser.
        $this->validate($this->rulesForStep($this->step), $this->messages());
        $this->goToStep(min($this->step + 1, self::STEPS));
    }

    public function prevStep(): void
    {
        $this->goToStep(max($this->step - 1, 1));
    }

    /** Lignes « significatives » (au moins une désignation ou un prix) — les lignes vides sont ignorées. */
    private function meaningfulLines(): array
    {
        return collect($this->lines)
            ->filter(fn ($l) => trim((string) ($l['description'] ?? '')) !== '' || (float) ($l['unit_price'] ?? 0) > 0)
            ->map(function ($l) {
                $l['budget_line_id'] = ($l['budget_line_id'] ?? '') === '' ? null : $l['budget_line_id'];

                return $l;
            })
            ->values()
            ->all();
    }

    public function saveDraft(NeedService $service): void
    {
        $this->persist($service, submit: false);
        session()->flash('success', 'Brouillon enregistré.');
    }

    public function saveAndContinue(NeedService $service): void
    {
        if ($this->persist($service, submit: false) !== null) {
            session()->flash('success', 'Brouillon enregistré.');
            $this->goToStep(min($this->step + 1, self::STEPS));
        }
    }

    public function preview(): void
    {
        $this->goToStep(self::STEPS);
    }

    public function submitForValidation(NeedService $service): void
    {
        $need = $this->persist($service, submit: true);
        if ($need === null) {
            return;
        }
        $service->submit($need->fresh());
        session()->flash('success', 'Expression de besoin soumise pour validation.');
        $this->redirectRoute('depense.besoins.show', ['need' => $need->id], navigate: true);
    }

    public function deleteDraft(NeedService $service): void
    {
        abort_if($this->editingId === null, 404);
        $need = $this->scopedFind($this->editingId);
        abort_if($need === null, 404);
        $this->authorize('deleteDraft', $need);

        $service->deleteDraft($need, auth()->id());
        session()->flash('success', 'Brouillon supprimé.');
        $this->redirectRoute('depense.besoins', navigate: true);
    }

    /**
     * Enregistre le besoin (création ou mise à jour). En mode soumission, applique les règles
     * complètes ; en mode brouillon, des règles allégées autorisant un dossier partiel.
     */
    private function persist(NeedService $service, bool $submit): ?Need
    {
        $rules = $submit ? $this->submitRules() : $this->draftRules();
        $this->validate($rules, $this->messages());

        $this->assertOrganizationUnitInScope();

        $exercise = Exercise::current();
        if (! $exercise) {
            session()->flash('error', 'Aucun exercice courant.');

            return null;
        }

        $lines = $this->meaningfulLines();

        if ($this->editingId) {
            $need = $this->scopedFind($this->editingId);
            abort_if($need === null, 404);
            $this->authorize('editViaForm', $need);

            $need->update(array_merge($this->headerAttributes(), ['updated_by' => auth()->id()]));
            $service->syncLines($need, $lines);

            return $need->fresh();
        }

        $this->authorize('needs.create');
        $xaf = Currency::query()->where('code', 'XAF')->firstOrFail();
        $need = $service->create(array_merge($this->headerAttributes(), [
            'exercise_id' => $exercise->id,
            'reference' => $service->generateReference($exercise->fiscal_year),
            'currency_id' => $xaf->id,
            'lines' => $lines,
        ]), auth()->id());

        // Bascule en mode édition : permet l'ajout de pièces et les enregistrements ultérieurs.
        $this->editingId = $need->id;

        return $need;
    }

    private function assertOrganizationUnitInScope(): void
    {
        if ($this->editingId) {
            $existing = Need::query()->find($this->editingId);
            if ($existing && $existing->organization_unit_id === $this->organization_unit_id) {
                return;
            }
        }

        if (! app(OrganizationScopeService::class)->userCanAssignOrganizationUnit($this->organization_unit_id)) {
            throw ValidationException::withMessages([
                'organization_unit_id' => 'Structure hors de votre périmètre. Sélectionnez une structure autorisée.',
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function headerAttributes(): array
    {
        return [
            'subject' => $this->subject,
            'need_type' => $this->need_type,
            'priority' => $this->priority,
            'organization_unit_id' => $this->organization_unit_id,
            'beneficiary' => $this->beneficiary ?: null,
            'desired_date' => $this->desired_date ?: null,
            'budget_line_id' => $this->budget_line_id ?: null,
            'justification' => $this->justification ?: null,
            'observations' => $this->observations ?: null,
        ];
    }

    /** @return array<string, mixed> */
    private function draftRules(): array
    {
        return [
            'subject' => 'required|string|max:500',
            'need_type' => 'required|in:goods,services,works,training',
            'priority' => 'required|in:low,medium,high,critical',
            'organization_unit_id' => 'required|uuid|exists:organization_units,id',
            'beneficiary' => 'nullable|string|max:255',
            'desired_date' => 'nullable|date',
            'budget_line_id' => 'nullable|uuid|exists:budget_lines,id',
            'justification' => 'nullable|string|max:2000',
            'observations' => 'nullable|string|max:2000',
            'vat_rate' => 'numeric|min:0|max:100',
            'lines' => 'array',
            'lines.*.description' => 'nullable|string|max:500',
            'lines.*.item_type' => 'nullable|in:goods,services,works,training',
            'lines.*.unit_of_measure' => 'nullable|string|max:30',
            'lines.*.quantity' => 'nullable|numeric|min:0',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
            'lines.*.budget_line_id' => 'nullable|uuid|exists:budget_lines,id',
            'lines.*.specifications' => 'nullable|string|max:500',
        ];
    }

    /** @return array<string, mixed> */
    private function submitRules(): array
    {
        $rules = $this->draftRules();
        $rules['budget_line_id'] = 'required|uuid|exists:budget_lines,id';
        // Un besoin hors-PAP doit être spécifiquement justifié.
        $rules['justification'] = $this->papPreview()['status'] === 'off_pap'
            ? 'required|string|min:10|max:2000'
            : 'nullable|string|max:2000';
        $rules['lines'] = 'required|array|min:1';
        $rules['lines.*.description'] = 'required|string|max:500';
        $rules['lines.*.item_type'] = 'required|in:goods,services,works,training';
        $rules['lines.*.quantity'] = 'required|numeric|min:0.01';
        $rules['lines.*.unit_price'] = 'required|numeric|min:0';

        return $rules;
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'subject.required' => 'L\'objet du besoin est obligatoire.',
            'organization_unit_id.required' => 'La structure demandeuse est obligatoire.',
            'budget_line_id.required' => 'L\'imputation budgétaire est obligatoire pour soumettre.',
            'justification.required' => 'Un besoin hors-PAP doit être spécifiquement justifié (10 caractères min.).',
            'lines.required' => 'Ajoutez au moins une ligne de besoin.',
            'lines.min' => 'Ajoutez au moins une ligne de besoin.',
            'lines.*.description.required' => 'La désignation de la ligne est obligatoire.',
            'lines.*.quantity.required' => 'La quantité est obligatoire.',
            'lines.*.quantity.min' => 'La quantité doit être positive.',
            'lines.*.unit_price.required' => 'Le coût unitaire est obligatoire.',
            'lines.*.unit_price.min' => 'Le coût unitaire ne peut pas être négatif.',
        ];
    }

    /** @return array<string, mixed> */
    private function rulesForStep(int $step): array
    {
        return match ($step) {
            1 => [
                'subject' => 'required|string|max:500',
                'need_type' => 'required|in:goods,services,works,training',
                'priority' => 'required|in:low,medium,high,critical',
                'organization_unit_id' => 'required|uuid|exists:organization_units,id',
                'desired_date' => 'nullable|date',
            ],
            2 => [
                'budget_line_id' => 'nullable|uuid|exists:budget_lines,id',
                'justification' => 'nullable|string|max:2000',
            ],
            3 => [
                'lines.*.description' => 'nullable|string|max:500',
                'lines.*.quantity' => 'nullable|numeric|min:0',
                'lines.*.unit_price' => 'nullable|numeric|min:0',
            ],
            default => [],
        };
    }

    private function scopedFind(string $id): ?Need
    {
        return app(OrganizationScopeService::class)
            ->scopeNeeds(Need::query())
            ->find($id);
    }

    // --- Calculs d'affichage (temps réel) -----------------------------------

    /** @return array{status: string, item_id: ?string} */
    private function papPreview(): array
    {
        $ids = collect($this->lines)
            ->map(fn ($l) => ($l['budget_line_id'] ?? '') ?: $this->budget_line_id)
            ->filter()
            ->unique();
        if ($ids->isEmpty() && $this->budget_line_id) {
            $ids = collect([$this->budget_line_id]);
        }
        if ($ids->isEmpty()) {
            return ['status' => 'unknown', 'item_id' => null];
        }

        $papByLine = BudgetLine::query()->whereIn('id', $ids)->pluck('pap_item_id', 'id');
        $total = $papByLine->count();
        $papItems = $papByLine->filter();

        if ($total === 0 || $papItems->count() === 0) {
            return ['status' => 'off_pap', 'item_id' => null];
        }
        if ($papItems->count() < $total) {
            return ['status' => 'mixed', 'item_id' => null];
        }
        $distinct = $papItems->unique();

        return ['status' => 'aligned', 'item_id' => $distinct->count() === 1 ? $distinct->first() : null];
    }

    public function render(BudgetLedgerService $ledger)
    {
        $exercise = Exercise::current();
        $existing = $this->editingId ? Need::find($this->editingId) : null;

        $orgVersion = $exercise
            ? OrganizationVersion::query()->where('exercise_id', $exercise->id)->where('status', 'active')->first()
            : null;
        $orgUnits = $orgVersion
            ? app(OrganizationScopeService::class)->organizationUnitsForForm(
                $orgVersion->id,
                $this->organization_unit_id ?? $existing?->organization_unit_id,
            )
            : collect();

        $budgetLines = collect();
        if ($exercise) {
            $budget = Budget::query()->where('exercise_id', $exercise->id)->with('currentVersion')->first();
            if ($budget?->currentVersion) {
                $budgetLines = BudgetLine::query()
                    ->where('budget_version_id', $budget->currentVersion->id)
                    ->with(['economicItem', 'fundingSource', 'papItem.rbmNode.parent', 'papItem.rbmNode.indicators', 'allocation'])
                    ->orderBy('code')
                    ->get();
            }
        }
        $linesById = $budgetLines->keyBy('id');

        // Calcul des lignes (montant = quantité × coût unitaire, arrondi 4 décimales).
        $calc = collect($this->lines)->map(function ($l) {
            $qty = (float) ($l['quantity'] ?? 0);
            $price = (float) ($l['unit_price'] ?? 0);

            return ['amount' => round($qty * $price, 4), 'budget_line_id' => ($l['budget_line_id'] ?? '') ?: $this->budget_line_id];
        });

        $subtotal = round($calc->sum('amount'), 4);
        $vat = round($subtotal * ($this->vat_rate / 100), 4);
        $ttc = $subtotal + $vat;

        // Répartition par ligne budgétaire d'imputation effective.
        $byBudgetLine = $calc->groupBy('budget_line_id')->map(function ($group, $blId) use ($linesById, $ledger) {
            $line = $blId ? $linesById->get($blId) : null;
            $requested = round($group->sum('amount'), 4);
            $balances = $line ? $ledger->lineBalances($line) : null;
            $available = $balances['available'] ?? null;

            return [
                'code' => $line?->code ?? '—',
                'label' => $line?->label ?? 'Imputation non définie',
                'requested' => $requested,
                'available' => $available,
                'projected' => $available !== null ? $available - $requested : null,
                'overrun' => $available !== null && $requested > $available,
            ];
        })->values();

        // Disponibilité de l'imputation d'en-tête.
        $headerLine = $this->budget_line_id ? $linesById->get($this->budget_line_id) : null;
        $headerBalances = $headerLine ? $ledger->lineBalances($headerLine) : null;

        $pap = $this->papPreview();
        $papItem = $pap['item_id'] ? optional($linesById->firstWhere('pap_item_id', $pap['item_id']))->papItem : null;

        return view('livewire.besoins.form', [
            'exercise' => $exercise,
            'orgUnits' => $orgUnits,
            'budgetLines' => $budgetLines,
            'headerLine' => $headerLine,
            'headerBalances' => $headerBalances,
            'subtotal' => $subtotal,
            'vat' => $vat,
            'ttc' => $ttc,
            'byBudgetLine' => $byBudgetLine,
            'papStatus' => $pap['status'],
            'papItem' => $papItem,
            'completeness' => $this->completeness(),
            'lineAmounts' => $calc->pluck('amount')->all(),
            'reference' => $existing?->reference,
            'currentStatus' => $existing?->status,
        ]);
    }

    /** Niveau de complétude du dossier (0–100) sur les champs clés + au moins une ligne valide. */
    private function completeness(): int
    {
        $checks = [
            trim($this->subject) !== '',
            $this->organization_unit_id !== null,
            $this->budget_line_id !== null,
            trim($this->justification) !== '' || $this->papPreview()['status'] !== 'off_pap',
            count($this->meaningfulLines()) > 0,
        ];
        $done = count(array_filter($checks));

        return (int) round($done / count($checks) * 100);
    }
}
