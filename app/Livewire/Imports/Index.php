<?php

namespace App\Livewire\Imports;

use App\Models\Exercise;
use App\Models\ImportJob;
use App\Services\Import\ImportManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
#[Title('Importation des données — GESBUDEP')]
class Index extends Component
{
    use WithFileUploads, WithPagination;

    #[Url]
    public string $importType = 'organization';

    public $uploadFile;

    public ?string $selectedJobId = null;

    public function mount(): void
    {
        $this->authorize('imports.manage');

        // Pré-sélection éventuelle via ?type= (deep-link depuis les pages métier).
        if (! isset(ImportManager::TYPES[$this->importType])) {
            $this->importType = 'organization';
        }
    }

    public function import(ImportManager $manager): void
    {
        $this->authorize('imports.manage');

        $this->validate([
            'importType' => 'required|in:'.implode(',', array_keys(ImportManager::TYPES)),
            'uploadFile' => 'required|file|mimes:csv,txt,json|max:10240',
        ], [], ['uploadFile' => 'fichier', 'importType' => 'type d\'import']);

        $job = $manager->run($this->importType, $this->uploadFile, Exercise::current());

        $this->uploadFile = null;
        $this->selectedJobId = $job->id;
        $this->resetPage();

        if ($job->status === 'failed') {
            session()->flash('error', $job->report_summary ?: 'Échec de l\'importation.');
        } else {
            session()->flash('success', $job->report_summary ?: 'Importation terminée. Consultez le rapport.');
        }
    }

    public function selectJob(string $id): void
    {
        $this->selectedJobId = $id;
    }

    public function downloadTemplate(): StreamedResponse
    {
        $headers = ImportManager::TYPES[$this->importType]['template'] ?? ['code', 'label'];
        $filename = "modele_import_{$this->importType}.csv";

        return response()->streamDownload(function () use ($headers) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8
            fputcsv($out, $headers, ';');
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        $jobs = ImportJob::query()
            ->with('starter')
            ->orderByDesc('created_at')
            ->paginate(10);

        $selectedJob = $this->selectedJobId
            ? ImportJob::query()->with(['rows.errors'])->find($this->selectedJobId)
            : null;

        // Options groupées + libellés plats (source unique = catalogue du manager).
        $importGroups = [];
        $importTypes = [];
        foreach (ImportManager::TYPES as $key => $meta) {
            $importGroups[$meta['group']][$key] = $meta['label'];
            $importTypes[$key] = $meta['label'];
        }

        return view('livewire.imports.index', [
            'jobs' => $jobs,
            'selectedJob' => $selectedJob,
            'importGroups' => $importGroups,
            'importTypes' => $importTypes,
            'currentMeta' => ImportManager::TYPES[$this->importType] ?? null,
        ]);
    }
}
