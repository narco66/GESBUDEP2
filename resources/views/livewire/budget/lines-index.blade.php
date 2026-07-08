@php use App\Support\Format; @endphp
<div>
    <x-page-header
        title="Budget par nature et ligne"
        description="Vue consolidée des crédits : budget hors PAP, budget rattaché au Plan Annuel de Performance et total consolidé."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Budget'], ['label' => 'Budget par nature et ligne']]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="chart" :href="route('budget.reconciliation')">Réconciliation</x-button>
            @can('budget.view')
                <x-button variant="secondary" icon="download" :href="route('budget.export.excel', $exportParams)">Excel</x-button>
                <x-button variant="secondary" icon="download" :href="route('budget.export.csv', $exportParams)">CSV</x-button>
                <x-button variant="secondary" icon="report" :href="route('budget.export.pdf', $exportParams)">PDF</x-button>
            @endcan
            @can('budget.manage')
                <x-button variant="secondary" icon="flow" :href="route('budget.movements')">Mouvements</x-button>
            @endcan
            @can('imports.manage')
                <x-button icon="upload" :href="route('administration.imports', ['type' => 'budget'])">Importer le budget</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    {{-- Budget consolidé : hors PAP · PAP · global --}}
    <div class="mb-6 grid gap-4 md:grid-cols-3">
        <x-stat-card label="Budget hors PAP" :value="Format::montant($split['hors_pap']['revised'])"
            sub="Budget par nature" color="primary" icon="database" />
        <x-stat-card label="Budget PAP" :value="Format::montant($split['pap']['revised'])"
            sub="Plan Annuel de Performance" color="teal" icon="briefcase" />
        <x-stat-card label="Budget global consolidé" :value="Format::montant($split['global']['revised'])"
            sub="Hors PAP + PAP" color="info" icon="bank" />
    </div>

    {{-- Barre de filtres --}}
    <x-card :padding="false" class="mb-6">
        <div class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-form.select label="Exercice" name="exerciseId" wire:model.live="exerciseId">
                @foreach ($exercises as $ex)
                    <option value="{{ $ex->id }}">{{ $ex->fiscal_year }}</option>
                @endforeach
            </x-form.select>

            <x-form.select label="Type de budget" name="budgetType" wire:model.live="budgetType">
                <option value="all">Tous les budgets</option>
                <option value="pap">Budget PAP</option>
                <option value="hors_pap">Budget hors PAP</option>
            </x-form.select>

            <x-form.select label="Département" name="departmentId" wire:model.live="departmentId" placeholder="Tous">
                @foreach ($departments as $u)
                    <option value="{{ $u->id }}">{{ $u->short_label ?? $u->label }}</option>
                @endforeach
            </x-form.select>

            <x-form.select label="Direction" name="directionId" wire:model.live="directionId" placeholder="Toutes">
                @foreach ($directions as $u)
                    <option value="{{ $u->id }}">{{ $u->short_label ?? $u->label }}</option>
                @endforeach
            </x-form.select>

            <x-form.select label="Service" name="serviceId" wire:model.live="serviceId" placeholder="Tous">
                @foreach ($services as $u)
                    <option value="{{ $u->id }}">{{ $u->short_label ?? $u->label }}</option>
                @endforeach
            </x-form.select>

            <x-form.select label="Activité PAP" name="papItemId" wire:model.live="papItemId" placeholder="Toutes">
                @foreach ($papActivities as $it)
                    <option value="{{ $it->id }}">{{ $it->rbmNode?->code }} — {{ Str::limit($it->rbmNode?->label, 40) }}</option>
                @endforeach
            </x-form.select>

            <x-form.select label="Source de financement" name="fundingSourceId" wire:model.live="fundingSourceId" placeholder="Toutes">
                @foreach ($fundingSources as $s)
                    <option value="{{ $s->id }}">{{ $s->code }} — {{ Str::limit($s->label, 30) }}</option>
                @endforeach
            </x-form.select>

            <x-form.select label="Statut" name="status" wire:model.live="status" placeholder="Tous">
                <option value="active">Actif</option>
                <option value="revised">Révisé</option>
                <option value="closed">Clôturé</option>
            </x-form.select>
        </div>
        <div class="flex flex-wrap items-center gap-3 border-t border-border px-4 py-3">
            <div class="min-w-64 flex-1">
                <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher une ligne (code, libellé)…" />
            </div>
            <x-button variant="ghost" icon="refresh" wire:click="resetFilters">Réinitialiser</x-button>
        </div>
    </x-card>

    @if (! $version)
        <x-card>
            <x-empty-state icon="report" title="Aucune version de budget"
                :description="$exercise ? 'Aucune version de budget pour l\'exercice ' . $exercise->fiscal_year . '.' : 'Aucun exercice sélectionné.'" />
        </x-card>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Tableau des lignes --}}
            <x-card title="Lignes budgétaires" :padding="false" class="lg:col-span-2">
                <x-slot:actions>
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-canvas px-2.5 py-1 text-xs font-medium text-muted">
                        {{ $filteredTotals['count'] }} ligne{{ $filteredTotals['count'] > 1 ? 's' : '' }}
                    </span>
                </x-slot:actions>

                <div class="overflow-x-auto">
                    <table class="gb-table">
                        <thead>
                            <tr>
                                <th class="w-24">Type</th>
                                <th>Code</th>
                                <th>Libellé</th>
                                <th class="num">Révisé</th>
                                <th class="num">Exécuté</th>
                                <th class="num">Disponible</th>
                                <th class="w-32">Taux</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($lines as $line)
                                <tr wire:key="line-{{ $line->id }}" wire:click="select('{{ $line->id }}')"
                                    @class(['cursor-pointer', 'bg-primary-50' => $selectedId === $line->id])>
                                    <td>
                                        <x-badge :variant="$line->is_pap ? 'teal' : 'primary'" size="sm">
                                            {{ $line->is_pap ? 'PAP' : 'Hors PAP' }}
                                        </x-badge>
                                    </td>
                                    <td class="font-semibold text-primary-700">{{ $line->code }}</td>
                                    <td>
                                        <p class="max-w-xs truncate text-ink">{{ $line->label }}</p>
                                        @if ($line->is_pap && $line->papItem?->rbmNode)
                                            <p class="text-xs text-muted">Activité {{ $line->papItem->rbmNode->code }}</p>
                                        @elseif ($line->economicItem)
                                            <p class="text-xs text-muted">Nature {{ $line->economicItem->account_code }}</p>
                                        @endif
                                    </td>
                                    <td class="num tabular">@montant($line->balances['revised'])</td>
                                    <td class="num tabular text-warning-700">@montant($line->balances['executed'])</td>
                                    <td class="num tabular font-medium text-success-700">@montant($line->balances['available'])</td>
                                    <td><x-progress :value="$line->balances['engagement_rate']" color="warning" size="sm" showValue /></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="p-0!">
                                        <x-empty-state icon="database" title="Aucune ligne"
                                            description="Aucune ligne ne correspond aux filtres sélectionnés." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if ($filteredTotals['count'] > 0)
                            <tfoot>
                                <tr class="border-t border-border text-sm">
                                    <td colspan="3" class="text-muted">Sous-total hors PAP</td>
                                    <td class="num tabular font-medium text-primary-700">@montant($filteredTotals['hors_pap'])</td>
                                    <td colspan="3"></td>
                                </tr>
                                <tr class="text-sm">
                                    <td colspan="3" class="text-muted">Sous-total PAP</td>
                                    <td class="num tabular font-medium text-teal-700">@montant($filteredTotals['pap'])</td>
                                    <td colspan="3"></td>
                                </tr>
                                <tr class="border-t-2 border-navy/20 bg-canvas font-bold">
                                    <td colspan="3" class="text-navy">Total affiché</td>
                                    <td class="num tabular text-navy">@montant($filteredTotals['revised'])</td>
                                    <td class="num tabular text-warning-700">@montant($filteredTotals['executed'])</td>
                                    <td class="num tabular text-success-700">@montant($filteredTotals['available'])</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </x-card>

            {{-- Détail de la ligne --}}
            <x-card title="Détail de la ligne">
                @if ($selected && $selectedBalances)
                    <div class="mb-3">
                        <x-badge :variant="$selected->pap_item_id ? 'teal' : 'primary'">
                            {{ $selected->pap_item_id ? 'Budget PAP' : 'Budget hors PAP' }}
                        </x-badge>
                    </div>
                    <dl class="space-y-4 text-sm">
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted">Code</dt>
                            <dd class="mt-0.5 font-semibold text-primary-700">{{ $selected->code }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-muted">Libellé</dt>
                            <dd class="mt-0.5 text-ink">{{ $selected->label }}</dd>
                        </div>
                        @if ($selected->papItem?->rbmNode)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted">Activité PAP</dt>
                                <dd class="mt-0.5 text-ink">{{ $selected->papItem->rbmNode->code }} — {{ $selected->papItem->rbmNode->label }}</dd>
                            </div>
                        @endif
                        @if ($selected->economicItem)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted">Nature économique</dt>
                                <dd class="mt-0.5 text-ink">{{ $selected->economicItem->account_code }} — {{ $selected->economicItem->label }}</dd>
                            </div>
                        @endif
                        @if ($selected->organizationUnit)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted">Structure</dt>
                                <dd class="mt-0.5 text-ink">{{ $selected->organizationUnit->short_label ?? $selected->organizationUnit->label }}</dd>
                            </div>
                        @endif
                        @if ($selected->fundingSource)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wide text-muted">Source de financement</dt>
                                <dd class="mt-0.5 text-ink">{{ $selected->fundingSource->code }}</dd>
                            </div>
                        @endif
                    </dl>

                    <div class="mt-5 space-y-3 border-t border-border pt-4 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-muted">Révisé</span>
                            <span class="tabular font-semibold text-ink">@montant($selectedBalances['revised'])</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-muted">Exécuté</span>
                            <span class="tabular text-warning-700">@montant($selectedBalances['executed'])</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-muted">Réservé</span>
                            <span class="tabular text-teal-700">@montant($selectedBalances['reserved'])</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-muted">Disponible</span>
                            <span class="tabular font-semibold text-success-700">@montant($selectedBalances['available'])</span>
                        </div>
                        <x-progress :value="$selectedBalances['engagement_rate']" color="warning" showValue />
                    </div>

                    <div class="mt-6 border-t border-border pt-4">
                        <h3 class="mb-3 text-sm font-semibold text-ink">Répartition du crédit révisé</h3>
                        @if ((float) $selectedBalances['revised'] > 0)
                            <x-chart type="doughnut"
                                :labels="['Exécuté', 'Réservé', 'Disponible']"
                                :datasets="[['data' => [
                                    round((float) $selectedBalances['executed'], 0),
                                    round((float) $selectedBalances['reserved'], 0),
                                    round((float) $selectedBalances['available'], 0),
                                ]]]"
                                :height="220" />
                        @else
                            <x-empty-state icon="chart" title="Aucun crédit révisé"
                                description="Cette ligne ne dispose pas de crédit révisé positif." />
                        @endif
                    </div>
                @else
                    <x-empty-state icon="eye" title="Aucune ligne sélectionnée"
                        description="Sélectionnez une ligne pour afficher son détail." />
                @endif
            </x-card>
        </div>
    @endif
</div>
