<?php

use App\Http\Controllers\AuditExportController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BankReconciliationExportController;
use App\Http\Controllers\BudgetExportController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\EngagementCertificateController;
use App\Http\Controllers\LiquidationSheetController;
use App\Http\Controllers\MandateBatchSheetController;
use App\Http\Controllers\MonitoringReportSheetController;
use App\Http\Controllers\NeedSheetController;
use App\Http\Controllers\NeedVersionSheetController;
use App\Http\Controllers\NomenclatureExportController;
use App\Http\Controllers\PaymentBatchSlipController;
use App\Http\Controllers\PaymentOrderMandateController;
use App\Http\Controllers\PaymentSheetController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\SupportContactController;
use App\Http\Controllers\PushSubscriptionController as WebPushSubscriptionController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\ThirdPartyExportController;
use App\Http\Controllers\UserAssignmentExportController;
use App\Livewire\Administration\AccessSimulator;
use App\Livewire\Administration\ApiTokensIndex;
use App\Livewire\Administration\AuditIndex;
use App\Livewire\Administration\BankConnectorPanel;
use App\Livewire\Administration\BankImport;
use App\Livewire\Administration\DelegationsIndex;
use App\Livewire\Administration\DocumentsIndex;
use App\Livewire\Administration\ErpConnectorPanel;
use App\Livewire\Administration\HabilitationsMatrix;
use App\Livewire\Administration\IntegrationLogsIndex;
use App\Livewire\Administration\LoginLogsIndex;
use App\Livewire\Administration\RolesIndex;
use App\Livewire\Administration\StatusHistoryIndex;
use App\Livewire\Administration\UserAssignmentsIndex;
use App\Livewire\Administration\UsersIndex;
use App\Livewire\Auth\Login;
use App\Livewire\Besoins\Compare as BesoinsCompare;
use App\Livewire\Besoins\Correction as BesoinsCorrection;
use App\Livewire\Besoins\Form as BesoinsForm;
use App\Livewire\Besoins\Impact as BesoinsImpact;
use App\Livewire\Besoins\Index as BesoinsIndex;
use App\Livewire\Besoins\Revision as BesoinsRevision;
use App\Livewire\Besoins\Wizard as BesoinsWizard;
use App\Livewire\Bi\AnalyticsDashboard;
use App\Livewire\Budget\ExercisesIndex;
use App\Livewire\Budget\LinesIndex;
use App\Livewire\Budget\MovementsIndex;
use App\Livewire\Budget\Reconciliation;
use App\Livewire\Dashboard\ExecutiveIndex;
use App\Livewire\Dashboard\Index as DashboardIndex;
use App\Livewire\Depense\Overview as DepenseOverview;
use App\Livewire\Engagements\Index as EngagementsIndex;
use App\Livewire\Engagements\Wizard as EngagementsWizard;
use App\Livewire\Formation\Index as FormationIndex;
use App\Livewire\Imports\Index as ImportsIndex;
use App\Livewire\Liquidations\Index as LiquidationsIndex;
use App\Livewire\Liquidations\Reception as LiquidationsReception;
use App\Livewire\Liquidations\Wizard as LiquidationsWizard;
use App\Livewire\Monitoring\AnomaliesIndex as MonitoringAnomalies;
use App\Livewire\Monitoring\BudgetPerformanceIndex as MonitoringBudgetPerformance;
use App\Livewire\Monitoring\DossiersIndex as MonitoringDossiersIndex;
use App\Livewire\Monitoring\DossierTimeline as MonitoringDossierTimeline;
use App\Livewire\Monitoring\ReconciliationIndex as MonitoringReconciliation;
use App\Livewire\Monitoring\RiskDashboard as MonitoringRiskDashboard;
use App\Livewire\Ordonnancements\Bordereaux as BordereauxIndex;
use App\Livewire\Ordonnancements\Index as OrdonnancementsIndex;
use App\Livewire\Ordonnancements\Wizard as OrdonnancementsWizard;
use App\Livewire\Paiements\Index as PaiementsIndex;
use App\Livewire\Paiements\Lots as PaiementsLots;
use App\Livewire\Paiements\Wizard as PaiementsWizard;
use App\Livewire\Planification\IndicatorsIndex;
use App\Livewire\Planification\LogicalFrameworksIndex;
use App\Livewire\Planification\PapIndex;
use App\Livewire\Profile\Settings as ProfileSettings;
use App\Livewire\Referentiels\FundingSourcesIndex;
use App\Livewire\Referentiels\NomenclatureIndex;
use App\Livewire\Referentiels\OrganizationIndex;
use App\Livewire\Referentiels\PartnersIndex;
use App\Livewire\Reporting\Catalog as ReportingCatalog;
use App\Livewire\Reporting\Preview as ReportingPreview;
use App\Livewire\Reporting\Schedule as ReportingSchedule;
use App\Livewire\Suivi\PerformanceIndex;
use App\Livewire\Tiers\Index as TiersIndex;
use App\Livewire\Tiers\Wizard as TiersWizard;
use Illuminate\Support\Facades\Route;

// Pages publiques (vitrine + pages annexes) — accessibles sans authentification.
Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/a-propos', [PageController::class, 'about'])->name('about');
Route::get('/aide', [PageController::class, 'help'])->name('help');
Route::post('/aide/contact', [SupportContactController::class, 'store'])->name('help.contact');
Route::get('/mentions-legales', [PageController::class, 'legal'])->name('legal');
Route::get('/confidentialite', [PageController::class, 'privacy'])->name('privacy');

// Galerie du design system — environnement local uniquement (Phase 1).
if (app()->environment('local')) {
    Route::view('/design/showcase', 'pages.showcase')->name('design.showcase');
}

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');

    // Réinitialisation du mot de passe (broker Laravel standard).
    Route::get('/mot-de-passe-oublie', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/mot-de-passe-oublie', [PasswordResetController::class, 'sendLink'])->name('password.email');
    Route::get('/reinitialiser-mot-de-passe/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reinitialiser-mot-de-passe', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::middleware(['auth', 'set.exercise'])->group(function () {
    Route::post('/logout', LogoutController::class)->name('logout');
    Route::get('/profil', ProfileSettings::class)->name('profile');

    // Téléchargement contrôlé des pièces GED (permission + périmètre + intégrité + audit).
    Route::get('/documents/{document}/telecharger/{version?}', DocumentDownloadController::class)
        ->name('documents.download');
    Route::get('/push/vapid-public-key', [WebPushSubscriptionController::class, 'publicKey'])->name('push.public-key');
    Route::post('/push/subscribe', [WebPushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('/push/subscribe', [WebPushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
    Route::get('/dashboard', DashboardIndex::class)->name('dashboard');
    Route::get('/dashboard/executif', ExecutiveIndex::class)->name('dashboard.executive');

    Route::get('/formation', FormationIndex::class)->name('formation');
    Route::get('/suivi/performance', PerformanceIndex::class)->name('suivi.performance');
    Route::get('/suivi/dossiers', MonitoringDossiersIndex::class)->name('suivi.dossiers');
    Route::get('/suivi/dossiers/{need}', MonitoringDossierTimeline::class)->name('suivi.dossiers.show');
    Route::get('/suivi/budgetaire', MonitoringBudgetPerformance::class)->name('suivi.budget');
    Route::get('/suivi/rapprochements', MonitoringReconciliation::class)->name('suivi.rapprochements');
    Route::get('/suivi/anomalies', MonitoringAnomalies::class)->name('suivi.anomalies');
    Route::get('/suivi/risques', MonitoringRiskDashboard::class)->name('suivi.risques');
    Route::get('/bi/analytique', AnalyticsDashboard::class)->name('bi.analytics');

    Route::prefix('referentiels')->name('referentiels.')->group(function () {
        Route::get('/nomenclature', NomenclatureIndex::class)->name('nomenclature');
        Route::get('/nomenclature/export/csv', [NomenclatureExportController::class, 'csv'])->name('nomenclature.export.csv');
        Route::get('/nomenclature/export/pdf', [NomenclatureExportController::class, 'pdf'])->name('nomenclature.export.pdf');
        Route::get('/sources-financement', FundingSourcesIndex::class)->name('funding-sources');
        Route::get('/partenaires', PartnersIndex::class)->name('partners');
        Route::get('/tiers', TiersIndex::class)->name('tiers');
        Route::get('/tiers/export/csv', ThirdPartyExportController::class)->name('tiers.export.csv');
        Route::get('/tiers/{tp}', TiersWizard::class)->name('tiers.show');
        Route::get('/organisation', OrganizationIndex::class)->name('organization');
    });

    Route::prefix('planification')->name('planification.')->group(function () {
        Route::get('/pap', PapIndex::class)->name('pap');
        Route::get('/cadres-logiques', LogicalFrameworksIndex::class)->name('cadres-logiques');
        Route::get('/indicateurs', IndicatorsIndex::class)->name('indicateurs');
    });

    Route::prefix('budget')->name('budget.')->group(function () {
        Route::get('/exercices', ExercisesIndex::class)->name('exercises');
        Route::get('/lignes', LinesIndex::class)->name('lines');
        Route::get('/reconciliation', Reconciliation::class)->name('reconciliation');
        Route::get('/export/csv', [BudgetExportController::class, 'csv'])->name('export.csv');
        Route::get('/export/excel', [BudgetExportController::class, 'excel'])->name('export.excel');
        Route::get('/export/pdf', [BudgetExportController::class, 'pdf'])->name('export.pdf');
        Route::get('/mouvements', MovementsIndex::class)->name('movements');
    });

    Route::prefix('depense')->name('depense.')->group(function () {
        Route::get('/', DepenseOverview::class)->name('overview');
        Route::get('/besoins', BesoinsIndex::class)->name('besoins');
        Route::get('/besoins/nouveau', BesoinsForm::class)->name('besoins.create');
        Route::get('/besoins/{need}/modifier', BesoinsForm::class)->name('besoins.edit');
        Route::get('/besoins/{need}/corriger', BesoinsCorrection::class)->name('besoins.correct');
        Route::get('/besoins/{need}/impact', BesoinsImpact::class)->name('besoins.impact');
        Route::get('/besoins/{need}/reviser', BesoinsRevision::class)->name('besoins.revise');
        Route::get('/besoins/{need}/comparer', BesoinsCompare::class)->name('besoins.compare');
        Route::get('/besoins/{need}/versions/{version}/pdf', NeedVersionSheetController::class)->name('besoins.version-pdf');
        Route::get('/besoins/{need}/fiche-pdf', NeedSheetController::class)->name('besoins.pdf');
        Route::get('/besoins/{need}', BesoinsWizard::class)->name('besoins.show');
        Route::get('/engagements', EngagementsIndex::class)->name('engagements');
        Route::get('/engagements/{commitment}', EngagementsWizard::class)->name('engagements.show');
        Route::get('/engagements/{commitment}/certificat', EngagementCertificateController::class)->name('engagements.certificat');
        Route::get('/liquidations', LiquidationsIndex::class)->name('liquidations');
        Route::get('/liquidations/{liquidation}', LiquidationsWizard::class)->name('liquidations.show');
        Route::get('/liquidations/{liquidation}/reception', LiquidationsReception::class)->name('liquidations.reception');
        Route::get('/liquidations/{liquidation}/fiche', LiquidationSheetController::class)->name('liquidations.fiche');
        Route::get('/ordonnancements', OrdonnancementsIndex::class)->name('ordonnancements');
        Route::get('/ordonnancements/{order}', OrdonnancementsWizard::class)->name('ordonnancements.show');
        Route::get('/ordonnancements/{order}/mandat', PaymentOrderMandateController::class)->name('ordonnancements.mandat');
        Route::get('/bordereaux', BordereauxIndex::class)->name('bordereaux');
        Route::get('/bordereaux/{batch}/pdf', MandateBatchSheetController::class)->name('bordereaux.pdf');
        Route::get('/paiements', PaiementsIndex::class)->name('paiements');
        Route::get('/paiements/lots', PaiementsLots::class)->name('paiements.lots');
        Route::get('/paiements/lots/{batch}/pdf', PaymentBatchSlipController::class)->name('paiements.lots.pdf');
        Route::get('/paiements/export/rapprochement', BankReconciliationExportController::class)->name('paiements.export.reconciliation');
        Route::get('/paiements/{payment}', PaiementsWizard::class)->name('paiements.show');
        Route::get('/paiements/{payment}/fiche', PaymentSheetController::class)->name('paiements.fiche');
    });

    Route::prefix('reporting')->name('reporting.')->group(function () {
        Route::get('/', ReportingCatalog::class)->name('index');
        Route::get('/{code}/preview', ReportingPreview::class)->name('preview');
        Route::get('/{code}/schedule', ReportingSchedule::class)->name('schedule');
        Route::get('/{code}/export/pdf', [ReportExportController::class, 'pdf'])->name('export.pdf');
        Route::get('/{code}/export/csv', [ReportExportController::class, 'csv'])->name('export.csv');
        Route::get('/{code}/archive-pdf', MonitoringReportSheetController::class)->name('archive.pdf');
    });

    Route::prefix('administration')->name('administration.')->group(function () {
        Route::redirect('/', '/administration/utilisateurs');
        Route::get('/utilisateurs', UsersIndex::class)->name('users');
        Route::get('/audit', AuditIndex::class)->name('audit');
        Route::get('/audit/export', AuditExportController::class)->name('audit.export');
        Route::get('/historique-statuts', StatusHistoryIndex::class)->name('status-history');
        Route::get('/affectations', UserAssignmentsIndex::class)->name('assignments');
        Route::get('/affectations/export', UserAssignmentExportController::class)->name('assignments.export');
        Route::get('/documents', DocumentsIndex::class)->name('documents');
        Route::get('/roles', RolesIndex::class)->name('roles');
        Route::get('/habilitations', HabilitationsMatrix::class)->name('habilitations');
        Route::get('/simulateur-acces', AccessSimulator::class)->name('access-simulator');
        Route::get('/delegations', DelegationsIndex::class)->name('delegations');
        Route::get('/connexions', LoginLogsIndex::class)->name('login-logs');
        Route::get('/tokens-api', ApiTokensIndex::class)->name('api-tokens');
        Route::get('/importation', ImportsIndex::class)->name('imports');
        Route::get('/integrations', IntegrationLogsIndex::class)->name('integrations');
        Route::get('/integrations/connecteur-banque', BankConnectorPanel::class)->name('integrations.bank');
        Route::get('/integrations/connecteur-erp', ErpConnectorPanel::class)->name('integrations.erp');
        Route::get('/integrations/import-releve', BankImport::class)->name('integrations.import');
    });
});
