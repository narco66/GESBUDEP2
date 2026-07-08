<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pièce documentaire d'un tiers (registre de commerce, attestations, statuts, pouvoir…), avec ses
 * dates de validité, sa version, son empreinte et sa référence GED. Le statut suit l'expiration.
 */
class ThirdPartyDocument extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'third_party_id', 'doc_type', 'label', 'number', 'issue_date', 'expiry_date', 'status',
        'version', 'confidentiality', 'document_id', 'sha256', 'original_name', 'uploaded_by', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'version' => 'integer',
        ];
    }

    public function thirdParty(): BelongsTo
    {
        return $this->belongsTo(ThirdParty::class);
    }

    public function gedDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
