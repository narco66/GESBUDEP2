<?php

namespace App\Services\Expenditure;

use App\Models\Commitment;
use App\Models\ServiceCertification;
use App\Services\Expenditure\Concerns\GeneratesDocumentReference;
use App\Services\Workflow\SodService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Constatation puis CERTIFICATION du service fait sur un engagement. Deux actes distincts avec deux
 * acteurs distincts (séparation des fonctions) : l'agent qui constate ne peut pas certifier. Une
 * réserve bloquante empêche la certification définitive (et donc la liquidation régulière).
 */
class ServiceCertificationService
{
    use GeneratesDocumentReference;

    public function __construct(
        private readonly SodService $sod,
    ) {}

    public function generateReference(int $fiscalYear): string
    {
        return $this->nextReference(ServiceCertification::class, 'CSF', $fiscalYear);
    }

    /**
     * Constate le service fait (réalité de la livraison/prestation/travaux). Statut « constaté ».
     *
     * @param  array{nature?: ?string, period_start?: ?string, period_end?: ?string, deliverables?: ?string, execution_level?: float|int, concerned_amount?: float|int, conformity?: ?string, has_blocking_reserve?: bool, reserves?: ?string}  $data
     */
    public function constate(Commitment $commitment, array $data, string $userId): ServiceCertification
    {
        $commitment->loadMissing('exercise');

        return DB::transaction(function () use ($commitment, $data, $userId) {
            return ServiceCertification::query()->create([
                'exercise_id' => $commitment->exercise_id,
                'commitment_id' => $commitment->id,
                'reference' => $data['reference'] ?? $this->generateReference($commitment->exercise->fiscal_year),
                'nature' => $data['nature'] ?? null,
                'period_start' => $data['period_start'] ?? null,
                'period_end' => $data['period_end'] ?? null,
                'deliverables' => $data['deliverables'] ?? null,
                'execution_level' => (float) ($data['execution_level'] ?? 100),
                'concerned_amount' => (float) ($data['concerned_amount'] ?? 0),
                'conformity' => $data['conformity'] ?? 'total',
                'has_blocking_reserve' => (bool) ($data['has_blocking_reserve'] ?? false),
                'reserves' => $data['reserves'] ?? null,
                'constated_by' => $userId,
                'constated_at' => now(),
                'status' => 'constated',
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Certifie le service fait constaté. Contrôles : l'acte doit être « constaté » ; le certificateur
     * doit être DISTINCT de l'agent constatateur (SoD) ; une réserve bloquante interdit la
     * certification tant qu'elle n'est pas levée.
     */
    public function certify(ServiceCertification $certification, string $userId): ServiceCertification
    {
        if ($certification->status !== 'constated') {
            throw ValidationException::withMessages(['status' => 'Seul un service fait constaté peut être certifié.']);
        }

        // Séparation des fonctions : le certificateur ne peut pas être l'agent qui a constaté.
        $this->sod->assertDistinctActor($certification->constated_by, $userId, 'la certification du service fait');

        if ($certification->has_blocking_reserve) {
            throw ValidationException::withMessages(['reserves' => 'Une réserve bloquante empêche la certification : levez la réserve au préalable.']);
        }

        return DB::transaction(function () use ($certification, $userId) {
            $certification->update([
                'status' => 'certified',
                'certified_by' => $userId,
                'certified_at' => now(),
            ]);

            return $certification->fresh();
        });
    }

    /** Lève une réserve bloquante (autorise ensuite la certification). */
    public function liftBlockingReserve(ServiceCertification $certification, string $userId): ServiceCertification
    {
        $certification->update(['has_blocking_reserve' => false]);

        return $certification->fresh();
    }
}
