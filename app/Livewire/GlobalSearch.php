<?php

namespace App\Livewire;

use App\Models\Commitment;
use App\Models\Exercise;
use App\Models\Need;
use App\Models\Payment;
use App\Models\ThirdParty;
use App\Services\Security\OrganizationScopeService;
use Livewire\Component;

class GlobalSearch extends Component
{
    public string $query = '';

    public bool $open = false;

    public function updatedQuery(): void
    {
        $this->open = strlen($this->query) >= 2;
    }

    public function render()
    {
        $results = ['needs' => collect(), 'commitments' => collect(), 'partners' => collect(), 'payments' => collect()];

        if (strlen($this->query) >= 2) {
            $exercise = Exercise::current();
            $term = '%'.$this->query.'%';

            if ($exercise && auth()->user()?->can('needs.view')) {
                $needQuery = Need::query()
                    ->where('exercise_id', $exercise->id)
                    ->where(fn ($q) => $q->where('reference', 'like', $term)->orWhere('subject', 'like', $term));
                app(OrganizationScopeService::class)->scopeNeeds($needQuery);
                $results['needs'] = $needQuery->limit(5)->get(['id', 'reference', 'subject']);
            }

            if ($exercise && auth()->user()?->can('commitments.view')) {
                $results['commitments'] = Commitment::query()
                    ->where('exercise_id', $exercise->id)
                    ->where('reference', 'like', $term)
                    ->limit(5)->get(['id', 'reference']);
            }

            if (auth()->user()?->can('partners.view')) {
                $results['partners'] = ThirdParty::query()
                    ->where(fn ($q) => $q->where('code', 'like', $term)->orWhere('legal_name', 'like', $term))
                    ->limit(5)->get(['id', 'code', 'legal_name']);
            }

            if ($exercise && auth()->user()?->can('payments.view')) {
                $results['payments'] = Payment::query()
                    ->where('exercise_id', $exercise->id)
                    ->where(fn ($q) => $q->where('reference', 'like', $term)->orWhere('bank_reference', 'like', $term))
                    ->limit(5)->get(['id', 'reference']);
            }
        }

        return view('livewire.global-search', ['results' => $results]);
    }
}
