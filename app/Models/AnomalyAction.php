<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Journal d'un événement du cycle de vie d'une anomalie (§24.3) : transition de statut ou commentaire. */
class AnomalyAction extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'anomaly_id', 'action', 'from_status', 'to_status', 'comment', 'performed_by', 'performed_at',
    ];

    protected function casts(): array
    {
        return ['performed_at' => 'datetime'];
    }

    public function anomaly(): BelongsTo
    {
        return $this->belongsTo(Anomaly::class);
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
