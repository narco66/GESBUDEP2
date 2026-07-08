<?php

namespace Tests\Feature;

use App\Enums\ThirdPartyStatus;
use App\Models\ThirdParty;
use App\Models\ThirdPartyCategory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Lot 1 « Tiers » — Fondations : enum & éligibilité, immuabilité, catégories, contacts/adresses/fiscal, permissions.
 */
class ThirdPartyFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function tp(array $overrides = []): ThirdParty
    {
        return ThirdParty::query()->create(array_merge([
            'type' => 'supplier',
            'code' => 'T-'.uniqid(),
            'legal_name' => 'Société Test',
            'status' => 'draft',
        ], $overrides));
    }

    /** La typologie des catégories est seedée et rattachable en N-N. */
    public function test_categories_seeded_and_attachable(): void
    {
        $this->assertGreaterThanOrEqual(15, ThirdPartyCategory::query()->count());

        $tp = $this->tp();
        $cats = ThirdPartyCategory::query()->whereIn('code', ['FOURNISSEUR', 'PRESTATAIRE'])->pluck('id');
        $tp->categories()->sync($cats);

        $this->assertSame(2, $tp->fresh()->categories()->count());
    }

    /** L'éligibilité progressive : active/validated/qualified éligibles ; draft/blocked non. */
    public function test_eligibility_is_progressive(): void
    {
        $this->assertTrue($this->tp(['status' => 'active'])->isEligible());
        $this->assertTrue($this->tp(['status' => 'validated'])->isEligible());
        $this->assertTrue($this->tp(['status' => 'qualified'])->isEligible());
        $this->assertFalse($this->tp(['status' => 'draft'])->isEligible());
        $this->assertFalse($this->tp(['status' => 'blocked'])->isEligible());
        $this->assertFalse($this->tp(['status' => 'suspended'])->isEligible());

        $this->assertSame('Validé', ThirdPartyStatus::Validated->label());
        $this->assertSame(3, count(ThirdPartyStatus::ELIGIBLE));
    }

    /** Le scope Eligible ne renvoie que les tiers utilisables. */
    public function test_scope_eligible(): void
    {
        $this->tp(['status' => 'active']);
        $this->tp(['status' => 'blocked']);
        $ids = ThirdParty::query()->eligible()->pluck('status')->unique()->all();
        $this->assertNotContains('blocked', $ids);
        $this->assertContains('active', $ids);
    }

    /** Les identifiants (code/tax_id) d'un tiers validé sont immuables. */
    public function test_validated_third_party_identifiers_are_immutable(): void
    {
        $tp = $this->tp(['status' => 'validated', 'tax_id' => 'NIF-123']);

        $this->expectException(\RuntimeException::class);
        $tp->fresh()->update(['code' => 'NEW-CODE']);
    }

    /** Les coordonnées d'un tiers validé restent modifiables (seuls les identifiants sont figés). */
    public function test_validated_third_party_coordinates_remain_editable(): void
    {
        $tp = $this->tp(['status' => 'validated']);
        $tp->fresh()->update(['phone' => '+241 01 02 03 04', 'email' => 'contact@test.ga']);

        $this->assertSame('+241 01 02 03 04', $tp->fresh()->phone);
    }

    /** Contacts, adresses et profil fiscal sont rattachés au tiers. */
    public function test_contacts_addresses_tax_profile_relations(): void
    {
        $tp = $this->tp(['is_person' => false]);
        $tp->contacts()->create(['name' => 'Jean Dupont', 'function' => 'DG', 'email' => 'jd@test.ga', 'is_primary' => true]);
        $tp->addresses()->create(['address_type' => 'main', 'city' => 'Libreville', 'country_code' => 'GA', 'is_primary' => true]);
        $tp->taxProfile()->create(['tax_regime' => 'réel', 'is_taxable' => true, 'withholding_codes' => ['TVA', 'RF']]);

        $fresh = $tp->fresh(['contacts', 'addresses', 'taxProfile']);
        $this->assertSame(1, $fresh->contacts->count());
        $this->assertSame('Libreville', $fresh->addresses->first()->city);
        $this->assertSame(['TVA', 'RF'], $fresh->taxProfile->withholding_codes);
    }

    /** Les permissions du module Tiers sont seedées. */
    public function test_tiers_permissions_seeded(): void
    {
        foreach (['tiers.view', 'tiers.create', 'tiers.validate', 'tiers.block', 'tiers.merge', 'tiers.bank-account.validate'] as $perm) {
            $this->assertTrue(Permission::query()->where('name', $perm)->exists(), "Permission manquante : {$perm}");
        }
    }
}
