<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\ThirdParty;
use App\Models\ThirdPartyDocument;
use App\Models\User;
use App\Services\ThirdParty\ThirdPartyDocumentService;
use App\Services\ThirdParty\ThirdPartyService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot 4 « Tiers » — Documents : rattachement, archivage GED, statut d'expiration, détection à renouveler.
 */
class ThirdPartyDocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private ThirdParty $tp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->manager = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->tp = app(ThirdPartyService::class)->create([
            'type' => 'supplier', 'legal_name' => 'Fournisseur SARL', 'email' => 'c@f.ga', 'status' => 'active',
        ], $this->manager->id);
    }

    private function attach(array $data, ?string $bytes = null): ThirdPartyDocument
    {
        return app(ThirdPartyDocumentService::class)->attach($this->tp, $data, $bytes, $this->manager->id);
    }

    /** Une pièce sans expiration est valide ; le contenu binaire est archivé dans la GED avec empreinte. */
    public function test_attach_with_ged_archival(): void
    {
        $doc = $this->attach(['doc_type' => 'registre_commerce', 'number' => 'RC-123'], 'contenu-fichier-pdf');

        $this->assertSame('valid', $doc->status);
        $this->assertNotNull($doc->document_id);
        $this->assertNotEmpty($doc->sha256);
        $this->assertTrue(Document::query()
            ->whereHas('links', fn ($q) => $q->where('entity_type', 'ThirdParty')->where('entity_id', $this->tp->id))
            ->exists());
    }

    /** Le statut découle de la date d'expiration (valide / bientôt expiré / expiré). */
    public function test_status_reflects_expiry(): void
    {
        $valid = $this->attach(['doc_type' => 'attestation_fiscale', 'expiry_date' => now()->addYear()->toDateString()]);
        $expiring = $this->attach(['doc_type' => 'attestation_sociale', 'expiry_date' => now()->addDays(10)->toDateString()]);
        $expired = $this->attach(['doc_type' => 'agrement', 'expiry_date' => now()->subDay()->toDateString()]);

        $this->assertSame('valid', $valid->status);
        $this->assertSame('expiring', $expiring->status);
        $this->assertSame('expired', $expired->status);
    }

    /** Les pièces bientôt expirées et expirées sont détectées. */
    public function test_expiring_and_expired_detection(): void
    {
        $this->attach(['doc_type' => 'attestation_fiscale', 'expiry_date' => now()->addDays(15)->toDateString()]);
        $this->attach(['doc_type' => 'attestation_sociale', 'expiry_date' => now()->subDays(5)->toDateString()]);
        $this->attach(['doc_type' => 'statuts', 'expiry_date' => now()->addYears(3)->toDateString()]);

        $svc = app(ThirdPartyDocumentService::class);
        $this->assertSame(1, $svc->expiringSoon()->count());
        $this->assertSame(1, $svc->expired()->count());
    }

    /** refreshStatuses recalcule les statuts et compte les pièces expirées. */
    public function test_refresh_statuses_marks_expired(): void
    {
        // Créée « valide » puis rendue expirée sans passer par le service (simulation d'écoulement du temps).
        $doc = $this->attach(['doc_type' => 'attestation_fiscale', 'expiry_date' => now()->addYear()->toDateString()]);
        $doc->update(['expiry_date' => now()->subDay()->toDateString()]);

        $expired = app(ThirdPartyDocumentService::class)->refreshStatuses();

        $this->assertGreaterThanOrEqual(1, $expired);
        $this->assertSame('expired', $doc->fresh()->status);
    }

    /** hasValidDocument ne reconnaît qu'une pièce valide/bientôt expirée du type demandé. */
    public function test_has_valid_document(): void
    {
        $svc = app(ThirdPartyDocumentService::class);
        $this->attach(['doc_type' => 'registre_commerce', 'expiry_date' => now()->addYear()->toDateString()]);
        $this->attach(['doc_type' => 'attestation_fiscale', 'expiry_date' => now()->subDay()->toDateString()]);

        $this->assertTrue($svc->hasValidDocument($this->tp->fresh(), 'registre_commerce'));
        $this->assertFalse($svc->hasValidDocument($this->tp->fresh(), 'attestation_fiscale'));
        $this->assertFalse($svc->hasValidDocument($this->tp->fresh(), 'statuts'));
    }
}
