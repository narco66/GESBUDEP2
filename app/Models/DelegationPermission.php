<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Permission spécifique conférée par un acte de délégation (Lot 5). */
class DelegationPermission extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['delegation_id', 'permission_name'];

    public function delegation(): BelongsTo
    {
        return $this->belongsTo(Delegation::class);
    }
}
