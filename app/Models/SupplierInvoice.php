<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Facture (ou demande de paiement) du fournisseur enregistrée en vue d'une liquidation. Unique par
 * (fournisseur, numéro, exercice) : une facture annulée ou déjà liquidée ne doit pas être réutilisée.
 */
class SupplierInvoice extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'exercise_id', 'third_party_id', 'commitment_id', 'reference', 'invoice_type',
        'issue_date', 'reception_date', 'due_date', 'amount_ht', 'taxes_amount', 'amount_ttc',
        'currency_id', 'exchange_rate', 'contract_reference', 'period_start', 'period_end',
        'mail_registration_no', 'has_document', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'reception_date' => 'date',
            'due_date' => 'date',
            'period_start' => 'date',
            'period_end' => 'date',
            'amount_ht' => 'decimal:4',
            'taxes_amount' => 'decimal:4',
            'amount_ttc' => 'decimal:4',
            'exchange_rate' => 'decimal:10',
            'has_document' => 'boolean',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }

    public function commitment(): BelongsTo
    {
        return $this->belongsTo(Commitment::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SupplierInvoiceLine::class);
    }

    public function liquidations(): HasMany
    {
        return $this->hasMany(Liquidation::class);
    }
}
