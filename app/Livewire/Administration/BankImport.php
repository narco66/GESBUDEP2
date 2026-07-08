<?php

namespace App\Livewire\Administration;

use App\Services\Integration\BankStatementImportService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Import relevé bancaire — GESBUDEP')]
class BankImport extends Component
{
    use WithFileUploads;

    public $statementFile;

    public ?array $result = null;

    public function mount(): void
    {
        $this->authorize('integrations.manage');
    }

    public function import(BankStatementImportService $service): void
    {
        $this->validate(['statementFile' => 'required|file|mimes:csv,txt|max:2048']);

        $this->result = $service->import($this->statementFile);
        $this->reset('statementFile');
        session()->flash('success', "{$this->result['matched']} paiement(s) rapproché(s), {$this->result['unmatched']} non trouvé(s).");
    }

    public function render()
    {
        return view('livewire.administration.bank-import');
    }
}
