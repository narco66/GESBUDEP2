<div>
    <x-page-header
        title="Exercices budgétaires"
        description="Gérez les exercices budgétaires, leurs périodes et leur statut opérationnel."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Référentiels financiers'], ['label' => 'Exercices budgétaires']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="upload">Importer</x-button>
            <x-button wire:click="openCreate" icon="plus">Nouvel exercice</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Total des exercices" :value="$stats['total']" sub="Exercices créés" color="primary" icon="calendar" />
        <x-stat-card label="Exercice courant" :value="$stats['current'] ?? '—'" sub="En cours" color="success" icon="check-circle" />
        <x-stat-card label="Exercices clôturés" :value="$stats['closed']" sub="Clôturés" color="violet" icon="database" />
        <x-stat-card label="À venir" :value="$stats['upcoming']" sub="Non démarrés" color="warning" icon="clock" />
    </div>

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher un exercice (code, libellé)…" />
            <x-slot:filters>
                <x-form.select wire:model.live="statusFilter">
                    <option value="">Statut : Tous</option>
                    <option value="open">En cours</option>
                    <option value="closed">Clôturé</option>
                    <option value="draft">À venir</option>
                </x-form.select>
                <x-button variant="ghost" icon="refresh" wire:click="$set('search',''); $set('statusFilter','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Exercice</th>
                        <th>Période</th>
                        <th>Statut</th>
                        <th>Exercice courant</th>
                        <th>Date d'ouverture</th>
                        <th>Date de clôture</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @php $statutLabels = ['provisional_close' => 'Clôture provisoire']; @endphp
                    @forelse ($exercises as $exercise)
                        <tr wire:key="ex-{{ $exercise->id }}">
                            <td>
                                <button type="button" wire:click="openEdit('{{ $exercise->id }}')" class="focus-ring rounded font-semibold text-primary-700 hover:underline" aria-label="Ouvrir l'exercice {{ $exercise->code }}">
                                    {{ $exercise->code }}
                                </button>
                                <p class="text-xs text-muted">{{ $exercise->label }}</p>
                            </td>
                            <td class="text-muted">@dateFr($exercise->start_date) — @dateFr($exercise->end_date)</td>
                            <td><x-badge-statut :status="$exercise->status">{{ $statutLabels[$exercise->status] ?? '' }}</x-badge-statut></td>
                            <td>
                                @if ($exercise->is_current)
                                    <x-icon name="star" solid class="h-5 w-5 text-warning-500" aria-label="Exercice courant" />
                                @else
                                    <span class="text-muted-soft">—</span>
                                @endif
                            </td>
                            <td class="text-muted">{{ $exercise->opened_at ? \App\Support\Format::dateFr($exercise->opened_at) : '—' }}</td>
                            <td class="text-muted">{{ $exercise->closed_at ? \App\Support\Format::dateFr($exercise->closed_at) : '—' }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <button type="button" wire:click="openEdit('{{ $exercise->id }}')" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700" aria-label="Modifier">
                                        <x-icon name="pencil" class="h-4 w-4" />
                                    </button>
                                    @unless ($exercise->is_current)
                                        <button type="button" wire:click="setCurrent('{{ $exercise->id }}')" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-warning-500" aria-label="Définir comme exercice courant">
                                            <x-icon name="star" class="h-4 w-4" />
                                        </button>
                                    @endunless
                                    @if ($exercise->status === 'draft')
                                        <button type="button" wire:click="openExercise('{{ $exercise->id }}')" wire:confirm="Ouvrir cet exercice ?" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-success-600" aria-label="Ouvrir l'exercice">
                                            <x-icon name="check-circle" class="h-4 w-4" />
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-0!">
                                <x-empty-state icon="calendar" title="Aucun exercice budgétaire"
                                    description="Aucun exercice ne correspond à votre recherche. Créez-en un pour commencer.">
                                    <x-button wire:click="openCreate" icon="plus">Nouvel exercice</x-button>
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$exercises" label="exercices" />
        </x-slot:footer>
    </x-card>

    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" :title="$editingId ? 'Modifier l\'exercice' : 'Nouvel exercice'" size="lg">
        <div class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input label="Code" name="code" required wire:model="code" placeholder="Ex : EX-2026" />
                <x-form.input label="Année fiscale" name="fiscal_year" type="number" required wire:model="fiscal_year" placeholder="Ex : 2026" />
            </div>
            <x-form.input label="Libellé" name="label" required wire:model="label" placeholder="Ex : Exercice budgétaire 2026" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.date label="Date de début" name="start_date" required wire:model="start_date" />
                <x-form.date label="Date de fin" name="end_date" required wire:model="end_date" />
            </div>
            <x-form.select label="Statut" name="status" required wire:model="status">
                <option value="draft">Brouillon</option>
                <option value="open">Ouvert</option>
                <option value="provisional_close">Clôture provisoire</option>
                <option value="closed">Clôturé</option>
            </x-form.select>
            <x-form.toggle label="Exercice courant" name="is_current" wire:model="is_current"
                description="Un seul exercice peut être courant : celui-ci deviendra l'exercice opérationnel." />
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Enregistrer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
