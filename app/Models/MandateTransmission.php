<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Transmission d'un bordereau de mandats de l'ordonnateur vers l'Agent comptable, avec accusé de
 * réception. Trace la remise (émetteur/date/canal) et la prise en compte (récepteur/date).
 */
class MandateTransmission extends Model
{
    use HasUuidPrimaryKey, SoftDeletes;

    protected $fillable = [
        'mandate_batch_id', 'reference', 'channel',
        'transmitted_by', 'transmitted_at', 'received_by', 'received_at', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'transmitted_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MandateBatch::class, 'mandate_batch_id');
    }

    public function transmitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transmitted_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
