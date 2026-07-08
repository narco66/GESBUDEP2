<div>
    <x-page-header
        title="Catalogue des rapports"
        description="Consultez, prévisualisez et exportez les rapports budgétaires, de dépense et exécutifs de la CEEAC."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Reporting & États', 'url' => route('reporting.index')],
            ['label' => 'Catalogue des rapports'],
        ]"
    />

    @php
        // Libellé + variante de badge par domaine (dérivé de report->category()).
        $domaines = [
            'budget' => ['Budget', 'primary'],
            'depense' => ['Chaîne de la dépense', 'teal'],
            'executive' => ['Exécutif', 'violet'],
            'analytics' => ['Analytique (BI)', 'amber'],
        ];
        // Dernière génération réelle par code de rapport (exercice courant).
        $lastRunByCode = $recentRuns->sortByDesc('generated_at')->keyBy('report_code');
    @endphp

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        {{-- Colonne principale : onglets + table --}}
        <div class="min-w-0 xl:col-span-2">
            <x-tabs class="mb-4">
                <x-tab :active="$categoryFilter === ''" wire:click="$set('categoryFilter', '')" icon="folder">Tous</x-tab>
                <x-tab :active="$categoryFilter === 'budget'" wire:click="$set('categoryFilter', 'budget')">Budget</x-tab>
                <x-tab :active="$categoryFilter === 'depense'" wire:click="$set('categoryFilter', 'depense')">Chaîne de la dépense</x-tab>
                <x-tab :active="$categoryFilter === 'executive'" wire:click="$set('categoryFilter', 'executive')">Exécutif</x-tab>
                <x-tab :active="$categoryFilter === 'analytics'" wire:click="$set('categoryFilter', 'analytics')">Analytique (BI)</x-tab>
            </x-tabs>

            <x-card :padding="false">
                <div class="overflow-x-auto">
                    <table class="gb-table">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Intitulé</th>
                                <th>Domaine</th>
                                <th>Formats</th>
                                <th>Dernière génération</th>
                                <th class="num">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($reports as $report)
                                @php
                                    [$domLabel, $domVariant] = $domaines[$report->category()] ?? [\Illuminate\Support\Str::headline($report->category()), 'neutral'];
                                    $lastRun = $lastRunByCode->get($report->code());
                                @endphp
                                <tr wire:key="rpt-{{ $report->code() }}">
                                    <td class="whitespace-nowrap font-semibold text-primary-700">{{ $report->code() }}</td>
                                    <td class="max-w-sm">
                                        <p class="font-medium text-ink">{{ $report->title() }}</p>
                                        <p class="mt-0.5 text-xs text-muted">{{ $report->description() }}</p>
                                    </td>
                                    <td><x-badge :variant="$domVariant">{{ $domLabel }}</x-badge></td>
                                    <td>
                                        <div class="flex flex-wrap items-center gap-1">
                                            <x-badge-type type="PDF" />
                                            <x-badge-type type="CSV" />
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap text-muted">
                                        @if ($lastRun && $lastRun->generated_at)
                                            @dateFr($lastRun->generated_at)
                                        @else
                                            <span class="text-muted-soft">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="flex items-center justify-end gap-1">
                                            <a href="{{ route('reporting.preview', $report->code()) }}"
                                               class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                                               aria-label="Aperçu de {{ $report->title() }}">
                                                <x-icon name="eye" class="h-4 w-4" />
                                            </a>
                                            @can('reports.export')
                                                <a href="{{ route('reporting.export.pdf', $report->code()) }}"
                                                   class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                                                   aria-label="Exporter {{ $report->title() }} en PDF">
                                                    <x-icon name="download" class="h-4 w-4" />
                                                </a>
                                                <a href="{{ route('reporting.export.csv', $report->code()) }}"
                                                   class="focus-ring rounded-lg border border-border px-2 py-1.5 text-[11px] font-semibold uppercase text-muted hover:bg-canvas hover:text-primary-700"
                                                   aria-label="Exporter {{ $report->title() }} en CSV">
                                                    CSV
                                                </a>
                                            @endcan
                                            @can('reports.schedule')
                                                <a href="{{ route('reporting.schedule', $report->code()) }}"
                                                   class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700"
                                                   aria-label="Programmer {{ $report->title() }}">
                                                    <x-icon name="calendar" class="h-4 w-4" />
                                                </a>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="p-0!">
                                        <x-empty-state icon="document" title="Aucun rapport disponible"
                                            description="Aucun rapport ne correspond à ce domaine ou à vos autorisations. Sélectionnez un autre domaine." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>

        {{-- Rail droit : dernières générations + formats disponibles --}}
        <div class="min-w-0 space-y-6">
            <x-card title="Dernières générations" accent :padding="false">
                @if ($recentRuns->isNotEmpty())
                    <ul class="divide-y divide-border">
                        @foreach ($recentRuns as $run)
                            <li wire:key="run-{{ $run->id }}" class="flex items-center justify-between gap-3 px-5 py-3">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold text-primary-700">{{ $run->report_code }}</p>
                                    <p class="mt-0.5 text-xs text-muted">@dateFr($run->generated_at)</p>
                                </div>
                                <x-badge-type :type="$run->format" />
                            </li>
                        @endforeach
                    </ul>
                @else
                    <x-empty-state icon="clock" title="Aucune génération récente"
                        description="Les rapports générés sur l'exercice courant apparaîtront ici." />
                @endif
            </x-card>

            <x-card title="Formats disponibles" accent>
                <p class="text-sm text-muted">Chaque rapport du catalogue peut être exporté dans les formats suivants :</p>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <x-badge-type type="PDF" />
                    <x-badge-type type="CSV" />
                </div>
                <x-info-box class="mt-4" icon="calendar" title="Programmation">
                    Programmez la génération automatique et récurrente d'un rapport depuis la colonne Actions.
                </x-info-box>
            </x-card>
        </div>
    </div>
</div>
