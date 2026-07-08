<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'exercise_id', 'document_type_id', 'title', 'classification',
        'current_version_no', 'retention_until', 'legal_hold', 'status',
    ];

    protected function casts(): array
    {
        return [
            'current_version_no' => 'integer',
            'retention_until' => 'date',
            'legal_hold' => 'boolean',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_no');
    }

    public function links(): HasMany
    {
        return $this->hasMany(DocumentLink::class);
    }

    public function latestVersion(): ?DocumentVersion
    {
        return $this->versions()->first();
    }
}
