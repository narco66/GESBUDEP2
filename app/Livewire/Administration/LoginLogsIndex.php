<?php

namespace App\Livewire\Administration;

use App\Models\LoginLog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Journal des connexions — GESBUDEP')]
class LoginLogsIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public function mount(): void
    {
        $this->authorize('login_logs.view');
    }

    public function render()
    {
        $query = LoginLog::query()->with('user')->latest('logged_at');

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('email_attempted', 'like', "%{$this->search}%")
                    ->orWhere('ip_address', 'like', "%{$this->search}%");
            });
        }

        return view('livewire.administration.login-logs-index', [
            'logs' => $query->paginate(20),
        ]);
    }
}
