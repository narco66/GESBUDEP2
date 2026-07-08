<?php

namespace App\Services\Import;

use App\Models\Exercise;
use App\Models\ImportJob;
use App\Services\Budget\BudgetImportService;
use App\Services\Planification\PapImportService;
use App\Services\Referentiel\NomenclatureImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * Point d'entrée UNIQUE de tous les imports GESBUDEP.
 *
 * Fédère, derrière un seul catalogue de types, l'import du référentiel institutionnel
 * (structure, sources de financement, partenaires — traçage ligne à ligne), de la
 * nomenclature budgétaire, du Plan Annuel de Performance et du Budget par nature
 * (imports versionnés retournant un récapitulatif). Chaque exécution est journalisée
 * dans un ImportJob (traçabilité), quel que soit le type.
 */
class ImportManager
{
    /**
     * Catalogue unique des types d'import — source de vérité partagée avec l'UI.
     *
     * kind : 'referential' → délégué à ReferentialImportService (rapport ligne à ligne) ;
     *        'nomenclature' | 'pap' | 'budget' → import versionné (récapitulatif).
     *
     * @var array<string, array{label:string, group:string, kind:string, hint:string, template:array<int,string>}>
     */
    public const TYPES = [
        'organization' => [
            'label' => 'Structure organisationnelle',
            'group' => 'Référentiel institutionnel',
            'kind' => 'referential',
            'hint' => 'Départements, directions et services (hiérarchie via parent_code).',
            'template' => ['code', 'label', 'type_code', 'parent_code', 'short_label'],
        ],
        'funding_sources' => [
            'label' => 'Sources de financement',
            'group' => 'Référentiel institutionnel',
            'kind' => 'referential',
            'hint' => 'Ressources internes et externes (contributions, dons, PTF).',
            'template' => ['code', 'label', 'type', 'planned_amount', 'status'],
        ],
        'partners' => [
            'label' => 'Partenaires techniques et financiers',
            'group' => 'Référentiel institutionnel',
            'kind' => 'referential',
            'hint' => 'Bailleurs et institutions partenaires.',
            'template' => ['code', 'legal_name', 'type', 'country_code', 'country_label', 'status'],
        ],
        'nomenclature_budgetaire' => [
            'label' => 'Nomenclature budgétaire',
            'group' => 'Budget & planification',
            'kind' => 'nomenclature',
            'hint' => 'Nomenclature par nature économique (Titre → Article → Paragraphe → Rubrique).',
            'template' => ['Titre', 'Article', 'Paragraphe', 'Rubrique', 'Intitulé'],
        ],
        'pap' => [
            'label' => 'Plan Annuel de Performance (PAP)',
            'group' => 'Budget & planification',
            'kind' => 'pap',
            'hint' => 'Piliers → axes → produits → activités et coûts planifiés.',
            'template' => ['Pilier', 'Axe', 'Produit', 'Activité', 'Intitulé', 'Budget'],
        ],
        'budget' => [
            'label' => 'Budget par nature',
            'group' => 'Budget & planification',
            'kind' => 'budget',
            'hint' => 'Annexe des dépenses (Chapitre → Article → Paragraphe → Code, Budget TOTAL).',
            'template' => ['Chapitre', 'Article', 'Paragraphe', 'Code', 'Libellé', 'Budget'],
        ],
    ];

    public function __construct(
        private ReferentialImportService $referential,
        private NomenclatureImportService $nomenclature,
        private PapImportService $pap,
        private BudgetImportService $budget,
    ) {}

    /**
     * Exécute un import et journalise le résultat dans un ImportJob.
     */
    public function run(string $type, UploadedFile $file, ?Exercise $exercise = null): ImportJob
    {
        abort_unless(isset(self::TYPES[$type]), 422, "Type d'import inconnu : {$type}");
        $exercise ??= Exercise::current();

        $job = ImportJob::query()->create([
            'exercise_id' => $exercise?->id,
            'import_type' => $type,
            'original_filename' => $file->getClientOriginalName(),
            'file_hash' => @hash_file('sha256', $file->getRealPath()) ?: null,
            'status' => 'processing',
            'started_by' => Auth::id(),
            'started_at' => now(),
        ]);

        $kind = self::TYPES[$type]['kind'];

        // Le référentiel gère lui-même le job (statut, lignes acceptées/rejetées).
        if ($kind === 'referential') {
            return $this->referential->process($job, $file);
        }

        try {
            $path = $file->getRealPath();

            [$count, $version, $report] = match ($kind) {
                'nomenclature' => $this->summariseNomenclature($this->nomenclature->importFromFile($path, $exercise)),
                'pap' => $this->summarisePap($this->pap->importFromCsv($path, $exercise)),
                'budget' => $this->summariseBudget($this->budget->importFromCsv($path, $exercise)),
            };

            $job->update([
                'status' => 'completed',
                'model_version' => (string) $version,
                'total_rows' => $count,
                'accepted_rows' => $count,
                'rejected_rows' => 0,
                'completed_at' => now(),
                'report_summary' => $report,
            ]);
        } catch (\Throwable $e) {
            $job->update([
                'status' => 'failed',
                'completed_at' => now(),
                'report_summary' => 'Échec de l\'import : '.$e->getMessage(),
            ]);
        }

        return $job->fresh();
    }

    /**
     * @param  array{titres:int, articles:int, paragraphes:int, rubriques:int, total:int, version_no:int}  $s
     * @return array{0:int, 1:int, 2:string}
     */
    private function summariseNomenclature(array $s): array
    {
        return [
            (int) $s['total'],
            (int) $s['version_no'],
            "Nomenclature importée (version {$s['version_no']}) : {$s['titres']} titres, {$s['articles']} articles, {$s['paragraphes']} paragraphes, {$s['rubriques']} rubriques.",
        ];
    }

    /**
     * @param  array{piliers:int, axes:int, produits:int, activites:int, total:int, planned:float, version_no:int}  $s
     * @return array{0:int, 1:int, 2:string}
     */
    private function summarisePap(array $s): array
    {
        return [
            (int) $s['total'],
            (int) $s['version_no'],
            "PAP importé (version {$s['version_no']}) : {$s['piliers']} piliers, {$s['axes']} axes, {$s['produits']} produits, {$s['activites']} activités — planifié ".number_format($s['planned'], 0, ',', ' ').' FCFA.',
        ];
    }

    /**
     * @param  array{lines:int, total:float, version_no:int}  $s
     * @return array{0:int, 1:int, 2:string}
     */
    private function summariseBudget(array $s): array
    {
        return [
            (int) $s['lines'],
            (int) $s['version_no'],
            "Budget importé (version {$s['version_no']}) : {$s['lines']} lignes — total ".number_format($s['total'], 0, ',', ' ').' FCFA.',
        ];
    }
}
