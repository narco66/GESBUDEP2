<?php

namespace App\Services\ThirdParty;

use App\Models\ThirdParty;
use App\Models\ThirdPartyMerge;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fusion contrôlée de doublons de tiers (Lot 5) : toutes les relations (opérations de la chaîne,
 * comptes bancaires, contacts, adresses, documents, catégories, profil fiscal) sont REDIRIGÉES vers la
 * fiche principale ; la fiche absorbée est ARCHIVÉE (conservée, rattachée à la principale) — l'historique
 * n'est jamais supprimé. La fusion est motivée et tracée (third_party_merges).
 */
class ThirdPartyMergeService
{
    /** Tables portant `third_party_id` redirigées par simple mise à jour de la clé étrangère. */
    private const REDIRECT_TABLES = [
        'commitments', 'contracts', 'payment_orders', 'supplier_invoices',
        'bank_account_changes', 'third_party_contacts', 'third_party_addresses', 'third_party_documents',
    ];

    public function merge(ThirdParty $primary, ThirdParty $duplicate, string $reason, string $userId): ThirdPartyMerge
    {
        if ($primary->id === $duplicate->id) {
            throw ValidationException::withMessages(['merge' => 'Impossible de fusionner un tiers avec lui-même.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de fusion est obligatoire.']);
        }
        if (in_array($duplicate->status, ['archived'], true)) {
            throw ValidationException::withMessages(['merge' => 'La fiche à fusionner est déjà archivée.']);
        }

        return DB::transaction(function () use ($primary, $duplicate, $reason, $userId) {
            $moved = [];

            // Relations « simples » : redirection directe de la clé étrangère.
            foreach (self::REDIRECT_TABLES as $t) {
                $count = DB::table($t)->where('third_party_id', $duplicate->id)->update(['third_party_id' => $primary->id]);
                if ($count > 0) {
                    $moved[$t] = $count;
                }
            }

            // Comptes bancaires : déplacer ceux qui ne créent pas de doublon (IBAN + devise) sur la principale.
            foreach ($duplicate->bankAccounts()->get() as $acc) {
                $collide = $primary->bankAccounts()
                    ->where('iban_or_account', $acc->iban_or_account)
                    ->where('currency_id', $acc->currency_id)->exists();
                if (! $collide) {
                    $acc->update(['third_party_id' => $primary->id, 'is_primary' => false]);
                    $moved['bank_accounts'] = ($moved['bank_accounts'] ?? 0) + 1;
                }
            }

            // Catégories : fusion des liens (sans doublon de paire).
            $dupCats = DB::table('third_party_category_links')->where('third_party_id', $duplicate->id)->pluck('third_party_category_id');
            foreach ($dupCats as $catId) {
                $exists = DB::table('third_party_category_links')
                    ->where('third_party_id', $primary->id)->where('third_party_category_id', $catId)->exists();
                if ($exists) {
                    DB::table('third_party_category_links')->where('third_party_id', $duplicate->id)->where('third_party_category_id', $catId)->delete();
                } else {
                    DB::table('third_party_category_links')->where('third_party_id', $duplicate->id)->where('third_party_category_id', $catId)->update(['third_party_id' => $primary->id]);
                    $moved['categories'] = ($moved['categories'] ?? 0) + 1;
                }
            }

            // Profil fiscal : n'est déplacé que si la principale n'en a pas (unicité).
            if (! $primary->taxProfile()->exists() && $duplicate->taxProfile()->exists()) {
                $duplicate->taxProfile()->update(['third_party_id' => $primary->id]);
                $moved['tax_profile'] = 1;
            }

            // La fiche absorbée est archivée et rattachée à la principale (conservation de l'historique).
            $duplicate->update([
                'status' => 'archived',
                'parent_id' => $primary->id,
                'notes' => 'Fusionné vers '.$primary->code.' — '.$reason,
            ]);

            return ThirdPartyMerge::query()->create([
                'primary_third_party_id' => $primary->id,
                'merged_third_party_id' => $duplicate->id,
                'reason' => $reason,
                'relations_moved' => $moved,
                'performed_by' => $userId,
                'performed_at' => now(),
            ]);
        });
    }
}
