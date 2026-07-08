<?php

namespace Tests\Unit\Support;

use App\Livewire\Administration\UsersIndex;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class ModalFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_modal_shows_validation_feedback_on_invalid_save(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->actingAs($admin);

        Livewire::test(UsersIndex::class)
            ->call('openCreate')
            ->set('username', '')
            ->set('email', 'invalid')
            ->call('save')
            ->assertHasErrors(['username', 'email']);
    }

    public function test_modal_shows_success_feedback_on_valid_save(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'nodoua')->firstOrFail();
        $this->actingAs($admin);

        Livewire::test(UsersIndex::class)
            ->call('openCreate')
            ->set('username', 'new.user')
            ->set('email', 'new.user@ceeac.int')
            ->set('display_name', 'Nouvel Utilisateur')
            ->set('password', 'password123')
            ->set('role_name', 'initiateur')
            ->call('save')
            ->assertSet('modalFeedback.type', 'success')
            ->assertSet('modalFeedback.message', 'Enregistrement créé avec succès.');
    }
}
