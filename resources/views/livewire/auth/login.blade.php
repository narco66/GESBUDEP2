<div>
    @if ($mfaStep)
        <div class="mb-6">
            <h1 class="text-lg font-extrabold text-nuit">Vérification en deux étapes</h1>
            <p class="mt-1 text-sm text-slate-600">Saisissez le code à 6 chiffres généré par votre application d'authentification.</p>
        </div>

        <form wire:submit="verifyMfa" class="flex flex-col gap-4">
            <x-form.field label="Code de vérification" name="mfa_code" required>
                <input wire:model="mfa_code" id="mfa_code" type="text" inputmode="numeric" maxlength="6"
                       autocomplete="one-time-code"
                       @if ($errors->has('mfa_code')) aria-invalid="true" @endif
                       class="gb-input text-center text-lg font-semibold tracking-[0.5em]">
            </x-form.field>

            <x-button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled" wire:target="verifyMfa">
                <span wire:loading.remove wire:target="verifyMfa">Valider</span>
                <span wire:loading wire:target="verifyMfa">Vérification…</span>
            </x-button>
        </form>
    @else
        <div class="mb-6">
            <h1 class="text-lg font-extrabold text-nuit">Connexion</h1>
            <p class="mt-1 text-sm text-slate-600">Accédez à votre espace de gestion de la dépense.</p>
        </div>

        @if (session('status'))
            <x-alert variant="success" class="mb-4">{{ session('status') }}</x-alert>
        @endif

        <form wire:submit="authenticate" class="flex flex-col gap-4">
            <x-form.input label="Identifiant ou e-mail" name="login" required icon="user"
                          wire:model="login" type="text" autocomplete="username"
                          x-data="{}"
                          x-on:blur="$event.target.value = $event.target.value.trim(); $dispatch('input', $event.target.value)"
                          x-on:input.debounce.250ms="$event.target.value = $event.target.value.trim()"
            />

            <x-form.input label="Mot de passe" name="password" required icon="key"
                          wire:model="password" type="password" autocomplete="current-password" />

            <div class="flex items-center justify-between gap-3">
                <x-form.toggle label="Se souvenir de moi" name="remember" wire:model="remember" />
                <a href="{{ route('password.request') }}" class="focus-ring rounded text-sm font-semibold text-royal hover:text-royal-700">Mot de passe oublié ?</a>
            </div>

            <x-button type="submit" variant="primary" class="w-full" wire:loading.attr="disabled" wire:target="authenticate">
                <span wire:loading.remove wire:target="authenticate">Se connecter</span>
                <span wire:loading wire:target="authenticate">Connexion…</span>
            </x-button>
        </form>
    @endif

    {{-- Avertissement de sécurité (obligatoire) --}}
    <div class="mt-6 flex items-start gap-2 rounded-lg bg-ciel-50 px-3 py-2.5 text-xs text-slate-600">
        <x-icon name="key" class="mt-0.5 h-4 w-4 shrink-0 text-royal" />
        <p>Accès strictement réservé aux utilisateurs habilités. Toute connexion est journalisée.</p>
    </div>
</div>
