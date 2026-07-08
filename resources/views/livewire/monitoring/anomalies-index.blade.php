<div>
    <x-page-header
        title="Anomalies, alertes & plans d'action"
        description="Détection, traitement et suivi des anomalies, alertes et actions correctives."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Suivi, Rapprochement & Reporting'],
            ['label' => 'Anomalies & alertes'],
        ]"
    >
        <x-slot:actions>
            @can('anomaly.resolve')
                <x-button icon="refresh" wire:click="detect" wire:loading.attr="disabled">Détecter</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4"><x-info-box icon="check-circle" title="Suivi">{{ session('success') }}</x-info-box></div>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Anomalies ouvertes" :value="$openAnomalies" :color="$openAnomalies > 0 ? 'danger' : 'success'" icon="exclamation-triangle" />
        <x-stat-card label="Alertes actives" :value="$openAlerts" :color="$openAlerts > 0 ? 'warning' : 'success'" icon="bell" />
    </div>

    @php($tabs = ['anomalies' => 'Anomalies', 'alerts' => 'Alertes', 'plans' => 'Plans d\'action'])
    <div class="mb-4 flex flex-wrap gap-1 border-b border-border">
        @foreach ($tabs as $key => $label)
            <button wire:click="$set('tab', '{{ $key }}')"
                @class(['focus-ring -mb-px rounded-t-lg px-3 py-2 text-sm font-medium', 'border-b-2 border-primary-600 text-primary-700' => $tab === $key, 'text-muted hover:text-ink' => $tab !== $key])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- ANOMALIES --}}
    @if ($tab === 'anomalies')
        <x-card :padding="false">
            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr><th>Référence</th><th>Catégorie</th><th>Gravité</th><th>Objet</th><th>Statut</th><th class="num">Actions</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($anomalies as $anomaly)
                            <tr wire:key="ano-{{ $anomaly->id }}">
                                <td class="font-mono text-xs">{{ $anomaly->reference }}</td>
                                <td>{{ $anomaly->typeEnum()?->label() ?? $anomaly->category }}</td>
                                <td><x-badge-statut :status="$anomaly->severity" /></td>
                                <td class="text-muted">{{ \Illuminate\Support\Str::limit($anomaly->title, 50) }}</td>
                                <td><x-badge-statut :status="$anomaly->status" /></td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        @if ($anomaly->isOpen())
                                            @can('anomaly.assign')
                                                <x-button size="sm" variant="secondary" wire:click="assignToMe('{{ $anomaly->id }}')">Prendre en charge</x-button>
                                            @endcan
                                            @can('anomaly.resolve')
                                                <x-button size="sm" variant="success" wire:click="resolveAnomaly('{{ $anomaly->id }}')">Résoudre</x-button>
                                            @endcan
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-0!"><x-empty-state icon="check-circle" title="Aucune anomalie" description="Aucune anomalie dans votre périmètre." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif

    {{-- ALERTES --}}
    @if ($tab === 'alerts')
        <x-card :padding="false">
            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr><th>Référence</th><th>Type</th><th>Niveau</th><th>Objet</th><th>Statut</th><th class="num">Actions</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($alerts as $alert)
                            <tr wire:key="alt-{{ $alert->id }}">
                                <td class="font-mono text-xs">{{ $alert->reference }}</td>
                                <td class="text-muted">{{ $alert->type }}</td>
                                <td><x-badge-statut :status="$alert->level" /></td>
                                <td>{{ \Illuminate\Support\Str::limit($alert->title, 50) }}</td>
                                <td><x-badge-statut :status="$alert->status" /></td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        @if ($alert->isOpen())
                                            @can('anomaly.resolve')
                                                <x-button size="sm" variant="secondary" wire:click="acknowledgeAlert('{{ $alert->id }}')">Acquitter</x-button>
                                                <x-button size="sm" variant="success" wire:click="resolveAlert('{{ $alert->id }}')">Résoudre</x-button>
                                            @endcan
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="p-0!"><x-empty-state icon="bell" title="Aucune alerte" description="Aucune alerte active dans votre périmètre." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif

    {{-- PLANS D'ACTION --}}
    @if ($tab === 'plans')
        <x-card :padding="false">
            <x-toolbar>
                <x-slot:filters>
                    @can('action-plan.manage')
                        <x-button icon="plus" wire:click="openPlanModal">Nouveau plan</x-button>
                    @endcan
                </x-slot:filters>
            </x-toolbar>
            <div class="overflow-x-auto">
                <table class="gb-table">
                    <thead>
                        <tr><th>Référence</th><th>Titre</th><th>Origine</th><th>Priorité</th><th class="num">Avancement</th><th>Statut</th><th class="num">Actions</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($plans as $plan)
                            <tr wire:key="pac-{{ $plan->id }}">
                                <td class="font-mono text-xs">{{ $plan->reference }}</td>
                                <td>{{ \Illuminate\Support\Str::limit($plan->title, 50) }}</td>
                                <td class="text-muted">{{ $plan->origin }}</td>
                                <td><x-badge-statut :status="$plan->priority" /></td>
                                <td class="num">{{ $plan->progress }} %</td>
                                <td><x-badge-statut :status="$plan->status" /></td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        @can('action-plan.manage')
                                            @if ($plan->isOpen())
                                                <x-button size="sm" variant="secondary" wire:click="verifyPlan('{{ $plan->id }}')">Vérifier</x-button>
                                            @endif
                                            @if ($plan->status !== 'closed')
                                                <x-button size="sm" variant="ghost" wire:click="closePlan('{{ $plan->id }}')">Clôturer</x-button>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="p-0!"><x-empty-state icon="clipboard" title="Aucun plan" description="Aucun plan d'action dans votre périmètre." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-modal :feedback="$modalFeedback ?? null" :show="$showPlanModal" close="$set('showPlanModal', false)" title="Nouveau plan d'action" size="md">
            <div class="space-y-4">
                <x-form.input label="Titre" name="planTitle" required wire:model="planTitle" />
                <x-form.select label="Priorité" name="planPriority" wire:model="planPriority">
                    <option value="low">Faible</option>
                    <option value="medium">Moyenne</option>
                    <option value="high">Élevée</option>
                    <option value="critical">Critique</option>
                </x-form.select>
            </div>
            <x-slot:footer>
                <x-button variant="secondary" wire:click="$set('showPlanModal', false)">Annuler</x-button>
                <x-button wire:click="createPlan" icon="check">Créer</x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
