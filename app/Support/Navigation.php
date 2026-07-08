<?php

namespace App\Support;

use App\Models\Need;
use Illuminate\Support\Facades\Auth;

/**
 * Filtrage du menu latéral et redirections post-connexion selon les habilitations Spatie.
 */
class Navigation
{
    /** @var array<string, string|null> route name => permission (null = accessible à tout utilisateur authentifié) */
    private const ROUTE_PERMISSIONS = [
        'dashboard' => 'dashboard.view',
        'dashboard.executive' => 'dashboard.executive.view',
        'referentiels.nomenclature' => 'nomenclature.view',
        'referentiels.funding-sources' => 'funding_sources.view',
        'referentiels.partners' => 'partners.view',
        'referentiels.tiers' => 'tiers.view',
        'referentiels.organization' => 'organization.view',
        'planification.pap' => 'pap.view',
        'planification.cadres-logiques' => 'rbm.view',
        'planification.indicateurs' => 'indicators.view',
        'budget.exercises' => 'budget.view',
        'budget.lines' => 'budget.view',
        'budget.movements' => 'budget.view',
        'depense.overview' => 'dashboard.view',
        'depense.besoins' => 'needs.view',
        'depense.engagements' => 'commitments.view',
        'depense.liquidations' => 'liquidations.view',
        'depense.ordonnancements' => 'payment_orders.view',
        'depense.bordereaux' => 'payment_orders.view',
        'depense.paiements' => 'payments.view',
        'depense.paiements.lots' => 'payments.view',
        'suivi.risques' => 'monitoring.view',
        'suivi.dossiers' => 'monitoring.view',
        'suivi.budget' => 'monitoring.view',
        'suivi.rapprochements' => 'reconciliation.view',
        'suivi.anomalies' => 'anomaly.view',
        'suivi.performance' => 'performance.manage',
        'reporting.index' => 'reports.view',
        'bi.analytics' => 'bi.view',
        'formation' => 'dashboard.view',
        'administration.users' => 'users.manage',
        'administration.assignments' => 'assignments.view',
        'administration.audit' => 'audit.view',
        'administration.status-history' => 'workflow.view',
        'administration.documents' => 'documents.view',
        'administration.roles' => 'roles.manage',
        'administration.habilitations' => 'roles.manage',
        'administration.access-simulator' => 'roles.manage',
        'administration.delegations' => 'delegations.manage',
        'administration.login-logs' => 'login_logs.view',
        'administration.api-tokens' => 'api.tokens.manage',
        'administration.integrations' => 'integrations.view',
        'administration.imports' => 'imports.view',
    ];

    public static function canAccessRoute(string $route): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        $permission = self::ROUTE_PERMISSIONS[$route] ?? null;

        return $permission === null || $user->can($permission);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function filterMenuItems(array $items): array
    {
        $filtered = [];

        foreach ($items as $item) {
            if (isset($item['children'])) {
                $children = array_values(array_filter(
                    $item['children'],
                    fn (array $child) => self::canAccessRoute($child['route'])
                ));
                if ($children === []) {
                    continue;
                }
                $item['children'] = $children;
                $filtered[] = $item;

                continue;
            }

            if (self::canAccessRoute($item['route'])) {
                $filtered[] = $item;
            }
        }

        return $filtered;
    }

    /** URL par défaut après connexion (brouillons en priorité pour les Experts). */
    public static function postLoginUrl(): string
    {
        $user = Auth::user();
        if (! $user) {
            return route('dashboard');
        }

        $intended = session()->pull('url.intended');
        if (is_string($intended) && $intended !== '') {
            try {
                if (self::canAccessUrl($intended)) {
                    return $intended;
                }
            } catch (\Throwable) {
                // URL intended invalide ou route introuvable : ignorer.
            }
        }

        if ($user->can('needs.view')) {
            $hasDrafts = Need::query()
                ->where('status', 'draft')
                ->where(fn ($q) => $q->where('requester_id', $user->id)->orWhere('created_by', $user->id))
                ->exists();

            if ($hasDrafts) {
                session()->flash('scopeFilter', 'my_drafts');
                session()->flash('info', 'Reprenez vos brouillons enregistrés ci-dessous.');

                return route('depense.besoins');
            }

            if ($user->can('needs.create')) {
                return route('depense.besoins');
            }
        }

        return route('dashboard');
    }

    private static function canAccessUrl(string $url): bool
    {
        $path = parse_url($url, PHP_URL_PATH) ?? '/';
        $route = app('router')->getRoutes()->match(request()->create($path));
        $name = $route->getName();

        return $name ? self::canAccessRoute($name) : true;
    }

    /** Redirige vers « Expression de besoins » si l'utilisateur n'a pas accès aux engagements. */
    public static function redirectIfCannotAccessEngagements(): ?string
    {
        $user = Auth::user();
        if (! $user || $user->can('commitments.view')) {
            return null;
        }

        if ($user->can('needs.view')) {
            session()->flash('scopeFilter', 'my_drafts');
            session()->flash('info', 'Vos saisies en brouillon se trouvent dans « Expression de besoins », pas dans Engagements.');

            return route('depense.besoins');
        }

        return null;
    }
}
