<?php

namespace App\Services\Monitoring;

use App\Enums\AnomalyStatus;
use App\Models\Anomaly;
use App\Models\User;
use App\Notifications\AnomalyDecisionNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Module « Anomalies » — Lot 6 (§24). Gère le CYCLE DE VIE d'une anomalie : détection → qualification →
 * affectation → analyse → correction → validation → clôture, avec réouverture. Chaque transition est
 * journalisée dans `anomaly_actions` et, le cas échéant, notifiée (affectation, clôture). La détection
 * (`open`) est idempotente sur une clé d'entité pour éviter les doublons d'anomalie ouverte.
 */
class AnomalyService
{
    /**
     * Ouvre (ou récupère) une anomalie. Idempotent : si une anomalie OUVERTE existe déjà pour la même
     * catégorie + entité + source, elle est renvoyée sans doublon.
     *
     * @param  array<string, mixed>  $data
     */
    public function open(array $data, ?string $userId = null): Anomaly
    {
        $existing = Anomaly::query()
            ->where('category', $data['category'])
            ->where('source', $data['source'] ?? 'manual')
            ->when($data['entity_type'] ?? null, fn ($q) => $q->where('entity_type', $data['entity_type']))
            ->when($data['entity_id'] ?? null, fn ($q) => $q->where('entity_id', $data['entity_id']))
            ->whereIn('status', AnomalyStatus::OPEN)
            ->first();

        if ($existing) {
            return $existing;
        }

        $anomaly = Anomaly::query()->create(array_merge([
            'reference' => $this->nextReference((int) now()->format('Y')),
            'severity' => 'medium',
            'status' => 'detected',
            'source' => 'manual',
            'detected_by' => $userId ?? auth()->id(),
            'detected_at' => now(),
        ], $data));

        $this->logAction($anomaly, 'open', null, $anomaly->status, $userId, $data['description'] ?? null);

        return $anomaly;
    }

    public function qualify(Anomaly $anomaly, ?string $userId = null, ?string $comment = null): Anomaly
    {
        return $this->transition($anomaly, AnomalyStatus::Qualified, 'qualify', $userId, $comment);
    }

    public function assign(Anomaly $anomaly, string $assigneeId, ?string $userId = null, ?string $comment = null): Anomaly
    {
        $from = $anomaly->status;
        $anomaly->update(['assigned_to' => $assigneeId, 'assigned_at' => now(), 'status' => AnomalyStatus::Assigned->value]);
        $this->logAction($anomaly, 'assign', $from, AnomalyStatus::Assigned->value, $userId, $comment);

        if ($assignee = User::query()->find($assigneeId)) {
            Notification::send($assignee, new AnomalyDecisionNotification($anomaly->reference, 'assigned', $anomaly->title));
        }

        return $anomaly->refresh();
    }

    public function analyze(Anomaly $anomaly, ?string $userId = null, ?string $comment = null): Anomaly
    {
        return $this->transition($anomaly, AnomalyStatus::Analyzing, 'analyze', $userId, $comment);
    }

    public function correct(Anomaly $anomaly, ?string $userId = null, ?string $comment = null): Anomaly
    {
        return $this->transition($anomaly, AnomalyStatus::Corrected, 'correct', $userId, $comment);
    }

    public function validate(Anomaly $anomaly, ?string $userId = null, ?string $comment = null): Anomaly
    {
        return $this->transition($anomaly, AnomalyStatus::Validated, 'validate', $userId, $comment);
    }

    public function close(Anomaly $anomaly, ?string $userId = null, ?string $comment = null): Anomaly
    {
        $from = $anomaly->status;
        $anomaly->update(['status' => AnomalyStatus::Closed->value, 'closed_by' => $userId ?? auth()->id(), 'closed_at' => now()]);
        $this->logAction($anomaly, 'close', $from, AnomalyStatus::Closed->value, $userId, $comment);

        return $anomaly->refresh();
    }

    public function reopen(Anomaly $anomaly, ?string $userId = null, ?string $comment = null): Anomaly
    {
        $from = $anomaly->status;
        $anomaly->update(['status' => AnomalyStatus::Reopened->value, 'closed_by' => null, 'closed_at' => null]);
        $this->logAction($anomaly, 'reopen', $from, AnomalyStatus::Reopened->value, $userId, $comment);

        return $anomaly->refresh();
    }

    private function transition(Anomaly $anomaly, AnomalyStatus $to, string $action, ?string $userId, ?string $comment): Anomaly
    {
        $from = $anomaly->status;
        $anomaly->update(['status' => $to->value]);
        $this->logAction($anomaly, $action, $from, $to->value, $userId, $comment);

        return $anomaly->refresh();
    }

    private function logAction(Anomaly $anomaly, string $action, ?string $from, ?string $to, ?string $userId, ?string $comment): void
    {
        $anomaly->actions()->create([
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'comment' => $comment,
            'performed_by' => $userId ?? auth()->id(),
            'performed_at' => now(),
        ]);
    }

    private function nextReference(int $year): string
    {
        $last = Anomaly::query()->where('reference', 'like', "ANO-{$year}-%")->orderByDesc('reference')->value('reference');
        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return sprintf('ANO-%d-%04d', $year, $next);
    }
}
