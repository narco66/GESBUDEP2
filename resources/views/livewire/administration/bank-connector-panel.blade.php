<div>
    <x-page-header title="Connecteur bancaire" description="Synchronisation automatique avec l'API banque (BICEC / BEAC)"
        :breadcrumbs="[
            ['label' => 'Intégrations', 'url' => route('administration.integrations')],
            ['label' => 'Connecteur bancaire'],
        ]">
        <x-slot:actions>
            <x-button wire:click="sync" wire:loading.attr="disabled" wire:target="sync" icon="refresh">
                <span wire:loading.remove wire:target="sync">Synchroniser maintenant</span>
                <span wire:loading wire:target="sync">Sync en cours…</span>
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4">
            <x-info-box icon="check-circle" title="Synchronisation terminée">{{ session('success') }}</x-info-box>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Configuration --}}
        <x-card title="Configuration du connecteur" accent>
            <dl class="divide-y divide-border">
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-sm text-muted">Driver</dt>
                    <dd><code class="rounded bg-canvas px-1.5 py-0.5 font-mono text-xs text-ink">{{ $driver }}</code></dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-sm text-muted">Fournisseur</dt>
                    <dd class="text-sm font-medium text-ink">{{ $provider }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-sm text-muted">État de connexion</dt>
                    <dd>
                        @if ($connector->isConfigured())
                            <x-badge variant="success" dot>Connecté</x-badge>
                        @else
                            <x-badge variant="warning" dot>Mode simulation (mock)</x-badge>
                        @endif
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-4 py-2.5">
                    <dt class="text-sm text-muted">Planification</dt>
                    <dd class="inline-flex items-center gap-1.5 text-sm font-medium text-ink">
                        <x-icon name="clock" class="h-4 w-4 text-muted-soft" />
                        Quotidien 06:00
                    </dd>
                </div>
            </dl>

            <div class="mt-5">
                <x-info-box title="Variables d'environnement">
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        <code class="rounded bg-surface px-1.5 py-0.5 font-mono text-xs">BANK_CONNECTOR_DRIVER</code>
                        <code class="rounded bg-surface px-1.5 py-0.5 font-mono text-xs">BANK_CONNECTOR_URL</code>
                        <code class="rounded bg-surface px-1.5 py-0.5 font-mono text-xs">BANK_CONNECTOR_API_KEY</code>
                        <code class="rounded bg-surface px-1.5 py-0.5 font-mono text-xs">BANK_WEBHOOK_SECRET</code>
                    </div>
                    <p class="mt-2 text-info-700/90">Driver accepté : <code class="font-mono">mock</code> ou <code class="font-mono">http</code>.</p>
                </x-info-box>
            </div>
        </x-card>

        {{-- Dernière synchronisation --}}
        <x-card title="Dernière synchronisation" accent>
            @if ($lastSync)
                <div class="grid gap-3 sm:grid-cols-3">
                    <x-stat-card label="Transactions reçues" :value="$lastSync['transactions']" color="primary" icon="database" />
                    <x-stat-card label="Rapprochées" :value="$lastSync['matched']" color="success" icon="check-circle" />
                    <x-stat-card label="Non trouvées" :value="$lastSync['unmatched']" color="warning" icon="exclamation" />
                </div>
            @else
                <x-empty-state icon="bank" title="Aucune synchronisation récente"
                    description="Lancez une synchronisation pour récupérer les transactions bancaires et les rapprocher automatiquement." />
            @endif
        </x-card>
    </div>
</div>
