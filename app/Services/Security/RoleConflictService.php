<?php

namespace App\Services\Security;

use App\Models\RoleIncompatibility;
use App\Models\RoleProfile;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Contrôle des INCOMPATIBILITÉS de rôles (Lot 6, §29). Vérifie qu'un cumul de rôles ne viole pas la
 * séparation des fonctions, à l'ATTRIBUTION, à l'AFFECTATION, à la TRANSITION et à la SIGNATURE. La
 * matrice (table role_incompatibilities) peut être exprimée par rôles précis ou par FILIÈRES ; la filière
 * d'un rôle CEEAC provient de role_profiles, celle des rôles fonctionnels d'une table de correspondance.
 * Les rôles transverses/techniques (administration, suivi, consultation) sont exemptés.
 */
class RoleConflictService
{
    /** Filière des rôles fonctionnels historiques (les rôles CEEAC sont classés via role_profiles). */
    private const FUNCTIONAL_CATEGORIES = [
        'initiateur' => 'operational',
        'liquidateur' => 'operational',
        'gestionnaire_credits' => 'budget',
        'controleur_financier' => 'financial_control',
        'ordonnateur' => 'executive',
        'decideur' => 'executive',
        'comptable' => 'accounting',
        'auditeur' => 'audit',
        'responsable_se' => 'cross_cutting',
        'consultant' => 'cross_cutting',
        'administrateur' => 'cross_cutting',
        'administrateur_fonctionnel' => 'cross_cutting',
    ];

    /** @var array<string, string>|null memo rôle → filière */
    private ?array $categoryMap = null;

    /** Deux rôles sont-ils incompatibles dans ce contexte (par paire précise OU par filières) ? */
    public function areIncompatible(string $roleA, string $roleB, string $context = 'all'): bool
    {
        if ($roleA === $roleB) {
            return false;
        }

        if ($this->hasRow('role', $roleA, $roleB, $context)) {
            return true;
        }

        $catA = $this->categoryOf($roleA);
        $catB = $this->categoryOf($roleB);
        if ($catA !== null && $catB !== null && $catA !== $catB) {
            return $this->hasRow('category', $catA, $catB, $context);
        }

        return false;
    }

    /**
     * Parmi $roleNames, ceux qui sont incompatibles avec $roleName dans ce contexte.
     *
     * @param  array<int, string>  $roleNames
     * @return array<int, string>
     */
    public function incompatibleAmong(string $roleName, array $roleNames, string $context = 'all'): array
    {
        return array_values(array_filter(
            $roleNames,
            fn (string $other) => $this->areIncompatible($roleName, $other, $context),
        ));
    }

    /**
     * Paires incompatibles présentes dans un ensemble de rôles.
     *
     * @param  array<int, string>  $roleNames
     * @return array<int, array{0:string, 1:string}>
     */
    public function conflictsAmong(array $roleNames, string $context = 'all'): array
    {
        $roleNames = array_values(array_unique($roleNames));
        $conflicts = [];
        for ($i = 0; $i < count($roleNames); $i++) {
            for ($j = $i + 1; $j < count($roleNames); $j++) {
                if ($this->areIncompatible($roleNames[$i], $roleNames[$j], $context)) {
                    $conflicts[] = [$roleNames[$i], $roleNames[$j]];
                }
            }
        }

        return $conflicts;
    }

    /**
     * ATTRIBUTION / AFFECTATION : lève une ValidationException si conférer $roleName à $user crée une
     * incompatibilité avec l'un de ses rôles actuels.
     */
    public function assertRoleAssignable(User $user, string $roleName, string $context = 'cumulation'): void
    {
        $conflicting = $this->incompatibleAmong($roleName, $user->getRoleNames()->all(), $context);
        if ($conflicting !== []) {
            throw ValidationException::withMessages([
                'role_conflict' => sprintf(
                    'Incompatibilité de fonctions : le rôle « %s » ne peut pas être cumulé avec « %s ».',
                    $roleName,
                    implode(', ', $conflicting),
                ),
            ]);
        }
    }

    /** Alias métier pour l'affectation à un poste conférant un rôle. */
    public function assertAffectationAllowed(User $user, string $roleName): void
    {
        $this->assertRoleAssignable($user, $roleName, 'cumulation');
    }

    /**
     * Lève une ValidationException si un ensemble de rôles contient une paire incompatible (validation
     * d'une configuration, ex. écran d'administration).
     *
     * @param  array<int, string>  $roleNames
     */
    public function assertCanCumulate(array $roleNames, string $context = 'cumulation'): void
    {
        $conflicts = $this->conflictsAmong($roleNames, $context);
        if ($conflicts !== []) {
            [$a, $b] = $conflicts[0];
            throw ValidationException::withMessages([
                'role_conflict' => "Incompatibilité de fonctions : les rôles « {$a} » et « {$b} » ne peuvent pas être cumulés.",
            ]);
        }
    }

    /** SIGNATURE : les rôles du signataire ne doivent pas comporter d'incompatibilité de signature. */
    public function assertSignatureAllowed(User $user): void
    {
        $conflicts = $this->conflictsAmong($user->getRoleNames()->all(), 'signature');
        if ($conflicts !== []) {
            [$a, $b] = $conflicts[0];
            throw ValidationException::withMessages([
                'role_conflict' => "Signature impossible : le cumul des rôles « {$a} » et « {$b} » est incompatible avec l'acte de signature.",
            ]);
        }
    }

    /** Filière (catégorie) d'un rôle : role_profiles pour les rôles CEEAC, correspondance pour le reste. */
    public function categoryOf(string $roleName): ?string
    {
        return $this->categories()[$roleName] ?? null;
    }

    /** @return array<string, string> */
    private function categories(): array
    {
        if ($this->categoryMap !== null) {
            return $this->categoryMap;
        }

        $map = self::FUNCTIONAL_CATEGORIES;
        RoleProfile::query()->with('role:id,name')->get()->each(function (RoleProfile $profile) use (&$map) {
            $name = $profile->role?->name;
            if ($name && $profile->category) {
                $map[$name] = $profile->category;
            }
        });

        return $this->categoryMap = $map;
    }

    private function hasRow(string $kind, string $x, string $y, string $context): bool
    {
        $a = min($x, $y);
        $b = max($x, $y);

        return RoleIncompatibility::query()
            ->activeIn($context)
            ->where('kind', $kind)
            ->where('ref_a', $a)
            ->where('ref_b', $b)
            ->exists();
    }
}
