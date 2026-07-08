<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login as LoginComponent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class LoginNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_input_is_trimmed_before_authentication(): void
    {
        User::query()->create([
            'username' => 'initiateur',
            'email' => 'jeanpaul.nguema@ceeac.int',
            'display_name' => 'Jean-Paul NGUEMA',
            'password' => Hash::make('GESBUDEP2026!'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Livewire::test(LoginComponent::class)
            ->set('login', ' jeanpaul.nguema@ceeac.int ')
            ->set('password', 'GESBUDEP2026!')
            ->call('authenticate')
            ->assertSet('login', 'jeanpaul.nguema@ceeac.int')
            ->assertRedirect(route('dashboard'));
    }
}
