<?php

namespace App\Models;

use App\Enums\ScopeType;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

/** Périmètre par défaut d'un rôle (Lot 3). */
class RoleScope extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['role_id', 'scope_type', 'scope_value'];

    public function typeEnum(): ?ScopeType
    {
        return ScopeType::tryFrom((string) $this->scope_type);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
