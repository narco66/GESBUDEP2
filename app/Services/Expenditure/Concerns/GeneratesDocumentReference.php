<?php

namespace App\Services\Expenditure\Concerns;

use Illuminate\Database\Eloquent\Model;

trait GeneratesDocumentReference
{
    /**
     * Génère une référence séquentielle « PREFIX-{annee}-{NNNN} » robuste.
     *
     * Fondée sur le MAX du suffixe existant (y compris les enregistrements soft-deleted, qui
     * conservent leur référence dans l'index unique) plutôt que sur un count() : évite les
     * collisions après suppression logique. En cas de course, la contrainte d'unicité en base
     * reste le garde-fou (l'insertion en double est rejetée, jamais dupliquée silencieusement).
     *
     * @param  class-string<Model>  $modelClass
     */
    protected function nextReference(string $modelClass, string $prefix, int $fiscalYear): string
    {
        $pattern = sprintf('%s-%d-', $prefix, $fiscalYear);

        $last = $modelClass::withTrashed()
            ->where('reference', 'like', $pattern.'%')
            ->orderByDesc('reference')
            ->value('reference');

        $next = $last ? ((int) substr((string) strrchr($last, '-'), 1)) + 1 : 1;

        return sprintf('%s-%d-%04d', $prefix, $fiscalYear, $next);
    }
}
