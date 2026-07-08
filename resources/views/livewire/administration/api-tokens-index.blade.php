<div>
    <x-page-header
        title="Tokens API"
        description="Gestion des jetons d'accès Sanctum pour l'intégration REST."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Tokens API']]"
    />

    @if (session('success') && ! $plainToken)
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box>
        </div>
    @endif

    @if ($plainToken)
        <div class="mb-6" x-data="{ copied: false }">
            <x-alert variant="success" title="Nouveau token généré">
                <p>Copiez ce jeton maintenant : il ne sera plus jamais affiché.</p>
                <div class="mt-3 flex items-stretch gap-2">
                    <code class="min-w-0 flex-1 break-all rounded-lg border border-border bg-surface px-3 py-2 font-mono text-xs text-ink">{{ $plainToken }}</code>
                    <button type="button"
                        x-on:click="navigator.clipboard.writeText(@js($plainToken)); copied = true; setTimeout(() => copied = false, 2000)"
                        class="focus-ring inline-flex shrink-0 items-center gap-2 rounded-lg border border-border-strong bg-surface px-3 text-sm font-medium text-ink hover:bg-canvas"
                        aria-label="Copier le token">
                        <x-icon name="clipboard" class="h-4 w-4" />
                        <span x-text="copied ? 'Copié' : 'Copier'">Copier</span>
                    </button>
                </div>
            </x-alert>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-1">
            <x-card title="Créer un token" accent>
                <div class="space-y-4">
                    <x-form.input label="Nom du token" name="tokenName" required
                        wire:model="tokenName"
                        placeholder="Ex : ERP-SAGE" icon="key"
                        help="Un libellé permettant d'identifier l'usage du jeton." />

                    <x-info-box title="À savoir">
                        Le jeton n'est visible qu'une seule fois, juste après sa création.
                    </x-info-box>
                </div>
                <x-slot:footer>
                    <div class="flex justify-end">
                        <x-button wire:click="createToken" wire:loading.attr="disabled" wire:target="createToken" icon="plus">
                            Générer le token
                        </x-button>
                    </div>
                </x-slot:footer>
            </x-card>
        </div>

        <div class="lg:col-span-2">
            <x-card title="Tokens actifs" accent :padding="false">
                <div class="overflow-x-auto">
                    <table class="gb-table">
                        <thead>
                            <tr>
                                <th>Nom</th>
                                <th>Dernière utilisation</th>
                                <th>Créé le</th>
                                <th class="num">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($tokens as $token)
                                <tr wire:key="tok-{{ $token->id }}">
                                    <td class="font-medium text-ink">
                                        <span class="inline-flex items-center gap-2">
                                            <x-icon name="key" class="h-4 w-4 text-muted-soft" />
                                            {{ $token->name }}
                                        </span>
                                    </td>
                                    <td class="text-muted">{{ $token->last_used_at ? \App\Support\Format::dateHeureFr($token->last_used_at) : 'Jamais utilisé' }}</td>
                                    <td class="text-muted">@dateHeureFr($token->created_at)</td>
                                    <td>
                                        <div class="flex items-center justify-end gap-1">
                                            <button type="button" wire:click="revoke({{ $token->id }})" wire:confirm="Révoquer ce token ? Les intégrations qui l'utilisent perdront leur accès."
                                                class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-danger-50 hover:text-danger-600" aria-label="Révoquer le token">
                                                <x-icon name="x" class="h-4 w-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="p-0!">
                                        <x-empty-state icon="key" title="Aucun token actif"
                                            description="Créez un jeton pour permettre à une application externe d'accéder à l'API." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    </div>
</div>
