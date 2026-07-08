<div>
    <x-page-header
        title="Simulateur d'accès"
        description="Rejoue le moteur de décision composite pour vérifier si une personne peut réaliser une action dans un contexte donné."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Administration'],
            ['label' => 'Simulateur d\'accès'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow-left" :href="route('administration.habilitations')">Habilitations</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-card title="Paramètres de simulation">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-form.select label="Personne" name="userId" required wire:model.live="userId" placeholder="— Choisir —">
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}">{{ $u->display_name }} ({{ $u->username }})</option>
                        @endforeach
                    </x-form.select>

                    <x-form.select label="Permission" name="permission" required wire:model.live="permission" placeholder="— Choisir —">
                        @foreach ($permissions as $perm)
                            <option value="{{ $perm }}">{{ $perm }}</option>
                        @endforeach
                    </x-form.select>

                    <x-form.select label="Périmètre (structure) — optionnel" name="organizationUnitId" wire:model.live="organizationUnitId" placeholder="— Sans contrainte —">
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->code }} — {{ $unit->label }}</option>
                        @endforeach
                    </x-form.select>

                    <x-form.select label="Opération (plafond) — optionnel" name="operation" wire:model.live="operation" placeholder="— Sans contrainte —">
                        @foreach ($operations as $op)
                            <option value="{{ $op->value }}">{{ $op->label() }}</option>
                        @endforeach
                    </x-form.select>

                    <x-form.input label="Montant (XAF) — optionnel" name="amount" wire:model.live="amount" icon="currency" />
                </div>

                <div class="mt-4 flex justify-end">
                    <x-button icon="check" wire:click="simulate" wire:loading.attr="disabled">Simuler la décision</x-button>
                </div>
            </x-card>

            @if ($result !== null)
                <div class="mt-6">
                    @if ($result['allowed'])
                        <x-info-box icon="check-circle" title="Accès AUTORISÉ">
                            La personne peut réaliser cette action dans le contexte fourni.
                        </x-info-box>
                    @else
                        <x-alert variant="danger" title="Accès REFUSÉ">
                            <p>{{ $result['detail'] ?? 'Accès refusé.' }}</p>
                            <p class="mt-1 text-xs">Motif technique : <span class="font-mono">{{ $result['reason'] }}</span></p>
                            @if ($result['escalation'])
                                <p class="mt-1 text-xs">Autorité compétente : <strong>{{ $result['escalation']['label'] }}</strong></p>
                            @endif
                        </x-alert>
                    @endif
                </div>
            @endif
        </div>

        <div>
            <x-card title="Autorité effective">
                @if ($effective === null)
                    <x-empty-state title="Aucune personne" description="Sélectionnez une personne pour afficher son autorité effective." icon="user" />
                @else
                    <dl class="space-y-3 text-sm">
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-muted">Rôles effectifs</dt>
                            <dd class="mt-1 flex flex-wrap gap-1.5">
                                @forelse ($effective['roles'] as $role)
                                    <x-badge variant="primary">{{ $role }}</x-badge>
                                @empty
                                    <span class="text-muted">Aucun rôle</span>
                                @endforelse
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-muted">Permissions effectives</dt>
                            <dd class="mt-1 font-semibold text-ink">{{ $effective['permission_count'] }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-muted">Périmètre organisationnel</dt>
                            <dd class="mt-1">
                                @if ($effective['perimeter'] === null)
                                    <x-badge variant="teal">Global (transverse)</x-badge>
                                @elseif (count($effective['perimeter']) === 0)
                                    <span class="text-muted">Aucun périmètre</span>
                                @else
                                    <span class="text-xs text-muted">{{ implode(', ', $effective['perimeter']) }}</span>
                                @endif
                            </dd>
                        </div>
                    </dl>
                @endif
            </x-card>
        </div>
    </div>
</div>
