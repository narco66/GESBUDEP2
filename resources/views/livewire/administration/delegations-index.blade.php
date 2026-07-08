<div>
    <x-page-header
        title="Délégations de pouvoir"
        description="Transfert temporaire d'habilitations entre agents."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Délégations']]"
    >
        <x-slot:actions>
            @can('delegations.manage')
                <x-button wire:click="openCreate" icon="plus">Nouvelle délégation</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Délégant</th>
                        <th>Délégataire</th>
                        <th>Structure</th>
                        <th>Niveau</th>
                        <th>Période</th>
                        <th>Motif</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($delegations as $d)
                        <tr wire:key="deleg-{{ $d->id }}">
                            <td class="text-ink">{{ $d->delegator?->display_name ?? '—' }}</td>
                            <td class="font-medium text-ink">{{ $d->delegate?->display_name ?? '—' }}</td>
                            <td class="text-muted">{{ $d->organizationUnit?->code ?? '—' }}</td>
                            <td class="text-muted">{{ strtoupper($d->validation_level ?? '—') }}</td>
                            <td class="text-muted">
                                <span class="inline-flex items-center gap-1.5">
                                    <x-icon name="calendar" class="h-4 w-4 text-muted-soft" />
                                    @dateFr($d->start_at) <span class="text-muted-soft">→</span> @dateFr($d->end_at)
                                </span>
                            </td>
                            <td class="text-muted">{{ $d->reason ?: '—' }}</td>
                            <td><x-badge-statut :status="$d->status" /></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0!">
                                <x-empty-state icon="refresh" title="Aucune délégation"
                                    description="Aucune délégation de pouvoir n'a été enregistrée.">
                                    @can('delegations.manage')
                                        <x-button wire:click="openCreate" icon="plus">Nouvelle délégation</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$delegations" label="délégations" />
        </x-slot:footer>
    </x-card>

    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" title="Nouvelle délégation" size="lg">
        <div class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select label="Délégant" name="delegator_id" required wire:model="delegator_id" placeholder="— Sélectionner —">
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}">{{ $u->display_name }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select label="Délégataire" name="delegate_id" required wire:model="delegate_id" placeholder="— Sélectionner —">
                    @foreach ($users as $u)
                        <option value="{{ $u->id }}">{{ $u->display_name }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select label="Structure concernée" name="organization_unit_id" required wire:model="organization_unit_id" placeholder="— Sélectionner —">
                    @foreach ($organizationUnits as $unit)
                        <option value="{{ $unit->id }}">{{ $unit->code }} — {{ $unit->label }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select label="Niveau de validation" name="validation_level" required wire:model="validation_level">
                    <option value="n1">N1 — Revue hiérarchique</option>
                    <option value="n2">N2 — Validation finale</option>
                    <option value="both">N1 et N2</option>
                </x-form.select>
            </div>
            <x-form.select label="Rôle délégué" name="role_id" required wire:model="role_id" placeholder="— Sélectionner —">
                @foreach ($roles as $r)
                    <option value="{{ $r->id }}">{{ str_replace('_', ' ', ucfirst($r->name)) }}</option>
                @endforeach
            </x-form.select>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.date label="Début" name="start_at" required wire:model="start_at" />
                <x-form.date label="Fin" name="end_at" required wire:model="end_at" />
            </div>
            <x-form.textarea label="Motif" name="reason" :maxlength="500" wire:model="reason" rows="2" placeholder="Motif de la délégation (facultatif)" />
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Enregistrer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
