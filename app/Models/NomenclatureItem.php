<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NomenclatureItem extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'version_id',
        'parent_id',
        'code',
        'label',
        'level_no',
        'account_code',
        'status',
        'valid_from',
        'valid_to',
    ];

    protected function casts(): array
    {
        return [
            'level_no' => 'integer',
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(NomenclatureVersion::class, 'version_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }
}
