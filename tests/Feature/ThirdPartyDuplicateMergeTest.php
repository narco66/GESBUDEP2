<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\ThirdParty;
use App\Models\ThirdPartyCategory;
use App\Models\ThirdPartyMerge;
use App\Models\User;
use App\Services\ThirdParty\ThirdPartyBankAccountService;
use App\Services\ThirdParty\ThirdPartyDuplicateDetectionService;
use App\Services\ThirdParty\ThirdPartyMergeService;
use App\Services\ThirdParty\ThirdPartyService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 5 « Tiers » — Détection de doublons + fusion contrôlée (redirection des relations, archivage).
 */
class ThirdPartyDuplicateMergeTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private Exercise $exercise;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->exercise = Exercise::current();
    }

    private function supplier(array $overrides = []): ThirdParty
    {
        return app(ThirdPartyService::class)->create(array_merge([
            'type' => 'supplier', 'legal_name' => 'Fournisseur '.(++$this->seq), 'status' => 'active',
        ], $overrides), $this->manager->id);
    }

    private function addAccount(ThirdParty $tp, string $iban): void
    {
        $xaf = Currency::query()->where('code', 'XAF')->value('id');
        app(ThirdPartyBankAccountService::class)->add($tp, ['bank_name' => 'BEAC', 'iban_or_account' => $iban, 'currency_id' => $xaf], $this->manager->id);
    }

    /** Deux tiers partageant l'identifiant fiscal sont détectés comme doublons. */
    public function test_detects_duplicate_by_tax_id(): void
    {
        $a = $this->supplier(['tax_id' => 'NIF-999']);
        $this->supplier(['tax_id' => 'NIF-999']);

        $dups = app(ThirdPartyDuplicateDetectionService::class)->findDuplicates($a->fresh());
        $this->assertCount(1, $dups);
        $this->assertContains('tax_id', $dups[0]['reasons']);
    }

    /** Deux tiers partageant un compte bancaire (IBAN) sont détectés comme doublons. */
    public function test_detects_duplicate_by_shared_iban(): void
    {
        $a = $this->supplier();
        $b = $this->supplier();
        $this->addAccount($a, 'CM21 10002 05200 12345678901 02');
        $this->addAccount($b, 'CM21 10002 05200 12345678901 02');

        $dups = app(ThirdPartyDuplicateDetectionService::class)->findDuplicates($a->fresh());
        $this->assertContains('bank_account', collect($dups)->flatMap(fn ($d) => $d['reasons'])->all());
    }

    /** La fusion redirige les opérations vers la principale et archive la fiche absorbée. */
    public function test_merge_redirects_operations_and_archives(): void
    {
        $primary = $this->supplier(['tax_id' => 'NIF-100']);
        $duplicate = $this->supplier(['tax_id' => 'NIF-100']);
        $contract = Contract::query()->create([
            'exercise_id' => $this->exercise->id, 'third_party_id' => $duplicate->id, 'reference' => 'CTR-M-1',
            'title' => 'Contrat', 'amount' => 5_000_000, 'start_date' => now()->toDateString(),
            'created_by' => $this->manager->id, 'status' => 'active',
        ]);

        $merge = app(ThirdPartyMergeService::class)->merge($primary->fresh(), $duplicate->fresh(), 'Doublon fiscal confirmé', $this->controller->id);

        $this->assertSame($primary->id, $contract->fresh()->third_party_id);
        $this->assertSame('archived', $duplicate->fresh()->status);
        $this->assertSame($primary->id, $duplicate->fresh()->parent_id);
        $this->assertInstanceOf(ThirdPartyMerge::class, $merge);
        $this->assertSame(1, (int) ($merge->relations_moved['contracts'] ?? 0));
    }

    /** La fusion exige un motif. */
    public function test_merge_requires_reason(): void
    {
        $primary = $this->supplier();
        $duplicate = $this->supplier();

        $this->expectException(ValidationException::class);
        app(ThirdPartyMergeService::class)->merge($primary->fresh(), $duplicate->fresh(), '', $this->controller->id);
    }

    /** La fusion déplace les comptes bancaires non conflictuels et fusionne les catégories. */
    public function test_merge_moves_accounts_and_categories(): void
    {
        $primary = $this->supplier();
        $duplicate = $this->supplier();
        $this->addAccount($duplicate, 'CM21 30004 07400 55555555555 05');
        $cat = ThirdPartyCategory::query()->where('code', 'FOURNISSEUR')->firstOrFail();
        $duplicate->categories()->sync([$cat->id]);

        app(ThirdPartyMergeService::class)->merge($primary->fresh(), $duplicate->fresh(), 'Fusion', $this->controller->id);

        $this->assertSame(1, $primary->fresh()->bankAccounts()->count());
        $this->assertTrue($primary->fresh()->categories()->where('code', 'FOURNISSEUR')->exists());
    }
}
