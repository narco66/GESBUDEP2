<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RbmNode extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'version_id', 'node_type_id', 'parent_id', 'organization_unit_id',
        'code', 'label', 'description', 'start_date', 'end_date', 'status',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(RbmVersion::class, 'version_id');
    }

    public function nodeType(): BelongsTo
    {
        return $this->belongsTo(RbmNodeType::class, 'node_type_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    public function indicators(): HasMany
    {
        return $this->hasMany(Indicator::class);
    }

    public function papItems(): HasMany
    {
        return $this->hasMany(PapItem::class);
    }
}
