<?php

namespace Tests\Feature;

use App\Livewire\Besoins\Correction;
use App\Livewire\Besoins\Wizard;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedModification;
use App\Models\OrganizationUnit;
use App\Models\User;
use App\Services\Expenditure\NeedCorrectionService;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Modification des besoins — Lot 2 : retour/complément CIBLÉS, déverrouillage sélectif, correction
 * serveur (seuls les champs déverrouillés), resoumission, écran de correction.
 */
class NeedCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->requester = User::query()->where('username', 'initiateur')->firstOrFail();
        $this->validator = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    private function submittedNeed(): Need
    {
        $exercise = Exercise::current();
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        // Le besoin doit relever de l'unité du demandeur (périmètre anti-IDOR de l'écran de correction).
        $ownUnitId = app(OrganizationScopeService::class)->organizationUnitIdsFor($this->requester)[0]
            ?? OrganizationUnit::query()->whereHas('type', fn ($q) => $q->where('hierarchy_level', 2))->firstOrFail()->id;

        $service = app(NeedService::class);
        $need = $service->create([
            'exercise_id' => $exercise->id,
            'reference' => $service->generateReference($exercise->fiscal_year),
            'organization_unit_id' => $ownUnitId,
            'budget_line_id' => $line->id,
            'subject' => 'Objet initial',
            'need_type' => 'goods',
            'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 1, 'unit_price' => 1000]],
        ], $this->requester->id);

        return $service->submit($need);
    }

    /** Le retour ciblé déverrouille des champs précis + journalise délai/priorité. */
    public function test_targeted_return_unlocks_fields(): void
    {
        $need = $this->submittedNeed();

        app(NeedCorrectionService::class)->returnForCorrection($need, $this->validator->id, [
            'reason' => 'Préciser l\'objet et la quantité', 'fields' => ['subject', 'lines'],
            'due_date' => now()->addDays(5)->toDateString(), 'priority' => 'high',
        ]);

        $need->refresh();
        $this->assertSame('returned', $need->status);
        $this->assertSame(['subject', 'lines'], $need->unlocked_fields);

        $mod = NeedModification::query()->where('need_id', $need->id)->where('type', 'return_scope')->firstOrFail();
        $this->assertSame('high', $mod->correction_priority);
        $this->assertSame(['subject', 'lines'], $mod->unlocked_fields);
    }

    /** La correction n'applique QUE les champs déverrouillés (contrôle serveur). */
    public function test_correction_applies_only_unlocked_fields(): void
    {
        $need = $this->submittedNeed();
        $service = app(NeedCorrectionService::class);
        $service->returnForCorrection($need, $this->validator->id, ['reason' => 'Objet', 'fields' => ['subject']]);

        // Tente de modifier subject (déverrouillé) ET justification (verrouillé).
        $service->applyCorrection($need->refresh(), $this->requester->id, [
            'subject' => 'Objet corrigé', 'justification' => 'TENTATIVE INTERDITE',
        ]);

        $need->refresh();
        $this->assertSame('Objet corrigé', $need->subject);
        $this->assertNotSame('TENTATIVE INTERDITE', (string) $need->justification);
    }

    /** Demande de complément → awaiting_completion, puis resoumission possible. */
    public function test_complement_then_resubmit(): void
    {
        $need = $this->submittedNeed();
        $service = app(NeedCorrectionService::class);

        $service->requestComplement($need, $this->validator->id, ['reason' => 'Joindre un devis', 'fields' => ['observations']]);
        $this->assertSame('awaiting_completion', $need->refresh()->status);

        $service->resubmit($need, $this->requester->id);
        $need->refresh();
        $this->assertSame('submitted', $need->status);
        $this->assertNull($need->unlocked_fields);
    }

    /** L'écran de correction se rend, enregistre et resoumet. */
    public function test_correction_screen(): void
    {
        $need = $this->submittedNeed();
        app(NeedCorrectionService::class)->returnForCorrection($need, $this->validator->id, ['reason' => 'Objet', 'fields' => ['subject']]);

        Livewire::actingAs($this->requester)
            ->test(Correction::class, ['need' => $need->refresh()])
            ->assertOk()
            ->set('subject', 'Corrigé via écran')
            ->call('resubmit')
            ->assertHasNoErrors();

        $this->assertSame('submitted', $need->refresh()->status);
        $this->assertSame('Corrigé via écran', $need->subject);
    }

    /** Le Wizard permet un retour ciblé avec champs/délai/priorité. */
    public function test_wizard_targeted_return(): void
    {
        $need = $this->submittedNeed();

        Livewire::actingAs($this->validator)
            ->test(Wizard::class, ['need' => $need])
            ->call('openReason', 'return')
            ->set('reasonText', 'Corriger les lignes')
            ->set('returnFields', ['lines'])
            ->set('correctionPriority', 'medium')
            ->call('confirmReason')
            ->assertHasNoErrors();

        $need->refresh();
        $this->assertSame('returned', $need->status);
        $this->assertSame(['lines'], $need->unlocked_fields);
    }
}
