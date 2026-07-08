<div>
    <x-page-header
        title="Affectations organisationnelles"
        description="Rattachement des utilisateurs aux structures, postes et périmètres de responsabilité (CEEAC)."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Affectations']]"
    >
        <x-slot:actions>
            @can('create', \App\Models\UserAssignment::class)
                <x-button wire:click="openCreate" icon="plus">Nouvelle affectation</x-button>
            @endcan
            @can('export', \App\Models\UserAssignment::class)
                <x-button variant="secondary" icon="download" :href="route('administration.assignments.export')">Exporter CSV</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4"><x-alert variant="success" dismissible>{{ session('success') }}</x-alert></div>
    @endif

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher (nom, matricule, e-mail)…" />
            <x-slot:filters>
                <x-form.select wire:model.live="filterUserId">
                    <option value="">Utilisateur : Tous</option>
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}">{{ $u->display_name }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="filterDepartmentId">
                    <option value="">Département : Tous</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}">{{ $d->code }} — {{ $d->label }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="filterDirectionId" :disabled="! $filterDepartmentId">
                    <option value="">Structure : Toutes</option>
                    @foreach ($filterDirections as $d)
                        <option value="{{ $d->id }}">{{ $d->code }} — {{ $d->label }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="filterServiceId" :disabled="! $filterDirectionId">
                    <option value="">Service : Tous</option>
                    @foreach ($filterServices as $s)
                        <option value="{{ $s->id }}">{{ $s->code }} — {{ $s->label }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="filterPositionId">
                    <option value="">Poste : Tous</option>
                    @foreach ($positions as $p)
                        <option value="{{ $p->id }}">{{ $p->label }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="statusFilter">
                    <option value="">Statut : Tous</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}">{{ $st->label() }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select wire:model.live="primaryFilter">
                    <option value="">Type : Tous</option>
                    <option value="primary">Principale</option>
                    <option value="secondary">Secondaire</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="$set('search',''); $set('statusFilter',''); $set('primaryFilter',''); $set('filterUserId',null); $set('filterDepartmentId',null); $set('filterDirectionId',null); $set('filterServiceId',null); $set('filterPositionId',null)">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Utilisateur</th>
                        <th>Poste</th>
                        <th>Structure</th>
                        <th>Responsable</th>
                        <th>Période</th>
                        <th>Statut</th>
                        <th>Type</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($assignments as $a)
                        @php
                            $crumb = $a->organizationUnit ? $hierarchy->breadcrumb($a->organizationUnit) : [];
                            $dept = $hierarchy->departmentFromBreadcrumb($crumb);
                            $dir = $hierarchy->intermediateFromBreadcrumb($crumb);
                            $svc = $hierarchy->childFromBreadcrumb($crumb) ?? $hierarchy->serviceFromBreadcrumb($crumb);
                        @endphp
                        <tr wire:key="assign-{{ $a->id }}">
                            <td>
                                <div class="font-medium text-ink">{{ $a->user?->display_name ?? '—' }}</div>
                                <div class="text-xs text-muted-soft">{{ $a->user?->username }}</div>
                            </td>
                            <td class="text-muted">{{ $a->position?->label ?? '—' }}</td>
                            <td class="text-muted text-sm">
                                @if ($dept)
                                    <div><span class="text-muted-soft">Dép.</span> {{ $dept->short_label ?? $dept->code }}</div>
                                @endif
                                @if ($dir)
                                    <div><span class="text-muted-soft">Struct.</span> {{ $dir->short_label ?? $dir->code }}</div>
                                @endif
                                @if ($svc)
                                    <div><span class="text-muted-soft">Svc.</span> {{ $svc->short_label ?? $svc->code }}</div>
                                @elseif ($a->organizationUnit)
                                    <div class="font-semibold text-primary-700">{{ $a->organizationUnit->code }}</div>
                                    <div>{{ $a->organizationUnit->label }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="text-muted">{{ $a->supervisor?->display_name ?? '—' }}</td>
                            <td class="text-muted text-sm whitespace-nowrap">
                                @dateFr($a->start_date)
                                @if ($a->end_date)
                                    <span class="text-muted-soft">→</span> @dateFr($a->end_date)
                                @endif
                            </td>
                            <td>
                                @php
                                    $statusVariant = match ($a->status?->value ?? $a->status) {
                                        'active' => 'success',
                                        'suspended' => 'warning',
                                        'ended', 'expired' => 'neutral',
                                        default => 'neutral',
                                    };
                                @endphp
                                <x-badge :variant="$statusVariant" dot>{{ $a->status?->label() ?? $a->status }}</x-badge>
                            </td>
                            <td>
                                @if ($a->is_primary)
                                    <x-badge variant="primary" dot>Principale</x-badge>
                                @else
                                    <x-badge variant="neutral" dot>Secondaire</x-badge>
                                @endif
                            </td>
                            <td class="text-right">
                                <div class="flex justify-end gap-1">
                                    @can('update', $a)
                                        <button type="button" wire:click="openEdit('{{ $a->id }}')" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700" title="Modifier">
                                            <x-icon name="pencil" class="size-4" />
                                        </button>
                                    @endcan
                                    @if ($a->status?->value === 'active' || $a->status === 'active')
                                        @can('setPrimary', $a)
                                            @if (! $a->is_primary)
                                                <button type="button" wire:click="setPrimary('{{ $a->id }}')" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700" title="Définir principale">
                                                    <x-icon name="star" class="size-4" />
                                                </button>
                                            @endif
                                        @endcan
                                        @can('suspend', $a)
                                            <button type="button" wire:click="suspend('{{ $a->id }}')" wire:confirm="Suspendre cette affectation ?" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-warning-700" title="Suspendre">
                                                <x-icon name="clock" class="size-4" />
                                            </button>
                                        @endcan
                                        @can('end', $a)
                                            <button type="button" wire:click="openEnd('{{ $a->id }}')" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-danger-700" title="Clôturer">
                                                <x-icon name="x-circle" class="size-4" />
                                            </button>
                                        @endcan
                                    @elseif ($a->status?->value === 'suspended' || $a->status === 'suspended')
                                        @can('reactivate', $a)
                                            <button type="button" wire:click="reactivate('{{ $a->id }}')" wire:confirm="Réactiver cette affectation ?" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-success-700" title="Réactiver">
                                                <x-icon name="refresh" class="size-4" />
                                            </button>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-0!">
                                <x-empty-state icon="briefcase" title="Aucune affectation"
                                    description="Aucune affectation ne correspond aux critères sélectionnés.">
                                    @can('create', \App\Models\UserAssignment::class)
                                        <x-button wire:click="openCreate" icon="plus">Nouvelle affectation</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$assignments" label="affectations" />
        </x-slot:footer>
    </x-card>

    {{-- Modal création / édition --}}
    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" :title="$editingId ? 'Modifier l\'affectation' : 'Nouvelle affectation'" size="lg">
        <div class="space-y-4">
            <x-form.select label="Utilisateur" name="user_id" required wire:model="user_id" placeholder="— Sélectionner —" :disabled="(bool) $editingId">
                @foreach ($users as $u)
                    <option value="{{ $u->id }}">{{ $u->display_name }} ({{ $u->username }})</option>
                @endforeach
            </x-form.select>

            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.select label="Département" name="department_id" wire:model.live="department_id" placeholder="— Facultatif —">
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}">{{ $d->code }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select label="Structure / direction" name="direction_id" wire:model.live="direction_id" placeholder="— Facultatif —" :disabled="! $department_id">
                    @foreach ($formDirections as $d)
                        <option value="{{ $d->id }}">{{ $d->code }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select label="Unité / service" name="service_id" wire:model="service_id" placeholder="— Facultatif —" :disabled="! $direction_id">
                    @foreach ($formServices as $s)
                        <option value="{{ $s->id }}">{{ $s->code }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <p class="text-xs text-muted-soft">Sélectionnez au minimum une structure (département, structure intermédiaire ou unité). Le niveau le plus précis sera retenu.</p>

            <x-form.select label="Poste / fonction" name="position_id" wire:model="position_id" placeholder="— Sélectionner —">
                @foreach ($positions as $p)
                    <option value="{{ $p->id }}">
                        {{ $p->label }}@if ($p->default_role_code) ({{ $p->default_role_code }})@endif
                    </option>
                @endforeach
            </x-form.select>

            <x-form.select label="Responsable hiérarchique" name="supervisor_id" wire:model="supervisor_id" placeholder="— Facultatif —">
                @foreach ($users as $u)
                    <option value="{{ $u->id }}">{{ $u->display_name }}</option>
                @endforeach
            </x-form.select>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.date label="Date de début" name="start_date" required wire:model="start_date" />
                <x-form.date label="Date de fin (facultatif)" name="end_date" wire:model="end_date" />
            </div>

            <x-form.textarea label="Motif" name="reason" wire:model="reason" rows="2" placeholder="Motif de l'affectation ou du changement…" />
            <x-form.textarea label="Observations" name="observations" wire:model="observations" rows="2" />

            <div class="rounded-lg border border-border bg-canvas-subtle p-3">
                <x-form.toggle label="Affectation principale" name="is_primary" wire:model="is_primary"
                    description="Une seule affectation principale active est autorisée par utilisateur." />
            </div>
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check" wire:loading.attr="disabled" wire:target="save">Enregistrer</x-button>
        </x-slot:footer>
    </x-modal>

    {{-- Modal clôture --}}
    <x-modal :feedback="$modalFeedback ?? null" :show="$showEndModal" title="Clôturer l'affectation" size="md" close="$set('showEndModal', false)">
        <x-form.textarea label="Motif de clôture" name="endReason" wire:model="endReason" required rows="3"
            placeholder="Indiquez le motif (mutation, fin de mission, etc.)…" />
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showEndModal', false)">Annuler</x-button>
            <x-button variant="danger" wire:click="confirmEnd" icon="check">Clôturer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
