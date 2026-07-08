<?php

namespace App\Support\Traits;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Feedback uniforme en tête des modales Livewire (succès, erreur, validation, avertissement, info).
 */
trait InteractsWithModalFeedback
{
    /** @var array{type: string, message: string, title?: string}|null */
    public ?array $modalFeedback = null;

    public function clearModalFeedback(): void
    {
        $this->modalFeedback = null;
    }

    protected function modalSuccess(
        string $message,
        ?string $title = null,
        bool $closeModal = true,
        string $modalProperty = 'showModal',
        bool $notifyPage = true,
    ): void {
        $this->setModalFeedback('success', $message, $title);

        if ($notifyPage) {
            $this->notifyPage('success', $message);
        }

        if ($closeModal) {
            $this->scheduleModalClose($modalProperty);
        }
    }

    protected function modalError(string $message, ?string $title = null): void
    {
        $this->setModalFeedback('danger', $message, $title ?? 'Erreur');
    }

    protected function modalWarning(string $message, ?string $title = null): void
    {
        $this->setModalFeedback('warning', $message, $title ?? 'Attention');
    }

    protected function modalInfo(string $message, ?string $title = null): void
    {
        $this->setModalFeedback('info', $message, $title);
    }

    protected function modalValidation(string $message = 'Impossible d\'enregistrer : veuillez corriger les champs obligatoires.', ?string $title = null): void
    {
        $this->setModalFeedback('danger', $message, $title ?? 'Validation');
    }

    protected function modalUnauthorized(string $message = 'Vous n\'êtes pas autorisé à effectuer cette action.'): void
    {
        $this->modalError($message, 'Accès refusé');
    }

    protected function modalCancelled(string $message = 'L\'action a été annulée.'): void
    {
        $this->modalInfo($message);
    }

    /**
     * @param  callable(): mixed  $callback
     */
    protected function handleModalAction(
        callable $callback,
        string $successMessage,
        string $modalProperty = 'showModal',
        ?callable $afterSuccess = null,
    ): mixed {
        try {
            $result = $callback();

            if ($afterSuccess) {
                $afterSuccess($result);
            }

            $this->modalSuccess($successMessage, null, true, $modalProperty);

            return $result;
        } catch (ValidationException $e) {
            $this->applyServiceValidationErrors($e);
            if (! $this->modalFeedback) {
                $this->modalValidation();
            }

            return null;
        } catch (AuthorizationException) {
            $this->modalUnauthorized();

            return null;
        } catch (AuthenticationException) {
            $this->modalError('Votre session a expiré. Veuillez vous reconnecter.', 'Session expirée');

            return null;
        } catch (ModelNotFoundException) {
            $this->modalError('Élément introuvable ou déjà supprimé.', 'Introuvable');

            return null;
        } catch (HttpException $e) {
            $this->modalHttpError($e);

            return null;
        } catch (Throwable $e) {
            report($e);
            $this->modalError('Une erreur technique est survenue. Veuillez réessayer.');

            return null;
        }
    }

    protected function applyServiceValidationErrors(ValidationException $e): void
    {
        $hasFormError = false;

        foreach ($e->errors() as $field => $messages) {
            $target = $this->mapValidationField($field);

            foreach ($messages as $message) {
                $this->addError($target, $message);
                if ($target === 'form') {
                    $hasFormError = true;
                }
            }
        }

        if ($hasFormError && ! $this->modalFeedback) {
            $firstFormMessage = $e->errors()['form'][0] ?? null;
            if ($firstFormMessage) {
                $this->modalError($firstFormMessage, 'Validation');
            }
        }
    }

    protected function mapValidationField(string $field): string
    {
        return match ($field) {
            'organization_unit_id' => property_exists($this, 'service_id') && $this->service_id
                ? 'service_id'
                : (property_exists($this, 'direction_id') && $this->direction_id ? 'direction_id' : 'department_id'),
            'role_conflict' => 'form',
            default => $field,
        };
    }

    protected function notifyPage(string $type, string $message): void
    {
        $sessionKey = match ($type) {
            'success' => 'success',
            'danger', 'error' => 'error',
            'warning' => 'warning',
            default => 'info',
        };

        session()->flash($sessionKey, $message);
        $this->dispatch('toast', type: $type === 'danger' ? 'danger' : $type, message: $message);
    }

    protected function scheduleModalClose(string $modalProperty = 'showModal', int $delayMs = 1400): void
    {
        if (! property_exists($this, $modalProperty)) {
            $this->{$modalProperty} = false;

            return;
        }

        $this->js(sprintf(
            'setTimeout(() => { $wire.set("%s", false); $wire.set("modalFeedback", null); }, %d)',
            $modalProperty,
            $delayMs,
        ));
    }

    protected function setModalFeedback(string $type, string $message, ?string $title = null): void
    {
        $this->modalFeedback = array_filter([
            'type' => $type,
            'message' => $message,
            'title' => $title,
        ]);
    }

    protected function modalHttpError(HttpException $e): void
    {
        $message = match ($e->getStatusCode()) {
            403 => 'Vous n\'êtes pas autorisé à effectuer cette action.',
            404 => 'Élément introuvable.',
            419 => 'Votre session a expiré. Veuillez rafraîchir la page et réessayer.',
            422 => 'Impossible d\'enregistrer : veuillez corriger les champs obligatoires.',
            default => 'Une erreur technique est survenue. Veuillez réessayer.',
        };

        $title = match ($e->getStatusCode()) {
            403 => 'Accès refusé',
            404 => 'Introuvable',
            419 => 'Session expirée',
            422 => 'Validation',
            default => 'Erreur',
        };

        $this->setModalFeedback($e->getStatusCode() === 422 ? 'danger' : 'danger', $message, $title);
    }
}
