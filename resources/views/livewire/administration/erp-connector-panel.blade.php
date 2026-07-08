<div>
    <x-page-header title="Connecteur ERP" description="Synchronisation tiers et export écritures comptables (Sage / SAP / custom)"
        :breadcrumbs="[
            ['label' => 'Intégrations', 'url' => route('administration.integrations')],
            ['label' => 'Connecteur ERP'],
        ]">
        <x-slot:actions>
            <x-button wire:click="syncAll" wire:loading.attr="disabled" wire:target="syncAll" icon="refresh">
                <span wire:loading.remove wire:target="syncAll">Sync complète</span>
                <span wire:loading wire:target="syncAll">Sync en cours…</span>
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
                    <dt class="text-sm text-muted">Planification</dt>
                    <dd class="inline-flex items-center gap-1.5 text-sm font-medium text-ink">
                        <x-icon name="clock" class="h-4 w-4 text-muted-soft" />
                        Quotidien 07:00
                    </dd>
                </div>
            </dl>

            <div class="mt-5">
                <x-info-box title="Variables d'environnement">
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        <code class="rounded bg-surface px-1.5 py-0.5 font-mono text-xs">ERP_CONNECTOR_DRIVER</code>
                        <code class="rounded bg-surface px-1.5 py-0.5 font-mono text-xs">ERP_CONNECTOR_URL</code>
                        <code class="rounded bg-surface px-1.5 py-0.5 font-mono text-xs">ERP_CONNECTOR_API_KEY</code>
                        <code class="rounded bg-surface px-1.5 py-0.5 font-mono text-xs">ERP_WEBHOOK_SECRET</code>
                    </div>
                </x-info-box>
            </div>

            <x-slot:footer>
                <div class="flex flex-wrap items-center gap-2">
                    <x-button variant="secondary" icon="download" wire:click="syncPartners" wire:loading.attr="disabled" wire:target="syncPartners">
                        Importer tiers
                    </x-button>
                    <x-button variant="secondary" icon="upload" wire:click="exportPayments" wire:loading.attr="disabled" wire:target="exportPayments">
                        Exporter paiements
                    </x-button>
                </div>
            </x-slot:footer>
        </x-card>

        {{-- Dernière synchronisation --}}
        <x-card title="Dernière synchronisation" accent>
            @if ($lastPartners || $lastPayments)
                <div class="space-y-5">
                    @if ($lastPartners)
                        <div>
                            <p class="mb-2 flex items-center gap-1.5 text-[13px] font-semibold uppercase tracking-wide text-primary-900">
                                <x-icon name="users" class="h-4 w-4 text-primary-700" />
                                Tiers
                            </p>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-stat-card label="Importés" :value="$lastPartners['imported']" color="success" icon="check-circle" />
                                <x-stat-card label="Mis à jour" :value="$lastPartners['updated']" color="info" icon="refresh" />
                            </div>
                        </div>
                    @endif
                    @if ($lastPayments)
                        <div>
                            <p class="mb-2 flex items-center gap-1.5 text-[13px] font-semibold uppercase tracking-wide text-primary-900">
                                <x-icon name="bank" class="h-4 w-4 text-primary-700" />
                                Paiements
                            </p>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-stat-card label="Exportés" :value="$lastPayments['exported']" color="primary" icon="upload" />
                                <x-stat-card label="Acceptés" :value="$lastPayments['accepted']" color="success" icon="check-circle" />
                            </div>
                        </div>
                    @endif
                </div>
            @else
                <x-empty-state icon="briefcase" title="Aucune synchronisation récente"
                    description="Importez les tiers ou exportez les paiements pour lancer un échange avec l'ERP." />
            @endif
        </x-card>
    </div>
</div>
