<?php

namespace Tests\Feature;

use App\Livewire\Besoins\Impact;
use App\Livewire\Besoins\Wizard;
use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\NeedModification;
use App\Models\User;
use App\Services\Expenditure\CommitmentService;
use App\Services\Expenditure\NeedCancellationService;
use App\Services\Expenditure\NeedReopeningService;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Modification des besoins — Lot 7 : annulation maîtrisée (contrôles aval) et réouverture exceptionnelle.
 */
class NeedCancellationReopeningTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->requester = User::query()->where('username', 'initiateur')->firstOrFail();
        $this->admin = User::query()->where('username', 'nodoua')->firstOrFail();
    }

    private function approvedNeed(): Need
    {
        $exercise = Exercise::current();
        $line = BudgetLine::query()
            ->where('budget_version_id', Budget::query()->where('exercise_id', $exercise->id)->first()->currentVersion->id)
            ->where('code', '66101')->firstOrFail();
        $ownUnitId = app(OrganizationScopeService::class)->organizationUnitIdsFor($this->requester)[0];

        $service = app(NeedService::class);
        $need = $service->create([
            'exercise_id' => $exercise->id, 'reference' => $service->generateReference($exercise->fiscal_year),
            'organization_unit_id' => $ownUnitId, 'budget_line_id' => $line->id, 'subject' => 'Objet',
            'need_type' => 'goods', 'currency_id' => $line->currency_id,
            'lines' => [['item_type' => 'goods', 'description' => 'Article', 'quantity' => 1, 'unit_price' => 1000]],
        ], $this->requester->id);
        $service->submit($need);
        $service->approve($need->refresh(), $this->admin->id);

        return $need->refresh();
    }

    /** Un besoin validé sans aval peut être annulé (+ journal). */
    public function test_cancel_validated_without_downstream(): void
    {
        $need = $this->approvedNeed();
        app(NeedCancellationService::class)->cancel($need, $this->admin->id, 'Besoin caduc');

        $this->assertSame('cancelled', $need->refresh()->status);
        $this->assertTrue(NeedModification::query()->where('need_id', $need->id)->where('type', 'cancellation')->exists());
    }

    /** Un besoin engagé ne peut pas être annulé directement (dégagement requis). */
    public function test_cancel_blocked_when_committed(): void
    {
        $need = Need::query()->has('commitments')->firstOrFail();
        // Suppose engagé ; sinon le test est neutre.
        if (app(CommitmentService::class)->committedAmount($need) <= 0) {
            $this->markTestSkipped('Aucun besoin engagé dans le jeu de test.');
        }

        $this->expectException(ValidationException::class);
        app(NeedCancellationService::class)->cancel($need, $this->admin->id, 'Tentative');
    }

    /** L'annulation avant validation est déléguée (auto-annulation). */
    public function test_cancel_before_validation_delegates(): void
    {
        $exercise = Exercise::current();
        $line = BudgetLine::query()->where('budget_version_id', Budget::query()->where('exercise_id', $exercise->id)->first()->currentVersion->id)->where('code', '66101')->firstOrFail();
        $ownUnitId = app(OrganizationScopeService::class)->organizationUnitIdsFor($this->requester)[0];
        $need = app(NeedService::class)->create([
            'exercise_id' => $exercise->id, 'reference' => app(NeedService::class)->generateReference($exercise->fiscal_year),
            'organization_unit_id' => $ownUnitId, 'budget_line_id' => $line->id, 'subject' => 'Brouillon', 'need_type' => 'goods',
            'currency_id' => $line->currency_id, 'lines' => [['item_type' => 'goods', 'description' => 'x', 'quantity' => 1, 'unit_price' => 500]],
        ], $this->requester->id);

        app(NeedCancellationService::class)->cancel($need, $this->requester->id, 'Abandon');
        $this->assertSame('cancelled', $need->refresh()->status);
    }

    /** La réouverture exceptionnelle exige un motif ET une référence d'autorisation. */
    public function test_reopen_requires_authorization(): void
    {
        $need = $this->approvedNeed();
        app(NeedCancellationService::class)->cancel($need, $this->admin->id, 'Annulé');
        $service = app(NeedReopeningService::class);

        // Sans référence d'autorisation → refus.
        try {
            $service->reopen($need->refresh(), $this->admin->id, ['reason' => 'Erreur', 'authorization_reference' => '']);
            $this->fail('La réouverture sans autorisation aurait dû échouer.');
        } catch (ValidationException) {
        }

        $service->reopen($need->refresh(), $this->admin->id, ['reason' => 'Décision rectificative', 'authorization_reference' => 'DEC-2026-99']);
        $need->refresh();
        $this->assertSame('draft', $need->status);
        $mod = NeedModification::query()->where('need_id', $need->id)->where('type', 'reopening')->firstOrFail();
        $this->assertSame('DEC-2026-99', $mod->authorization_reference);
    }

    /** Écrans : annulation via l'analyse d'impact, réouverture via la fiche. */
    public function test_screens_cancel_and_reopen(): void
    {
        $need = $this->approvedNeed();

        Livewire::actingAs($this->admin)
            ->test(Impact::class, ['need' => $need])
            ->set('cancelReason', 'Annulation via écran')
            ->call('cancelNeed')
            ->assertHasNoErrors();
        $this->assertSame('cancelled', $need->refresh()->status);

        Livewire::actingAs($this->admin)
            ->test(Wizard::class, ['need' => $need])
            ->set('reopenReason', 'Réouverture')
            ->set('reopenAuthRef', 'DEC-1')
            ->call('reopen')
            ->assertHasNoErrors();
        $this->assertSame('draft', $need->refresh()->status);
    }
}
