<?php

namespace App\Livewire\Formation;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Formation — GESBUDEP')]
class Index extends Component
{
    public string $activeModule = '';

    public function mount(): void
    {
        $this->authorize('dashboard.view');
        $role = auth()->user()?->roles->first()?->name ?? 'initiateur';
        $this->activeModule = match ($role) {
            'comptable', 'ordonnateur' => 'paiement',
            'controleur_financier', 'gestionnaire_credits' => 'engagement',
            'decideur', 'auditeur' => 'reporting',
            default => 'besoin',
        };
    }

    /** @return array<string, array{title: string, duration: string, steps: array<int, string>}> */
    public function modules(): array
    {
        return [
            'besoin' => [
                'title' => 'Expression de besoin',
                'duration' => '15 min',
                'steps' => [
                    'Accéder à Chaîne de la dépense → Expression de besoins',
                    'Créer un besoin : objet, structure, ligne budgétaire, lignes de détail',
                    'Soumettre pour validation (statut : soumis → en revue)',
                    'Suivre la timeline workflow sur la fiche besoin',
                ],
            ],
            'engagement' => [
                'title' => 'Engagement & réservation',
                'duration' => '25 min',
                'steps' => [
                    'Créer un engagement depuis un besoin approuvé',
                    'Étape réservation : vérifier la disponibilité budgétaire',
                    'Étapes juridique et comptable : contrat et visa',
                    'Validation finale et certificat d\'engagement (PDF)',
                ],
            ],
            'paiement' => [
                'title' => 'Liquidation → Paiement',
                'duration' => '20 min',
                'steps' => [
                    'Liquidation : constater le service fait',
                    'Ordonnancement : émettre l\'ordre de paiement',
                    'Paiement : exécuter le règlement avec référence bancaire',
                    'Rapprochement bancaire (manuel, CSV ou connecteur)',
                ],
            ],
            'reporting' => [
                'title' => 'Reporting & pilotage',
                'duration' => '15 min',
                'steps' => [
                    'Tableau de bord exécutif : KPIs consolidés',
                    'Analytique BI : tendances et goulots',
                    'Catalogue reporting : export PDF/CSV',
                    'Journal d\'audit et historique statuts',
                ],
            ],
            'securite' => [
                'title' => 'Sécurité & profil',
                'duration' => '10 min',
                'steps' => [
                    'Activer la MFA depuis Mon profil',
                    'Activer les notifications push navigateur',
                    'Comprendre les rôles et le périmètre organisationnel',
                    'Utiliser les tokens API pour les intégrations',
                ],
            ],
        ];
    }

    public function render()
    {
        return view('livewire.formation.index', [
            'modules' => $this->modules(),
            'userRole' => auth()->user()?->roles->first()?->name,
        ]);
    }
}
