<?php

namespace App\Console\Commands;

use App\Enums\AnomalyStatus;
use App\Enums\DifferenceStatus;
use App\Models\Anomaly;
use App\Models\Exercise;
use App\Models\ReconciliationDifference;
use App\Models\User;
use App\Notifications\MonitoringCriticalNotification;
use App\Services\Monitoring\AccountingReconciliationService;
use App\Services\Monitoring\AlertService;
use App\Services\Monitoring\AnomalyDetectionService;
use App\Services\Monitoring\BankStatementReconciliationService;
use App\Services\Monitoring\BudgetReconciliationService;
use App\Services\Monitoring\ReconciliationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Contrôle automatique périodique du module de suivi (Lot 9, §46). Exécute tous les rapprochements
 * (chaîne, comptable, budgétaire/PAP, bancaire), escalade les écarts significatifs en anomalies, lève
 * les alertes, puis notifie les responsables du contrôle en cas de risques CRITIQUES ouverts. À
 * planifier quotidiennement.
 */
class MonitoringScanCommand extends Command
{
    protected $signature = 'monitoring:scan';

    protected $description = 'Rapprochements, détection d\'anomalies/alertes et notification des risques critiques';

    public function handle(
        ReconciliationService $chain,
        AccountingReconciliationService $accounting,
        BudgetReconciliationService $budget,
        BankStatementReconciliationService $bank,
        AnomalyDetectionService $detection,
        AlertService $alerts,
    ): int {
        $exercise = Exercise::current();
        if (! $exercise) {
            $this->warn('Aucun exercice courant : scan ignoré.');

            return self::SUCCESS;
        }

        $differences = array_sum($chain->runAll($exercise))
            + count($accounting->paymentAccounting($exercise))
            + array_sum($budget->run($exercise));
        $bank->reconcileAll($exercise);
        $anomalies = $detection->scan($exercise);
        $raised = $alerts->detect($exercise);

        $this->info("Scan : {$differences} écart(s), {$anomalies} anomalie(s), {$raised} alerte(s).");

        $criticalAnomalies = Anomaly::query()->whereIn('status', AnomalyStatus::OPEN)->where('severity', 'critical')->count();
        $unresolved = ReconciliationDifference::query()->whereIn('status', DifferenceStatus::OPEN)->count();

        if ($criticalAnomalies === 0 && $unresolved === 0) {
            return self::SUCCESS;
        }

        $managers = User::query()->where('status', 'active')->permission('anomaly.resolve')->get();
        if ($managers->isNotEmpty()) {
            Notification::send($managers, new MonitoringCriticalNotification($criticalAnomalies, $unresolved));
            $this->info("{$managers->count()} responsable(s) notifié(s).");
        }

        return self::SUCCESS;
    }
}
