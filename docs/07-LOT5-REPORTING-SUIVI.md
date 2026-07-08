# Lot 5 — Reporting, Tableaux de bord & Suivi performance

## Périmètre livré

| Module | Route | Composant |
|--------|-------|-----------|
| Catalogue reporting | `/reporting` | `App\Livewire\Reporting\Catalog` |
| Aperçu rapport | `/reporting/{code}/preview` | `App\Livewire\Reporting\Preview` |
| Programmation | `/reporting/{code}/schedule` | `App\Livewire\Reporting\Schedule` |
| Export PDF | `/reporting/{code}/export/pdf` | `ReportExportController@pdf` |
| Export CSV | `/reporting/{code}/export/csv` | `ReportExportController@csv` |
| TB exécutif | `/dashboard/executif` | `App\Livewire\Dashboard\ExecutiveIndex` |
| Suivi performance | `/suivi/performance` | `App\Livewire\Suivi\PerformanceIndex` |

## Rapports disponibles

| Code | Titre | Catégorie |
|------|-------|-----------|
| RPT-BUD-01 | Situation budgétaire | budget |
| RPT-BUD-02 | Grand livre budgétaire | budget |
| RPT-BUD-03 | Crédits par structure | budget |
| RPT-DEP-01 | Pipeline chaîne de la dépense | depense |
| RPT-EXE-01 | Tableau de bord exécutif | executive |

## Architecture

- `App\Reports\ReportRegistry` — registre central des rapports
- Chaque rapport implémente `ReportInterface` (code, titre, `generate()`)
- `ReportRun` / `ReportSchedule` — historique et planifications
- Export PDF via DomPDF, CSV en streaming UTF-8

## Permissions

- `reports.view` — catalogue et aperçu
- `reports.export` — PDF / CSV
- `reports.schedule` — planification
- `dashboard.executive.view` — TB exécutif et RPT-EXE-01

## Prochaine étape — Lot 6

API REST, audit avancé, déploiement production.
