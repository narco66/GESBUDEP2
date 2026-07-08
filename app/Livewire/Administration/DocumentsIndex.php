<?php

namespace App\Livewire\Administration;

use App\Models\Document;
use App\Models\Exercise;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Gestion documentaire — GESBUDEP')]
class DocumentsIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public function mount(): void
    {
        $this->authorize('documents.view');
    }

    public function render()
    {
        $exercise = Exercise::current();

        $query = Document::query()->with(['documentType', 'versions'])->latest();

        if ($exercise) {
            $query->where('exercise_id', $exercise->id);
        }

        if ($this->search) {
            $query->where('title', 'like', "%{$this->search}%");
        }

        return view('livewire.administration.documents-index', [
            'documents' => $query->paginate(15),
            'exercise' => $exercise,
        ]);
    }
}
