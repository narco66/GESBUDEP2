<div>
    <x-page-header
        title="Journal des connexions"
        description="Tentatives de connexion réussies et échouées"
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Connexions']]"
    />

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (email, adresse IP)…" />
            <x-slot:filters>
                <x-button variant="ghost" icon="refresh" wire:click="$set('search','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Date &amp; heure</th>
                        <th>Email</th>
                        <th>Utilisateur</th>
                        <th>Adresse IP</th>
                        <th>Résultat</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr wire:key="login-{{ $log->id }}">
                            <td class="whitespace-nowrap text-muted">@dateHeureFr($log->logged_at)</td>
                            <td class="text-ink">{{ $log->email_attempted }}</td>
                            <td class="text-muted">{{ $log->user?->display_name ?? '—' }}</td>
                            <td class="font-mono text-xs text-muted">{{ $log->ip_address }}</td>
                            <td>
                                @if ($log->successful)
                                    <x-badge variant="success" dot>Succès</x-badge>
                                @else
                                    <x-badge variant="danger" dot>{{ $log->failure_reason ?? 'Échec' }}</x-badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-0!">
                                <x-empty-state icon="key" title="Aucune connexion"
                                    description="Aucune tentative de connexion ne correspond à votre recherche." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$logs" label="connexions" />
        </x-slot:footer>
    </x-card>
</div>
