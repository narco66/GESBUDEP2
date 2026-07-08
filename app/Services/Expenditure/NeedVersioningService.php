<?php

namespace App\Services\Expenditure;

use App\Models\Need;
use App\Models\NeedVersion;
use Illuminate\Support\Facades\DB;

/**
 * Versionnage par SNAPSHOTS IMMUABLES (Lot 4, §13). Fige l'état courant d'un besoin (en-tête + lignes)
 * dans `need_versions`/`need_version_lines`, numéroté V1/V2/V3, avec empreinte SHA-256. La version
 * validée n'est jamais écrasée ; une révision crée une nouvelle version. Aucune valeur n'est déduite du
 * client — tout provient de l'état persisté du besoin.
 */
class NeedVersioningService
{
    /**
     * Fige l'état courant du besoin en une nouvelle version immuable.
     *
     * @param  array<string, mixed>  $meta  reason, change_type, financial_impact, user_id
     */
    public function snapshot(Need $need, array $meta = []): NeedVersion
    {
        $need->loadMissing('lines');

        return DB::transaction(function () use ($need, $meta) {
            $no = (int) $need->current_version_no + 1;

            $header = [
                'subject' => $need->subject,
                'need_type' => $need->need_type,
                'priority' => $need->priority,
                'organization_unit_id' => $need->organization_unit_id,
                'beneficiary' => $need->beneficiary,
                'budget_line_id' => $need->budget_line_id,
                'pap_item_id' => $need->pap_item_id,
                'currency_id' => $need->currency_id,
                'estimated_amount' => (float) $need->estimated_amount,
                'justification' => $need->justification,
                'observations' => $need->observations,
                'pap_status' => $need->pap_status,
                'desired_date' => $need->desired_date?->toDateString(),
            ];

            $lines = $need->lines->map(fn ($l) => [
                'description' => $l->description, 'item_type' => $l->item_type,
                'unit_of_measure' => $l->unit_of_measure, 'quantity' => (float) $l->quantity,
                'unit_price' => (float) $l->unit_price, 'amount' => (float) $l->estimated_amount,
                'budget_line_id' => $l->budget_line_id, 'specifications' => $l->specifications,
            ])->all();

            $sha = hash('sha256', json_encode(['h' => $header, 'l' => $lines], JSON_THROW_ON_ERROR));

            $version = NeedVersion::query()->create(array_merge($header, [
                'need_id' => $need->id,
                'version_no' => $no,
                'version_label' => $need->reference.'-V'.$no,
                'snapshot_status' => $need->status,
                'reason' => $meta['reason'] ?? null,
                'change_type' => $meta['change_type'] ?? null,
                'financial_impact' => $meta['financial_impact'] ?? null,
                'sha256' => $sha,
                'created_by' => $meta['user_id'] ?? auth()->id(),
            ]));

            foreach ($lines as $line) {
                $version->lines()->create($line);
            }

            // `current_version_no` n'est pas un champ métier : mise à jour permise même sur besoin validé.
            $need->update(['current_version_no' => $no]);

            return $version->load('lines');
        });
    }

    public function currentVersion(Need $need): ?NeedVersion
    {
        return $need->versions()->first();
    }
}
