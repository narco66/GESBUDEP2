<?php

namespace Database\Seeders;

use App\Models\ApprovalLimit;
use Illuminate\Database\Seeder;

/**
 * Plafonds d'autorisation CEEAC — Lot 4. Échelle indicative de compétence par grade sur l'engagement et
 * l'ordonnancement (montants en XAF), avec chaîne d'escalade ascendante (expert → chef de service →
 * directeur → secrétaire général → président). Ces valeurs sont CONFIGURABLES ; elles illustrent le
 * moteur de plafonds et alimentent l'escalade automatique. Idempotent.
 */
class ApprovalLimitSeeder extends Seeder
{
    /**
     * @var array<int, array{operation:string, subject:string, max:float|null, escalate:string|null}>
     */
    private const LADDER = [
        // Engagement : bande de compétence croissante par grade.
        ['operation' => 'commitment', 'subject' => 'expert', 'max' => 5_000_000, 'escalate' => 'chef-de-service'],
        ['operation' => 'commitment', 'subject' => 'chef-de-service', 'max' => 25_000_000, 'escalate' => 'directeur'],
        ['operation' => 'commitment', 'subject' => 'directeur', 'max' => 100_000_000, 'escalate' => 'secretaire-general'],
        ['operation' => 'commitment', 'subject' => 'secretaire-general', 'max' => 500_000_000, 'escalate' => 'president'],
        ['operation' => 'commitment', 'subject' => 'president', 'max' => null, 'escalate' => null],

        // Ordonnancement : réservé aux autorités exécutives.
        ['operation' => 'payment_order', 'subject' => 'secretaire-general', 'max' => 1_000_000_000, 'escalate' => 'president'],
        ['operation' => 'payment_order', 'subject' => 'president', 'max' => null, 'escalate' => null],
    ];

    public function run(): void
    {
        foreach (self::LADDER as $rule) {
            ApprovalLimit::query()->updateOrCreate(
                [
                    'subject_kind' => 'role',
                    'subject_ref' => $rule['subject'],
                    'operation' => $rule['operation'],
                    'currency' => 'XAF',
                    'funding_source_id' => null,
                ],
                [
                    'min_amount' => 0,
                    'max_amount' => $rule['max'],
                    'escalation_subject_kind' => $rule['escalate'] ? 'role' : null,
                    'escalation_subject_ref' => $rule['escalate'],
                    'is_active' => true,
                    'act_reference' => 'Référentiel indicatif des plafonds CEEAC',
                    'description' => 'Plafond '.$rule['operation'].' — grade '.$rule['subject'],
                ],
            );
        }
    }
}
