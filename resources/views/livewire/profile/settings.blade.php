<div>
    <x-page-header title="Mon profil" description="Informations personnelles et sécurité du compte"
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Mon profil']]" />

    @if (session('success'))
        <x-alert variant="success" class="mb-6" dismissible>{{ session('success') }}</x-alert>
    @endif

    <div x-data="{ tab: '{{ $showMfaSetup || $user->mfa_enabled ? 'securite' : 'profil' }}' }">
        {{-- Onglets --}}
        <div role="tablist" class="mb-6 flex flex-wrap items-center gap-1 overflow-x-auto border-b border-border">
            <button type="button" role="tab" @click="tab = 'profil'" :aria-selected="tab === 'profil' ? 'true' : 'false'"
                :class="tab === 'profil' ? 'border-primary-700 text-primary-700' : 'border-transparent text-muted hover:border-border-strong hover:text-ink'"
                class="focus-ring -mb-px inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition">
                <x-icon name="user" class="h-4 w-4" /> Profil
            </button>
            <button type="button" role="tab" @click="tab = 'securite'" :aria-selected="tab === 'securite' ? 'true' : 'false'"
                :class="tab === 'securite' ? 'border-primary-700 text-primary-700' : 'border-transparent text-muted hover:border-border-strong hover:text-ink'"
                class="focus-ring -mb-px inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition">
                <x-icon name="key" class="h-4 w-4" /> Sécurité
            </button>
            <button type="button" role="tab" @click="tab = 'preferences'" :aria-selected="tab === 'preferences' ? 'true' : 'false'"
                :class="tab === 'preferences' ? 'border-primary-700 text-primary-700' : 'border-transparent text-muted hover:border-border-strong hover:text-ink'"
                class="focus-ring -mb-px inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition">
                <x-icon name="bell" class="h-4 w-4" /> Préférences
            </button>
        </div>

        {{-- Onglet Profil --}}
        <div x-show="tab === 'profil'" role="tabpanel" class="max-w-2xl">
            <x-card title="Informations personnelles" accent>
                <div class="space-y-4">
                    <x-form.input label="Nom affiché" name="display_name" required wire:model="display_name" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.field label="Email">
                            <input type="email" value="{{ $user->email }}" disabled class="gb-input" />
                        </x-form.field>
                        <x-form.field label="Identifiant">
                            <input type="text" value="{{ $user->username }}" disabled class="gb-input" />
                        </x-form.field>
                    </div>
                    <x-form.field label="Rôle">
                        <div class="flex items-center">
                            <x-badge variant="primary">{{ $user->roles->first()?->name ?? '—' }}</x-badge>
                        </div>
                    </x-form.field>
                </div>

                <x-slot:footer>
                    <div class="flex justify-end">
                        <x-button icon="check" wire:click="updateProfile">Enregistrer</x-button>
                    </div>
                </x-slot:footer>
            </x-card>
        </div>

        {{-- Onglet Sécurité --}}
        <div x-show="tab === 'securite'" role="tabpanel" class="space-y-6">
            {{-- Mot de passe --}}
            <x-card title="Mot de passe" accent class="max-w-2xl">
                <div class="space-y-4">
                    <x-form.input label="Mot de passe actuel" name="current_password" type="password" wire:model="current_password" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.input label="Nouveau mot de passe" name="new_password" type="password" wire:model="new_password" help="8 caractères minimum." />
                        <x-form.input label="Confirmer le mot de passe" name="new_password_confirmation" type="password" wire:model="new_password_confirmation" />
                    </div>
                </div>
                <x-slot:footer>
                    <div class="flex justify-end">
                        <x-button variant="secondary" icon="key" wire:click="updatePassword">Changer le mot de passe</x-button>
                    </div>
                </x-slot:footer>
            </x-card>

            {{-- Authentification à deux facteurs --}}
            <x-card title="Authentification à deux facteurs (MFA)" accent>
                @if ($user->mfa_enabled)
                    <div class="space-y-4">
                        <x-alert variant="success" title="MFA activée">
                            Votre compte est protégé par un code TOTP à la connexion.
                        </x-alert>
                        <div class="flex flex-wrap items-end gap-3">
                            <x-form.field label="Code TOTP pour désactiver" name="disable_mfa_code" class="w-40">
                                <input wire:model="disable_mfa_code" type="text" maxlength="6" inputmode="numeric" placeholder="000000" class="gb-input tabular font-mono" aria-label="Code TOTP" />
                            </x-form.field>
                            <x-button variant="danger" icon="x" wire:click="disableMfa" wire:confirm="Désactiver la MFA ?">Désactiver</x-button>
                        </div>
                    </div>
                @elseif ($showMfaSetup && $mfaSecret)
                    <div class="grid gap-6 sm:grid-cols-2">
                        <div class="space-y-3">
                            <x-info-box title="Étape 1 — Scanner le QR code">
                                Ouvrez votre application d'authentification (Google Authenticator, Authy…) et scannez le code ci-dessous.
                            </x-info-box>
                            @if ($qrUrl)
                                <img src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&data={{ urlencode($qrUrl) }}" alt="QR code MFA" class="rounded-lg border border-border" />
                            @endif
                            <div class="rounded-lg border border-border bg-canvas px-3 py-2">
                                <span class="text-xs text-muted">Clé de secours :</span>
                                <span class="block font-mono text-xs break-all text-ink">{{ $mfaSecret }}</span>
                            </div>
                        </div>
                        <div class="space-y-3">
                            <x-form.field label="Étape 2 — Code de vérification" name="mfa_code">
                                <input wire:model="mfa_code" type="text" maxlength="6" inputmode="numeric" placeholder="000000" class="gb-input tabular font-mono" aria-label="Code de vérification" />
                            </x-form.field>
                            <div class="flex gap-2">
                                <x-button variant="success" icon="check" wire:click="confirmMfa">Confirmer</x-button>
                                <x-button variant="secondary" wire:click="$set('showMfaSetup', false)">Annuler</x-button>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="space-y-4">
                        <p class="text-sm text-muted">Renforcez la sécurité de votre compte avec un code TOTP à usage unique demandé à la connexion.</p>
                        <x-button icon="key" wire:click="startMfaSetup">Activer la MFA</x-button>
                    </div>
                @endif
            </x-card>
        </div>

        {{-- Onglet Préférences --}}
        <div x-show="tab === 'preferences'" role="tabpanel">
            <x-card title="Notifications push navigateur" accent x-data="pushNotifications()">
                <div class="space-y-4">
                    <x-info-box>
                        Recevez les alertes workflow même lorsque l'application est en arrière-plan (nécessite VAPID configuré).
                    </x-info-box>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-button variant="navy" icon="bell" @click="subscribe()" x-show="!subscribed" x-cloak>Activer les notifications push</x-button>
                        <x-button variant="danger-outline" icon="x" @click="unsubscribe()" x-show="subscribed" x-cloak>Désactiver</x-button>
                        <span x-show="subscribed" x-cloak class="inline-flex items-center gap-1.5 text-sm font-medium text-success-600">
                            <x-icon name="check-circle" class="h-4 w-4" /> Push activé
                        </span>
                        <span x-show="error" x-cloak class="text-sm text-danger-600" x-text="error"></span>
                    </div>
                </div>
            </x-card>
        </div>
    </div>
</div>

@script
<script>
    Alpine.data('pushNotifications', () => ({
        subscribed: false,
        error: '',
        endpoint: null,
        async init() {
            if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
            try {
                await navigator.serviceWorker.register('/sw.js');
                const reg = await navigator.serviceWorker.ready;
                const sub = await reg.pushManager.getSubscription();
                this.subscribed = !!sub;
                this.endpoint = sub?.endpoint;
            } catch (e) {}
        },
        async subscribe() {
            this.error = '';
            try {
                const res = await fetch('{{ route('push.public-key') }}', {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
                const { public_key, configured } = await res.json();
                if (!configured || !public_key) {
                    this.error = 'Push non configuré (VAPID). Contactez l\'administrateur.';
                    return;
                }
                const reg = await navigator.serviceWorker.ready;
                const sub = await reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: this.urlBase64ToUint8Array(public_key)
                });
                const json = sub.toJSON();
                await fetch('{{ route('push.subscribe') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ endpoint: json.endpoint, keys: json.keys })
                });
                this.subscribed = true;
                this.endpoint = json.endpoint;
            } catch (e) {
                this.error = 'Impossible d\'activer le push : ' + e.message;
            }
        },
        async unsubscribe() {
            if (!this.endpoint) return;
            await fetch('{{ route('push.unsubscribe') }}', {
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                credentials: 'same-origin',
                body: JSON.stringify({ endpoint: this.endpoint })
            });
            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.getSubscription();
            await sub?.unsubscribe();
            this.subscribed = false;
            this.endpoint = null;
        },
        urlBase64ToUint8Array(base64String) {
            const padding = '='.repeat((4 - base64String.length % 4) % 4);
            const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
            const raw = atob(base64);
            return Uint8Array.from([...raw].map(c => c.charCodeAt(0)));
        }
    }));
</script>
@endscript
