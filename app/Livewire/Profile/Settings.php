<?php

namespace App\Livewire\Profile;

use App\Services\Security\MfaService;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Mon profil — GESBUDEP')]
class Settings extends Component
{
    public string $display_name = '';

    public string $current_password = '';

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public bool $showMfaSetup = false;

    public ?string $mfaSecret = null;

    public string $mfa_code = '';

    public string $disable_mfa_code = '';

    public function mount(): void
    {
        $this->display_name = auth()->user()->display_name ?? '';
    }

    public function updateProfile(): void
    {
        $data = $this->validate([
            'display_name' => 'required|string|max:120',
        ]);

        auth()->user()->update($data);
        session()->flash('success', 'Profil mis à jour.');
    }

    public function updatePassword(): void
    {
        $this->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        if (! Hash::check($this->current_password, auth()->user()->password)) {
            $this->addError('current_password', 'Mot de passe actuel incorrect.');

            return;
        }

        auth()->user()->update(['password' => Hash::make($this->new_password)]);
        $this->reset(['current_password', 'new_password', 'new_password_confirmation']);
        session()->flash('success', 'Mot de passe modifié.');
    }

    public function startMfaSetup(MfaService $mfa): void
    {
        $this->mfaSecret = $mfa->generateSecret();
        $this->showMfaSetup = true;
        $this->mfa_code = '';
    }

    public function confirmMfa(MfaService $mfa): void
    {
        $this->validate(['mfa_code' => 'required|string|size:6']);

        if (! $this->mfaSecret || ! $mfa->enable(auth()->user(), $this->mfaSecret, $this->mfa_code)) {
            $this->addError('mfa_code', 'Code invalide. Réessayez.');

            return;
        }

        $this->reset(['showMfaSetup', 'mfaSecret', 'mfa_code']);
        session()->flash('success', 'Authentification à deux facteurs activée.');
    }

    public function disableMfa(MfaService $mfa): void
    {
        $this->validate(['disable_mfa_code' => 'required|string|size:6']);

        if (! $mfa->verifyUser(auth()->user(), $this->disable_mfa_code)) {
            $this->addError('disable_mfa_code', 'Code MFA invalide.');

            return;
        }

        $mfa->disable(auth()->user());
        $this->reset('disable_mfa_code');
        session()->flash('success', 'MFA désactivée.');
    }

    public function render(MfaService $mfa)
    {
        $user = auth()->user();
        $qrUrl = ($this->showMfaSetup && $this->mfaSecret)
            ? $mfa->getQrUrl($user, $this->mfaSecret)
            : null;

        return view('livewire.profile.settings', [
            'user' => $user,
            'qrUrl' => $qrUrl,
        ]);
    }
}
