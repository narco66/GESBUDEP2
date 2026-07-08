<?php

namespace App\Models;

use App\Enums\RoleCategory;
use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

/**
 * Métadonnées institutionnelles d'un rôle CEEAC (Lot 1), rattachées à un rôle Spatie. Porte la catégorie
 * fonctionnelle, le grade hiérarchique, la filière/structure de rattachement et les rôles fonctionnels
 * d'origine (mapping de migration).
 */
class RoleProfile extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = [
        'role_id', 'code', 'category', 'grade_level', 'is_institutional',
        'org_unit_type', 'default_org_code', 'description', 'mapped_from', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'grade_level' => 'integer',
            'is_institutional' => 'boolean',
            'is_active' => 'boolean',
            'mapped_from' => 'array',
        ];
    }

    public function categoryEnum(): ?RoleCategory
    {
        return RoleCategory::tryFrom((string) $this->category);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }
}
