<div>
    @php
        $domaines = [
            'budget' => ['Budget', 'primary'],
            'depense' => ['Chaîne de la dépense', 'teal'],
            'executive' => ['Exécutif', 'violet'],
            'analytics' => ['Analytique (BI)', 'amber'],
        ];
        [$domLabel, $domVariant] = $domaines[$report->category()] ?? [\Illuminate\Support\Str::headline($report->category()), 'neutral'];
    @endphp

    <x-page-header
        title="Programmer un rapport"
        :description="$report->code().' — '.$report->title()"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Reporting & États', 'url' => route('reporting.index')],
            ['label' => 'Catalogue des rapports', 'url' => route('reporting.index')],
            ['label' => 'Programmer'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow-left" :href="route('reporting.index')">Retour à la liste</x-button>
            <x-button variant="primary" icon="calendar" wire:click="save" wire:loading.attr="disabled">Enregistrer la programmation</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        {{-- Formulaire --}}
        <div class="min-w-0 xl:col-span-2">
            <x-card>
                <div class="space-y-8">
                    {{-- 1. Informations du rapport (lecture seule) --}}
                    <x-form.section title="1. Informations du rapport"
                        description="Rapport ciblé par cette programmation." :cols="1">
                        <div class="rounded-lg border border-border bg-canvas-subtle p-4">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold text-primary-700">{{ $report->code() }}</span>
                                <x-badge :variant="$domVariant">{{ $domLabel }}</x-badge>
                            </div>
                            <p class="mt-1.5 font-medium text-ink">{{ $report->title() }}</p>
                            <p class="mt-0.5 text-sm text-muted">{{ $report->description() }}</p>
                        </div>
                    </x-form.section>

                    <div class="border-t border-border"></div>

                    {{-- 2. Paramètres --}}
                    <x-form.section title="2. Paramètres" description="Format du fichier généré." :cols="1">
                        <x-form.radio-group label="Format d'export" name="format" wire:model="format"
                            :options="['pdf' => 'PDF', 'csv' => 'CSV']" />
                    </x-form.section>

                    <div class="border-t border-border"></div>

                    {{-- 3. Planification --}}
                    <x-form.section title="3. Planification" description="Fréquence de génération automatique." :cols="1">
                        <x-form.select label="Fréquence" name="frequency" required wire:model="frequency">
                            <option value="daily">Quotidienne</option>
                            <option value="weekly">Hebdomadaire</option>
                            <option value="monthly">Mensuelle</option>
                            <option value="quarterly">Trimestrielle</option>
                        </x-form.select>
                        <x-info-box icon="clock" title="Prochaine exécution">
                            La date de première exécution est déterminée automatiquement à l'enregistrement, sur l'exercice courant.
                        </x-info-box>
                    </x-form.section>
                </div>
            </x-card>

            <x-info-box class="mt-6" title="À savoir">
                La programmation est activée dès son enregistrement. Vous pourrez la suspendre ou la supprimer depuis le catalogue des rapports.
            </x-info-box>
        </div>

        {{-- Encart latéral --}}
        <div class="min-w-0 space-y-6">
            <x-card title="Informations" accent>
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted">Code</dt>
                        <dd class="mt-0.5 font-semibold text-primary-700">{{ $report->code() }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted">Intitulé</dt>
                        <dd class="mt-0.5 text-ink">{{ $report->title() }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-muted">Domaine</dt>
                        <dd class="mt-1"><x-badge :variant="$domVariant">{{ $domLabel }}</x-badge></dd>
                    </div>
                </dl>
            </x-card>

            <x-card title="Aide" accent>
                <ul class="space-y-3 text-sm text-muted">
                    <li class="flex items-start gap-2">
                        <x-icon name="calendar" class="mt-0.5 h-4 w-4 shrink-0 text-primary-600" />
                        <span>Choisissez la <span class="font-medium text-ink">fréquence</span> à laquelle le rapport sera régénéré.</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <x-icon name="download" class="mt-0.5 h-4 w-4 shrink-0 text-primary-600" />
                        <span>Le <span class="font-medium text-ink">format</span> détermine le type de fichier produit (PDF ou CSV).</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-primary-600" />
                        <span>Cliquez sur <span class="font-medium text-ink">Enregistrer la programmation</span> pour l'activer.</span>
                    </li>
                </ul>
            </x-card>
        </div>
    </div>
</div>
