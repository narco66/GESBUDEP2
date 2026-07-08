<?php

namespace App\Livewire\Administration;

use App\Models\User;
use App\Support\Traits\InteractsWithModalFeedback;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

#[Layout('layouts.app')]
#[Title('Administration — Utilisateurs — GESBUDEP')]
class UsersIndex extends Component
{
    use InteractsWithModalFeedback;
    use WithPagination;

    public string $search = '';

    public bool $showModal = false;

    public ?string $editingId = null;

    public string $username = '';

    public string $email = '';

    public string $display_name = '';

    public string $password = '';

    public string $status = 'active';

    public ?string $role_name = null;

    public function mount(): void
    {
        $this->authorize('users.manage');
    }

    public function openCreate(): void
    {
        $this->clearModalFeedback();
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(string $id): void
    {
        $this->clearModalFeedback();
        $user = User::query()->with('roles')->findOrFail($id);
        $this->editingId = $user->id;
        $this->username = $user->username;
        $this->email = $user->email;
        $this->display_name = $user->display_name;
        $this->status = $user->status;
        $this->role_name = $user->roles->first()?->name;
        $this->password = '';
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->handleModalAction(function () {
            $rules = [
                'username' => 'required|string|max:60|unique:users,username'.($this->editingId ? ",{$this->editingId},id" : ''),
                'email' => 'required|email|unique:users,email'.($this->editingId ? ",{$this->editingId},id" : ''),
                'display_name' => 'required|string|max:120',
                'status' => 'required|in:active,inactive',
                'role_name' => 'required|string|exists:roles,name',
            ];

            if (! $this->editingId) {
                $rules['password'] = 'required|string|min:8';
            } elseif ($this->password) {
                $rules['password'] = 'string|min:8';
            }

            $data = $this->validate($rules);

            $userData = [
                'username' => $data['username'],
                'email' => $data['email'],
                'display_name' => $data['display_name'],
                'status' => $data['status'],
            ];

            if (! empty($data['password'] ?? $this->password)) {
                $userData['password'] = Hash::make($this->password);
            }

            if ($this->editingId) {
                $user = User::query()->findOrFail($this->editingId);
                $user->update($userData);
            } else {
                $user = User::query()->create($userData);
            }

            $user->syncRoles([$data['role_name']]);
        }, $this->editingId ? 'Modification enregistrée avec succès.' : 'Enregistrement créé avec succès.', 'showModal', function () {
            $this->resetForm();
        });
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->username = '';
        $this->email = '';
        $this->display_name = '';
        $this->password = '';
        $this->status = 'active';
        $this->role_name = 'initiateur';
    }

    public function render()
    {
        $users = User::query()
            ->with('roles')
            ->when($this->search, fn ($q) => $q->where(function ($q) {
                $q->where('username', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%")
                    ->orWhere('display_name', 'like', "%{$this->search}%");
            }))
            ->orderBy('display_name')
            ->paginate(10);

        return view('livewire.administration.users-index', [
            'users' => $users,
            'roles' => Role::query()->orderBy('name')->get(),
            'stats' => [
                'total' => User::count(),
                'active' => User::where('status', 'active')->count(),
            ],
        ]);
    }
}
