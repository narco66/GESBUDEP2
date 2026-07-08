<?php

namespace Database\Seeders;

use App\Models\Budget;
use App\Models\BudgetLine;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\OrganizationUnit;
use App\Models\OrganizationVersion;
use App\Models\User;
use App\Services\Expenditure\NeedService;
use App\Services\Expenditure\NeedValidationResolverService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

/**
 * Jeu de besoins de démonstration répartis sur DEUX périmètres (DSG-DSI et DAPPS) et couvrant
 * tous les statuts du circuit : brouillon, soumis, en revue (N1), approuvé, retourné, rejeté.
 *
 * Les besoins sont produits VIA NeedService : calculs serveur, classification PAP/hors-PAP,
 * transitions workflow et historique des statuts sont donc réels et illustrables (assistant,
 * fiche PDF, circuit de validation). La séparation des fonctions est respectée : chaque
 * validation/retour/rejet est effectué par un acteur DISTINCT du demandeur.
 *
 * Ignoré pendant les tests (garde runningUnitTests) et idempotent (marqueur « [DÉMO] »).
 */
class DemoNeedsSeeder extends Seeder
{
    private Exercise $exercise;

    private Currency $xaf;

    public function run(): void
    {
        if (app()->runningUnitTests()) {
            return; // ne pas alourdir/parasiter la suite de tests
        }
        if (Need::query()->where('subject', 'like', '[DÉMO]%')->exists()) {
            return; // déjà généré
        }

        $exercise = Exercise::query()->where('status', 'open')->first();
        $xaf = Currency::query()->where('code', 'XAF')->first();
        if (! $exercise || ! $xaf) {
            return;
        }
        $this->exercise = $exercise;
        $this->xaf = $xaf;

        $version = OrganizationVersion::query()->where('exercise_id', $exercise->id)->where('status', 'active')->first();
        $budgetVersionId = Budget::query()->where('exercise_id', $exercise->id)->first()?->currentVersion?->id;
        if (! $version || ! $budgetVersionId) {
            return;
        }

        $dsi = OrganizationUnit::query()->where('version_id', $version->id)->where('code', 'DSG-DSI')->first();
        $apps = OrganizationUnit::query()->where('version_id', $version->id)->where('code', 'DAPPS')->first();

        $papLine = BudgetLine::query()->where('budget_version_id', $budgetVersionId)->where('currency_id', $xaf->id)->whereNotNull('pap_item_id')->first();
        $horsPapLine = BudgetLine::query()->where('budget_version_id', $budgetVersionId)->where('currency_id', $xaf->id)->whereNull('pap_item_id')->first();
        $papLine = $papLine ?? $horsPapLine;
        $horsPapLine = $horsPapLine ?? $papLine;

        $initDsi = User::query()->where('username', 'initiateur')->first();
        $initApps = User::query()->where('username', 'initiateur.apps')->first();

        if (! $dsi || ! $apps || ! $initDsi || ! $initApps || ! $papLine) {
            return;
        }

        $service = app(NeedService::class);

        // Évite l'envoi réel de notifications/e-mails pendant l'amorçage (les transitions et
        // l'historique des statuts restent enregistrés — seul le dispatch est neutralisé).
        Notification::fake();

        // --- Périmètre DSG-DSI (demandeur : initiateur) ---
        $this->make($service, $initDsi, $dsi, $papLine, 'draft', 'goods', 'high',
            'Acquisition de serveurs pour le datacenter', [['Serveur lame 2U', 'unité', 4, 3_500_000]]);
        $this->make($service, $initDsi, $dsi, $horsPapLine, 'submitted', 'goods', 'medium',
            'Fournitures de bureau — 3e trimestre', [['Ramettes papier A4 (carton)', 'carton', 50, 22_000], ['Cartouches d\'encre', 'unité', 30, 45_000]]);
        $this->make($service, $initDsi, $dsi, $papLine, 'in_review', 'services', 'high',
            'Licences logicielles de sécurité (antivirus)', [['Licence EDR annuelle', 'licence', 200, 38_000]]);
        $this->make($service, $initDsi, $dsi, $papLine, 'approved', 'goods', 'critical',
            'Renouvellement du parc informatique', [['Ordinateur portable', 'unité', 25, 850_000], ['Station d\'accueil', 'unité', 25, 120_000]]);
        $this->make($service, $initDsi, $dsi, $horsPapLine, 'returned', 'services', 'medium',
            'Mission d\'audit interne des procédures', [['Honoraires prestataire', 'forfait', 1, 6_500_000]],
            'Devis manquant : préciser le prestataire retenu et le détail des honoraires.');
        $this->make($service, $initDsi, $dsi, $horsPapLine, 'rejected', 'goods', 'low',
            'Achat de mobilier d\'appoint', [['Fauteuils de bureau', 'unité', 12, 95_000]],
            'Dépense non prioritaire au regard des arbitrages de l\'exercice.');

        // --- Périmètre DAPPS (demandeur : initiateur.apps) ---
        $this->make($service, $initApps, $apps, $horsPapLine, 'draft', 'services', 'medium',
            'Location de véhicules 4x4 (mission zone Est)', [['Location 4x4 avec chauffeur (mois)', 'mois', 6, 2_500_000]]);
        $this->make($service, $initApps, $apps, $papLine, 'submitted', 'services', 'high',
            'Ateliers de médiation communautaire', [['Organisation d\'atelier (session)', 'session', 8, 1_800_000]]);
        $this->make($service, $initApps, $apps, $papLine, 'in_review', 'services', 'high',
            'Déploiement d\'observateurs de terrain', [['Indemnité d\'observateur (mois)', 'mois', 40, 350_000]]);
        $this->make($service, $initApps, $apps, $papLine, 'approved', 'services', 'critical',
            'Logistique de la mission humanitaire (Ituri)', [['Hébergement et restauration', 'forfait', 1, 8_500_000], ['Transport aérien et terrestre', 'forfait', 1, 4_200_000]]);
        $this->make($service, $initApps, $apps, $papLine, 'returned', 'training', 'medium',
            'Formation des points focaux APPS', [['Session de formation (jour)', 'jour', 5, 1_200_000]],
            'Préciser le nombre de bénéficiaires et le lieu de la formation.');
        $this->make($service, $initApps, $apps, $horsPapLine, 'rejected', 'services', 'low',
            'Frais de représentation', [['Prestation traiteur', 'forfait', 1, 3_000_000]],
            'Dépense non éligible sur cette ligne budgétaire.');

        Auth::logout();
    }

    /**
     * Construit un besoin et le porte jusqu'au statut cible, chaque action étant authentifiée
     * par son acteur (l'historique des statuts en conserve l'auteur).
     *
     * @param  array<int, array{0:string,1:string,2:float|int,3:float|int}>  $lines  [désignation, unité, quantité, coût unitaire]
     */
    private function make(
        NeedService $service,
        User $requester,
        OrganizationUnit $org,
        BudgetLine $budgetLine,
        string $status,
        string $type,
        string $priority,
        string $subject,
        array $lines,
        ?string $reason = null,
    ): void {
        $payloadLines = collect($lines)->map(fn ($l) => [
            'item_type' => $type,
            'description' => $l[0],
            'unit_of_measure' => $l[1],
            'quantity' => $l[2],
            'unit_price' => $l[3],
            'estimated_amount' => 0,
        ])->all();

        $need = $this->act($requester, fn () => $service->create([
            'exercise_id' => $this->exercise->id,
            'reference' => $service->generateReference($this->exercise->fiscal_year),
            'organization_unit_id' => $org->id,
            'budget_line_id' => $budgetLine->id,
            'subject' => '[DÉMO] '.$subject,
            'need_type' => $type,
            'priority' => $priority,
            'currency_id' => $this->xaf->id,
            'justification' => 'Besoin de démonstration illustrant le statut « '.$status.' ».',
            'lines' => $payloadLines,
        ], $requester->id));

        if ($status === 'draft') {
            return;
        }

        $this->act($requester, fn () => $service->submit($need->fresh()));
        if ($status === 'submitted') {
            return;
        }

        $need = $need->fresh(['organizationUnit.type']);
        $level = $status === 'approved' ? 'n2' : 'n1';
        $validator = $this->resolveValidator($need, $level);
        if (! $validator || $validator->id === $requester->id) {
            return;
        }

        $this->act($validator, function () use ($service, $need, $status, $validator, $reason) {
            match ($status) {
                'in_review' => $service->review($need->fresh(), $validator->id),
                'approved' => $service->approve($need->fresh(), $validator->id),
                'returned' => $service->returnForCorrection($need->fresh(), $validator->id, $reason ?? 'À compléter.'),
                'rejected' => $service->reject($need->fresh(), $validator->id, $reason ?? 'Rejeté.'),
                default => null,
            };
        });
    }

    private function resolveValidator(Need $need, string $level): ?User
    {
        $resolver = app(NeedValidationResolverService::class);
        $candidate = $level === 'n2'
            ? $resolver->resolvePrimaryN2($need)
            : $resolver->resolvePrimaryN1($need);

        return $candidate?->user;
    }

    /** Exécute une action authentifiée comme l'acteur donné (pour tracer l'auteur des transitions). */
    private function act(User $user, callable $fn): mixed
    {
        Auth::login($user);
        try {
            return $fn();
        } finally {
            Auth::logout();
        }
    }
}
