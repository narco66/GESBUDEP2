@php
    use App\Support\Format;

    $meta = $data['meta'] ?? [];
    $totals = is_array($meta['totals'] ?? null) ? $meta['totals'] : null;

    // Domaine du rapport (catégorie) → libellé + variante de badge.
    $domains = [
        'budget' => ['Budget', 'primary'],
        'executive' => ['Exécutif', 'violet'],
        'depense' => ['Dépense', 'teal'],
        'analytics' => ['Analytique (BI)', 'info'],
    ];
    [$domainLabel, $domainVariant] = $domains[$report->category()] ?? [ucfirst($report->category()), 'neutral'];

    $periode = $exercise
        ? Format::dateFr($exercise->start_date).' – '.Format::dateFr($exercise->end_date)
        : '—';
    $editedAt = isset($meta['generated_at'])
        ? Format::dateHeureFr($meta['generated_at'])
        : Format::dateHeureFr(now());
    $exerciceLabel = $exercise?->fiscal_year ?? '—';

    $taux = $totals && ($totals['revised'] ?? 0) > 0
        ? round(((float) ($totals['paid'] ?? 0) / (float) $totals['revised']) * 100, 1)
        : 0;
@endphp

<div>
    <x-page-header
        :title="$report->title()"
        :description="$report->description()"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Reporting & États', 'url' => route('reporting.index')],
            ['label' => 'Catalogue', 'url' => route('reporting.index')],
            ['label' => 'Aperçu'],
        ]"
    >
        <x-slot:actions>
            <x-badge :variant="$domainVariant" dot>{{ $domainLabel }}</x-badge>
            <x-button variant="secondary" icon="arrow-left" :href="route('reporting.index')">Retour</x-button>
            @can('reports.export')
                <x-button variant="navy" icon="download" :href="route('reporting.export.pdf', $report->code())">Télécharger (PDF)</x-button>
            @endcan
            <x-button variant="secondary" icon="calendar" :href="route('reporting.schedule', $report->code())">Programmer</x-button>
        </x-slot:actions>
    </x-page-header>

    @unless ($exercise)
        <x-alert variant="warning" title="Aucun exercice courant">
            Sélectionnez un exercice budgétaire pour générer l'aperçu de ce rapport.
        </x-alert>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Zone document --}}
            <div class="lg:col-span-2">
                <x-card :padding="true">
                    <x-report.header
                        :title="$report->title()"
                        :subtitle="'Exercice ' . $exerciceLabel . ' — Période du ' . $periode"
                        :meta="[
                            'Code rapport' => $report->code(),
                            'Date d\'édition' => $editedAt,
                            'Devise' => Format::devise(),
                        ]"
                    />

                    <div class="mt-4">
                        <x-report.filters-bar :filters="[
                            'Exercice' => $exerciceLabel,
                            'Période' => $periode,
                            'Devise' => Format::devise(),
                        ]" />
                    </div>

                    {{-- KPIs — uniquement si le rapport fournit des totaux consolidés --}}
                    @if ($totals)
                        <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <x-kpi-tile label="Total budget révisé" :value="Format::montant($totals['revised'] ?? 0)" icon="wallet" color="success" />
                            <x-kpi-tile label="Total engagé" :value="Format::montant($totals['engaged'] ?? 0)" icon="briefcase" color="primary" />
                            <x-kpi-tile label="Total payé" :value="Format::montant($totals['paid'] ?? 0)" icon="bank" color="teal" />
                            <x-kpi-tile label="Taux d'exécution" :value="Format::percent($taux, 1)" icon="chart" color="warning" />
                        </div>
                    @endif

                    {{-- Tableau de données générique (headers/rows fournis par le rapport) --}}
                    <div class="mt-6 overflow-x-auto">
                        <table class="gb-table gb-table--navy">
                            <thead>
                                <tr>
                                    @foreach ($data['headers'] as $i => $h)
                                        <th @class(['num' => $i > 0])>{{ $h }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($data['rows'] as $row)
                                    <tr>
                                        @foreach ($row as $i => $cell)
                                            <td @class(['num' => $i > 0 && is_numeric($cell)])>
                                                {{ $i > 0 && is_numeric($cell) ? Format::money($cell) : $cell }}
                                            </td>
                                        @endforeach
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ max(1, count($data['headers'])) }}">
                                            <x-empty-state icon="document" title="Aucune donnée"
                                                description="Ce rapport ne comporte aucune ligne pour l'exercice courant." />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <x-report.footer
                        :generated-by="auth()->user()?->name"
                        :printed-at="$editedAt" />
                </x-card>
            </div>

            {{-- Rail droit --}}
            <div class="space-y-6">
                <x-card title="Informations du rapport" accent>
                    <dl class="divide-y divide-border text-sm">
                        <div class="flex items-center justify-between gap-3 py-2">
                            <dt class="text-muted">Code</dt>
                            <dd class="font-semibold text-primary-700">{{ $report->code() }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2">
                            <dt class="text-muted">Domaine</dt>
                            <dd><x-badge :variant="$domainVariant">{{ $domainLabel }}</x-badge></dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2">
                            <dt class="text-muted">Exercice</dt>
                            <dd class="font-medium text-ink">{{ $exerciceLabel }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3 py-2">
                            <dt class="shrink-0 text-muted">Période</dt>
                            <dd class="text-right font-medium text-ink">{{ $periode }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2">
                            <dt class="text-muted">Devise</dt>
                            <dd class="font-medium text-ink">{{ Format::devise() }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-3 py-2">
                            <dt class="shrink-0 text-muted">Édité le</dt>
                            <dd class="text-right font-medium text-ink">{{ $editedAt }}</dd>
                        </div>
                    </dl>
                </x-card>

                <x-card title="Actions" accent>
                    <div class="flex flex-col gap-2">
                        @can('reports.export')
                            <x-button variant="navy" icon="download" class="w-full" :href="route('reporting.export.pdf', $report->code())">Télécharger (PDF)</x-button>
                            <x-button variant="secondary" icon="document" class="w-full" :href="route('reporting.export.csv', $report->code())">Exporter (CSV)</x-button>
                        @endcan
                        <x-button variant="secondary" icon="calendar" class="w-full" :href="route('reporting.schedule', $report->code())">Programmer l'envoi</x-button>
                        <x-button variant="ghost" icon="arrow-left" class="w-full" :href="route('reporting.index')">Retour au catalogue</x-button>
                    </div>
                </x-card>
            </div>
        </div>
    @endunless
</div>
