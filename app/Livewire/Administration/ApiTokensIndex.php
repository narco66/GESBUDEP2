<?php

namespace App\Livewire\Administration;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Tokens API — GESBUDEP')]
class ApiTokensIndex extends Component
{
    public string $tokenName = '';

    public ?string $plainToken = null;

    public function mount(): void
    {
        $this->authorize('api.tokens.manage');
    }

    public function createToken(): void
    {
        $this->validate(['tokenName' => 'required|string|max:120']);

        $token = auth()->user()->createToken($this->tokenName);
        $this->plainToken = $token->plainTextToken;
        $this->tokenName = '';
        session()->flash('success', 'Token créé — copiez-le maintenant, il ne sera plus affiché.');
    }

    public function revoke(int $tokenId): void
    {
        auth()->user()->tokens()->where('id', $tokenId)->delete();
        session()->flash('success', 'Token révoqué.');
    }

    public function render()
    {
        return view('livewire.administration.api-tokens-index', [
            'tokens' => auth()->user()->tokens()->latest()->get(),
        ]);
    }
}
