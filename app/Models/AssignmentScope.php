<?php

namespace App\Models;

use App\Enums\ScopeType;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Périmètre spécifique d'une affectation (Lot 3). */
class AssignmentScope extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['user_assignment_id', 'scope_type', 'scope_value'];

    public function typeEnum(): ?ScopeType
    {
        return ScopeType::tryFrom((string) $this->scope_type);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(UserAssignment::class, 'user_assignment_id');
    }
}
