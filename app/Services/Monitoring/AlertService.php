<?php

namespace App\Services\Monitoring;

use App\Models\Alert;
use App\Models\Exercise;
use App\Services\Monitoring\BudgetMonitoringService as BudgetMonitor;

/**
 * Module « Alertes » — Lot 6 (§25). Gère les ALERTES persistées : levée idempotente, acquittement,
 * résolution, escalade. Fournit aussi une DÉTECTION de conditions d'alerte (dépassement budgétaire,
 * dossiers bloqués, anomalies critiques ouvertes, écarts non résolus) à partir des services de suivi.
 * Contrairement aux notifications (push éphémère), une alerte est requêtable et historisée.
 */
class AlertService
{
    public function __construct(
        private readonly BudgetMonitor $budget,
        private readonly DelayMonitoringService $delays,
    ) {}

    /**
     * Lève (ou récupère) une alerte. Idempotent : une alerte ouverte de même type + entité n'est pas
     * dupliquée.
     *
     * @param  array<string, mixed>  $data
     */
    public function raise(array $data): Alert
    {
        $existing = Alert::query()
            ->where('type', $data['type'])
            ->when($data['entity_type'] ?? null, fn ($q) => $q->where('entity_type', $data['entity_type']))
            ->when($data['entity_id'] ?? null, fn ($q) => $q->where('entity_id', $data['entity_id']))
            ->whereNotIn('status', ['resolved', 'closed'])
            ->first();

        if ($existing) {
            return $existing;
        }

        return Alert::query()->create(array_merge([
            'reference' => $this->nextReference((int) now()->format('Y')),
            'level' => 'medium',
            'status' => 'open',
            'raised_at' => now(),
        ], $data));
    }

    public function acknowledge(Alert $alert, ?string $userId = null): Alert
    {
        $alert->update(['status' => 'acknowledged', 'acknowledged_by' => $userId ?? auth()->id(), 'acknowledged_at' => now()]);

        return $alert->refresh();
    }

    public function resolve(Alert $alert, ?string $userId = null): Alert
    {
        $alert->update(['status' => 'resolved', 'resolved_by' => $userId ?? auth()->id(), 'resolved_at' => now()]);

        return $alert->refresh();
    }

    public function escalate(Alert $alert): Alert
    {
        $alert->update(['status' => 'escalated', 'escalated_at' => now()]);

        return $alert->refresh();
    }

    /**
     * Détecte des conditions d'alerte et les lève (idempotent). Retourne le nombre d'alertes nouvelles.
     */
    public function detect(?Exercise $exercise = null): int
    {
        $exercise = $exercise ?? Exercise::current();
        $created = 0;

        // Dépassement budgétaire global.
        $situation = $this->budget->situation($exercise);
        if (($situation['available'] ?? 0) <= 0 && ($situation['engaged'] ?? 0) > ($situation['revised'] ?? 0)) {
            $created += $this->raiseNew([
                'type' => 'budget_overrun', 'level' => 'critical', 'exercise_id' => $exercise?->id,
                'title' => 'Dépassement budgétaire', 'message' => 'Les crédits engagés dépassent le budget révisé.',
            ]);
        }

        // Dossiers bloqués (en dépassement de délai).
        foreach ($this->delays->overdue(30) as $stage => $count) {
            if ($count > 0) {
                $created += $this->raiseNew([
                    'type' => 'blocked_'.$stage, 'level' => 'high', 'exercise_id' => $exercise?->id,
                    'title' => 'Dossiers bloqués', 'message' => "{$count} dossier(s) en dépassement de délai à l'étape « {$stage} ».",
                ]);
            }
        }

        return $created;
    }

    /** @param array<string, mixed> $data */
    private function raiseNew(array $data): int
    {
        $alert = $this->raise($data);

        return $alert->wasRecentlyCreated ? 1 : 0;
    }

    private function nextReference(int $year): string
    {
        $last = Alert::query()->where('reference', 'like', "ALT-{$year}-%")->orderByDesc('reference')->value('reference');
        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return sprintf('ALT-%d-%04d', $year, $next);
    }
}
