<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVersion extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'document_id', 'version_no', 'storage_key', 'original_name', 'mime_type',
        'size_bytes', 'sha256', 'uploaded_by', 'uploaded_at', 'signature_status',
    ];

    protected function casts(): array
    {
        return [
            'version_no' => 'integer',
            'size_bytes' => 'integer',
            'uploaded_at' => 'datetime',
        ];
    }

    /**
     * Versionnage IMMUABLE : une version de document est write-once. Une fois créée, elle ne
     * peut être ni modifiée ni supprimée — toute correction passe par une NOUVELLE version
     * (DocumentService::addVersion). Garantit l'intégrité de la piste documentaire.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \RuntimeException('Une version de document est immuable : créez une nouvelle version.');
        });

        static::deleting(function (): void {
            throw new \RuntimeException('Une version de document ne peut pas être supprimée.');
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
