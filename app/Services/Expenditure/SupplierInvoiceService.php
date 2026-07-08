<?php

namespace App\Services\Expenditure;

use App\Models\Commitment;
use App\Models\SupplierInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistrement et contrôle des factures fournisseur. Applique l'ANTI-DOUBLON (unicité fournisseur +
 * numéro + exercice) et le contrôle formel (numéro requis, cohérence HT/TVA/TTC). Une facture annulée
 * ou déjà liquidée ne peut pas être réutilisée.
 */
class SupplierInvoiceService
{
    /**
     * Facture active (non archivée) déjà enregistrée pour ce (fournisseur, numéro, exercice), s'il y en a.
     */
    public function findActive(string $thirdPartyId, string $reference, string $exerciseId): ?SupplierInvoice
    {
        return SupplierInvoice::query()
            ->where('third_party_id', $thirdPartyId)
            ->where('reference', $reference)
            ->where('exercise_id', $exerciseId)
            ->first();
    }

    /**
     * Enregistre (ou réutilise) la facture liée à un engagement, avec contrôle formel et anti-doublon.
     * Une facture existante déjà liquidée/rejetée/annulée est refusée (pas de réutilisation) ; une
     * facture « registered » identique est réutilisée (même dossier).
     *
     * @param  array{invoice_reference?: ?string, invoice_date?: ?string, amount_ht?: float|int, taxes_amount?: float|int, amount_ttc?: float|int, due_date?: ?string, contract_reference?: ?string, invoice_type?: ?string}  $data
     */
    public function register(Commitment $commitment, array $data): SupplierInvoice
    {
        $commitment->loadMissing('exercise');
        $reference = trim((string) ($data['invoice_reference'] ?? ''));
        if ($reference === '') {
            throw ValidationException::withMessages(['invoice_reference' => 'Le numéro de facture est obligatoire.']);
        }

        return DB::transaction(function () use ($commitment, $data, $reference) {
            $existing = $this->findActive($commitment->third_party_id, $reference, $commitment->exercise_id);
            if ($existing) {
                if ($existing->status !== 'registered') {
                    throw ValidationException::withMessages([
                        'invoice_reference' => 'Facture déjà utilisée (statut : '.$existing->status.') : une facture annulée ou déjà liquidée ne peut pas être réutilisée.',
                    ]);
                }

                return $existing;
            }

            // Contrôle formel : cohérence HT + TVA = TTC (recalculé serveur si TTC non fourni).
            $ht = max(0, (float) ($data['amount_ht'] ?? 0));
            $taxes = max(0, (float) ($data['taxes_amount'] ?? 0));
            $ttc = (float) ($data['amount_ttc'] ?? ($ht + $taxes));
            if ($ht > 0 && abs($ht + $taxes - $ttc) > 0.01) {
                throw ValidationException::withMessages(['amount_ttc' => 'Incohérence facture : HT + TVA ≠ TTC.']);
            }

            return SupplierInvoice::query()->create([
                'exercise_id' => $commitment->exercise_id,
                'third_party_id' => $commitment->third_party_id,
                'commitment_id' => $commitment->id,
                'reference' => $reference,
                'invoice_type' => $data['invoice_type'] ?? 'invoice',
                'issue_date' => $data['invoice_date'] ?? now()->toDateString(),
                'reception_date' => now()->toDateString(),
                'due_date' => $data['due_date'] ?? null,
                'amount_ht' => $ht,
                'taxes_amount' => $taxes,
                'amount_ttc' => $ttc,
                'currency_id' => $commitment->currency_id,
                'contract_reference' => $data['contract_reference'] ?? $commitment->contract?->reference,
                'status' => 'registered',
                'created_by' => auth()->id(),
            ]);
        });
    }

    /** Marque la facture comme liquidée (usage unique : elle ne pourra plus être réutilisée). */
    public function markLiquidated(SupplierInvoice $invoice): void
    {
        $invoice->update(['status' => 'liquidated']);
    }

    /** Annule la facture (par ex. facture erronée) : elle ne pourra plus être réutilisée. */
    public function cancel(SupplierInvoice $invoice): SupplierInvoice
    {
        if ($invoice->status === 'liquidated') {
            throw ValidationException::withMessages(['status' => 'Une facture déjà liquidée ne peut pas être annulée directement.']);
        }
        $invoice->update(['status' => 'cancelled']);

        return $invoice->fresh();
    }
}
