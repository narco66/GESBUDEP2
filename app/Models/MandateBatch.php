<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Bordereau de mandats : regroupement d'ordonnancements émis, préparé par l'ordonnateur et transmis
 * à l'Agent comptable pour prise en charge. Porte le total, le nombre de mandats et le suivi de
 * transmission/accusé de réception.
 */
class MandateBatch extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'exercise_id', 'organization_unit_id', 'reference', 'batch_date',
        'total_amount', 'items_count', 'status',
        'created_by', 'transmitted_by', 'transmitted_at', 'acknowledged_by', 'acknowledged_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'batch_date' => 'date',
            'transmitted_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'total_amount' => 'decimal:4',
            'items_count' => 'integer',
        ];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MandateBatchItem::class);
    }

    public function transmissions(): HasMany
    {
        return $this->hasMany(MandateTransmission::class);
    }

    /** Transmission courante (la plus récente) du bordereau. */
    public function transmission(): HasOne
    {
        return $this->hasOne(MandateTransmission::class)->latestOfMany();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function transmitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transmitted_by');
    }

    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }
}
