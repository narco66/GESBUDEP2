<?php

namespace App\Providers;

use App\Models\Alert;
use App\Models\Anomaly;
use App\Models\BudgetMovement;
use App\Models\Commitment;
use App\Models\CorrectiveActionPlan;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\NeedModification;
use App\Models\Payment;
use App\Models\ReconciliationDifference;
use App\Models\User;
use App\Models\UserAssignment;
use App\Observers\AuditableObserver;
use App\Policies\NeedPolicy;
use App\Policies\UserAssignmentPolicy;
use App\Reports\ReportRegistry;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ReportRegistry::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $observer = AuditableObserver::class;
        $models = [
            Need::class,
            Commitment::class,
            User::class,
            BudgetMovement::class,
            Liquidation::class,
            Payment::class,
            Anomaly::class,
            ReconciliationDifference::class,
            Alert::class,
            CorrectiveActionPlan::class,
            NeedModification::class,
            UserAssignment::class,
        ];

        foreach ($models as $model) {
            $model::observe($observer);
        }

        Gate::policy(Need::class, NeedPolicy::class);
        Gate::policy(UserAssignment::class, UserAssignmentPolicy::class);

        $this->registerBladeDirectives();
    }

    /**
     * Directives de formatage francophone (voir design/DESIGN_SYSTEM.md §3.8).
     */
    private function registerBladeDirectives(): void
    {
        // @montant($valeur) → 1 234 567 FCFA · @montant($valeur, 'EUR', 2)
        Blade::directive('montant', fn ($expr) => "<?php echo \\App\\Support\\Format::montant($expr); ?>");

        // @dateFr($date) → 12/06/2026
        Blade::directive('dateFr', fn ($expr) => "<?php echo \\App\\Support\\Format::dateFr($expr); ?>");

        // @dateHeureFr($date) → 12/06/2026 11:25
        Blade::directive('dateHeureFr', fn ($expr) => "<?php echo \\App\\Support\\Format::dateHeureFr($expr); ?>");

        // @pourcent($valeur) → 12,34 %
        Blade::directive('pourcent', fn ($expr) => "<?php echo \\App\\Support\\Format::percent($expr); ?>");
    }
}
