<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\ThirdParty;
use App\Models\ThirdPartyBankAccount;
use App\Models\User;
use App\Services\ThirdParty\ThirdPartyBankAccountService;
use App\Services\ThirdParty\ThirdPartyService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Lot 3 « Tiers » — Coordonnées bancaires : ajout, validation (SoD), masquage, changement contrôlé.
 */
class ThirdPartyBankAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $controller;

    private ThirdParty $tp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->controller = User::query()->where('username', 'cfinancier')->firstOrFail();
        $this->tp = app(ThirdPartyService::class)->create([
            'type' => 'supplier', 'legal_name' => 'Fournisseur SARL', 'email' => 'c@f.ga', 'status' => 'active',
        ], $this->manager->id);
    }

    private function addAccount(array $overrides = []): ThirdPartyBankAccount
    {
        $xaf = Currency::query()->where('code', 'XAF')->value('id');

        return app(ThirdPartyBankAccountService::class)->add($this->tp, array_merge([
            'bank_name' => 'BEAC', 'iban_or_account' => 'CM21 10002 05200 12345678901 02',
            'account_holder' => 'Fournisseur SARL', 'currency_id' => $xaf,
        ], $overrides), $this->manager->id);
    }

    /** Le premier compte ajouté est en attente de validation et principal. */
    public function test_add_account_pending_and_primary(): void
    {
        $account = $this->addAccount();
        $this->assertSame('pending', $account->status);
        $this->assertTrue($account->is_primary);
        $this->assertFalse($account->isValidated());
    }

    /** La validation exige un acteur distinct du créateur et rend le compte exploitable. */
    public function test_validate_requires_distinct_actor(): void
    {
        $account = $this->addAccount();

        try {
            app(ThirdPartyBankAccountService::class)->validate($account->fresh(), $this->manager->id);
            $this->fail('La validation par le créateur aurait dû être bloquée (SoD).');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sod', $e->errors());
        }

        $validated = app(ThirdPartyBankAccountService::class)->validate($account->fresh(), $this->controller->id);
        $this->assertSame('active', $validated->status);
        $this->assertTrue($validated->isValidated());
    }

    /** Un compte validé ne peut pas voir ses coordonnées modifiées directement (immuabilité). */
    public function test_validated_account_identifiers_are_immutable(): void
    {
        $account = $this->addAccount();
        app(ThirdPartyBankAccountService::class)->validate($account->fresh(), $this->controller->id);

        $this->expectException(\RuntimeException::class);
        $account->fresh()->update(['iban_or_account' => 'CM21 99999 00000 00000000000 99']);
    }

    /** La modification contrôlée applique la nouvelle coordonnée et remet le compte en vérification. */
    public function test_controlled_change_resets_verification(): void
    {
        $svc = app(ThirdPartyBankAccountService::class);
        $account = $this->addAccount();
        $svc->validate($account->fresh(), $this->controller->id);

        $change = $svc->requestChange($account->fresh(), 'CM21 77777 00000 00000000000 77', 'Nouveau RIB', $this->manager->id);
        $svc->approveChange($change->fresh(), $this->controller->id);

        $fresh = $account->fresh();
        $this->assertSame('CM21 77777 00000 00000000000 77', $fresh->iban_or_account);
        $this->assertSame('pending', $fresh->status);
        $this->assertNull($fresh->verified_at);
    }

    /** La coordonnée est masquée partiellement à l'affichage. */
    public function test_account_is_masked(): void
    {
        $account = $this->addAccount(['iban_or_account' => 'CM2110002052001234567890102']);
        $masked = $account->maskedAccount();

        $this->assertStringStartsWith('CM21', $masked);
        $this->assertStringEndsWith('0102', $masked);
        $this->assertStringContainsString('*', $masked);
        $this->assertStringNotContainsString('1234567890', $masked);
    }

    /** Désigner un nouveau compte principal désélectionne l'ancien. */
    public function test_set_primary_switches(): void
    {
        $svc = app(ThirdPartyBankAccountService::class);
        $a1 = $this->addAccount();
        $a2 = $this->addAccount(['iban_or_account' => 'CM21 20003 06300 98765432109 03', 'is_primary' => false]);

        $svc->setPrimary($a2->fresh(), $this->manager->id);

        $this->assertFalse($a1->fresh()->is_primary);
        $this->assertTrue($a2->fresh()->is_primary);
    }
}
