<?php

namespace App\Models;

use App\Support\Traits\HasUuidPrimaryKey;
use Illuminate\Database\Eloquent\Model;

/** Catalogue des types de poste (grade) — séparation poste/personne (Lot 2). */
class PositionType extends Model
{
    use HasUuidPrimaryKey;

    protected $fillable = ['code', 'label', 'category', 'hierarchy_level', 'is_active'];

    protected function casts(): array
    {
        return ['hierarchy_level' => 'integer', 'is_active' => 'boolean'];
    }
}
