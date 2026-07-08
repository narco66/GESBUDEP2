<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrganizationUnit extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'version_id',
        'type_id',
        'parent_id',
        'code',
        'label',
        'short_label',
        'cost_center_code',
        'responsibility_center_code',
        'valid_from',
        'valid_to',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(OrganizationVersion::class, 'version_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnitType::class, 'type_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(UserAssignment::class, 'organization_unit_id');
    }
}
