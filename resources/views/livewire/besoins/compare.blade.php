<div>
    <x-page-header
        :title="'Comparaison — ' . $need->reference"
        :description="$need->subject"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Expressions de besoins', 'url' => route('depense.besoins')],
            ['label' => $need->reference, 'url' => route('depense.besoins.show', $need)],
            ['label' => 'Comparaison'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.besoins.show', $need)">Retour</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card :padding="true" class="mb-4">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-form.select label="Version source" name="fromNo" wire:model.live="fromNo">
                    @foreach ($versions as $v)
                        <option value="{{ $v->version_no }}">{{ $v->version_label }} — {{ $v->snapshot_status }}</option>
                    @endforeach
                </x-form.select>
                @if ($from)
                    <a href="{{ route('depense.besoins.version-pdf', ['need' => $need, 'version' => $from->version_no]) }}" class="mt-1 inline-block text-xs text-primary-700 hover:underline">Fiche PDF {{ $from->version_label }}</a>
                @endif
            </div>
            <div>
                <x-form.select label="Version cible" name="toNo" wire:model.live="toNo">
                    @foreach ($versions as $v)
                        <option value="{{ $v->version_no }}">{{ $v->version_label }} — {{ $v->snapshot_status }}</option>
                    @endforeach
                </x-form.select>
                @if ($to)
                    <a href="{{ route('depense.besoins.version-pdf', ['need' => $need, 'version' => $to->version_no]) }}" class="mt-1 inline-block text-xs text-primary-700 hover:underline">Fiche PDF {{ $to->version_label }}</a>
                @endif
            </div>
        </div>
    </x-card>

    @if (! $diff)
        <x-card><x-empty-state icon="document" title="Aucune version à comparer" description="Ce besoin ne comporte pas encore d'historique de versions." /></x-card>
    @else
        <div class="mb-4 grid gap-4 sm:grid-cols-3">
            <x-stat-card label="Montant source" :value="\App\Support\Format::montant($diff['amount_before'])" color="neutral" icon="calculator" />
            <x-stat-card label="Montant cible" :value="\App\Support\Format::montant($diff['amount_after'])" color="primary" icon="calculator" />
            <x-stat-card label="Écart" :value="\App\Support\Format::montant($diff['amount_delta'])" :color="$diff['amount_delta'] < 0 ? 'danger' : ($diff['amount_delta'] > 0 ? 'success' : 'neutral')" icon="scale" />
        </div>

        <x-card title="Champs modifiés" accent class="mb-4">
            @forelse ($diff['header'] as $change)
                <div class="grid grid-cols-3 gap-2 border-b border-border py-2 text-sm">
                    <span class="font-medium">{{ $change['label'] }}</span>
                    <span class="text-danger-700 line-through">{{ $change['old'] ?: '—' }}</span>
                    <span class="text-success-700">{{ $change['new'] ?: '—' }}</span>
                </div>
            @empty
                <p class="text-sm text-muted">Aucun champ d'en-tête modifié.</p>
            @endforelse
        </x-card>

        <x-card title="Lignes" accent>
            <div class="space-y-3 text-sm">
                <div>
                    <p class="text-xs font-semibold uppercase text-success-700">Ajoutées ({{ count($diff['lines']['added']) }})</p>
                    @foreach ($diff['lines']['added'] as $l)
                        <p class="text-muted">+ {{ $l->description }} — {{ (float) $l->quantity }} × @money($l->unit_price)</p>
                    @endforeach
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase text-warning-700">Modifiées ({{ count($diff['lines']['modified']) }})</p>
                    @foreach ($diff['lines']['modified'] as $l)
                        <p class="text-muted">~ {{ $l['new']->description }} : {{ (float) $l['old']->quantity }}×@money($l['old']->unit_price) → {{ (float) $l['new']->quantity }}×@money($l['new']->unit_price)</p>
                    @endforeach
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase text-danger-700">Supprimées ({{ count($diff['lines']['removed']) }})</p>
                    @foreach ($diff['lines']['removed'] as $l)
                        <p class="text-muted">− {{ $l->description }}</p>
                    @endforeach
                </div>
            </div>
        </x-card>
    @endif
</div>
