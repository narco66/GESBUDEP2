<div>
    <x-page-header
        :title="'Analyse d\'impact — ' . $need->reference"
        :description="$need->subject"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Expressions de besoins', 'url' => route('depense.besoins')],
            ['label' => $need->reference, 'url' => route('depense.besoins.show', $need)],
            ['label' => 'Analyse d\'impact'],
        ]"
    >
        <x-slot:actions>
            @can('reduce', $need)
                <x-button variant="secondary" icon="arrow-down" wire:click="openReduceModal">Réduire</x-button>
            @endcan
            @can('createSupplement', $need)
                <x-button variant="secondary" icon="plus" wire:click="openSupplementModal">Complément</x-button>
            @endcan
            @can('cancel', $need)
                <x-button variant="danger-outline" icon="x-circle" wire:click="openCancelModal">Annuler le besoin</x-button>
            @endcan
            <x-button variant="secondary" icon="arrow-left" :href="route('depense.besoins.show', $need)">Retour</x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4"><x-info-box icon="check-circle" title="Opération">{{ session('success') }}</x-info-box></div>
    @endif

    {{-- Réduction --}}
    <x-modal :feedback="$modalFeedback ?? null" :show="$showReduceModal" close="$set('showReduceModal', false)" title="Réduire le montant du besoin" size="md">
        <div class="space-y-4">
            <p class="text-sm text-muted">Montant réductible maximal : <strong>@money($analysis['reducible'])</strong>. La réduction ne peut pas descendre sous le montant déjà engagé (@money($analysis['committed'])).</p>
            <x-form.input type="number" step="0.01" label="Nouveau montant validé" name="reduceAmount" wire:model="reduceAmount" />
            <x-form.textarea label="Motif" name="reduceReason" rows="3" required wire:model="reduceReason" />
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showReduceModal', false)">Annuler</x-button>
            <x-button variant="primary" icon="check" wire:click="reduce">Réduire</x-button>
        </x-slot:footer>
    </x-modal>

    {{-- Annulation --}}
    <x-modal :feedback="$modalFeedback ?? null" :show="$showCancelModal" close="$set('showCancelModal', false)" title="Annuler le besoin" size="md">
        <div class="space-y-3">
            <p class="text-sm text-muted">L'annulation est bloquée si le besoin est lié à un engagement, une liquidation, un ordonnancement ou un paiement (traiter les impacts d'abord).</p>
            <x-form.textarea label="Motif d'annulation" name="cancelReason" rows="3" required wire:model="cancelReason" />
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showCancelModal', false)">Fermer</x-button>
            <x-button variant="danger" icon="x-circle" wire:click="cancelNeed">Confirmer l'annulation</x-button>
        </x-slot:footer>
    </x-modal>

    {{-- Expression complémentaire --}}
    <x-modal :feedback="$modalFeedback ?? null" :show="$showSupplementModal" close="$set('showSupplementModal', false)" title="Créer une expression complémentaire" size="lg">
        <div class="space-y-4">
            <p class="text-sm text-muted">Le complément est une nouvelle expression liée à {{ $need->reference }} ; la version validée initiale n'est pas modifiée.</p>
            <x-form.textarea label="Justification du complément" name="supplementReason" rows="2" required wire:model="supplementReason" />
            <div>
                <p class="mb-1 text-[13px] font-medium text-muted">Lignes du complément</p>
                <table class="gb-table">
                    <thead><tr><th>Désignation</th><th class="num">Quantité</th><th class="num">Coût unitaire</th></tr></thead>
                    <tbody>
                        @foreach ($supplementLines as $i => $line)
                            <tr wire:key="sl-{{ $i }}">
                                <td><x-form.input name="supplementLines.{{ $i }}.description" wire:model="supplementLines.{{ $i }}.description" /></td>
                                <td class="num"><x-form.input type="number" step="0.01" name="supplementLines.{{ $i }}.quantity" wire:model="supplementLines.{{ $i }}.quantity" /></td>
                                <td class="num"><x-form.input type="number" step="0.01" name="supplementLines.{{ $i }}.unit_price" wire:model="supplementLines.{{ $i }}.unit_price" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <x-button size="sm" variant="ghost" icon="plus" wire:click="addSupplementLine" class="mt-2">Ajouter une ligne</x-button>
            </div>
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showSupplementModal', false)">Annuler</x-button>
            <x-button variant="primary" icon="check" wire:click="createSupplement">Créer le complément</x-button>
        </x-slot:footer>
    </x-modal>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-stat-card label="Montant validé" :value="\App\Support\Format::montant($analysis['reference_amount'])" color="primary" icon="calculator" />
        <x-stat-card label="Engagé" :value="\App\Support\Format::montant($analysis['committed'])" color="info" icon="lock-closed" />
        <x-stat-card label="Liquidé" :value="\App\Support\Format::montant($analysis['liquidated'])" color="teal" icon="calculator" />
        <x-stat-card label="Ordonnancé" :value="\App\Support\Format::montant($analysis['ordered'])" color="amber" icon="document-check" />
        <x-stat-card label="Payé" :value="\App\Support\Format::montant($analysis['paid'])" color="success" icon="banknotes" />
    </div>

    <x-card title="Marge de modification" accent class="mb-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-xs uppercase tracking-wide text-muted-soft">Montant réductible (validé − engagé)</p>
                <p class="text-2xl font-bold text-primary-700">@money($analysis['reducible'])</p>
            </div>
            <div class="max-w-xl rounded-lg border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800">
                <x-icon name="information-circle" class="mr-1 inline h-4 w-4" />
                <strong>Procédure recommandée :</strong> {{ $analysis['procedure'] }}
            </div>
        </div>
    </x-card>

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card title="Modifications autorisées" accent>
            <ul class="space-y-2 text-sm">
                @foreach ($analysis['allowed'] as $item)
                    <li class="flex items-center gap-2">
                        <x-icon name="check-circle" class="h-4 w-4 shrink-0 text-success-600" /> {{ $item }}
                    </li>
                @endforeach
            </ul>
        </x-card>

        <x-card title="Modifications interdites" accent>
            @forelse ($analysis['forbidden'] as $item)
                <div class="border-b border-border py-2 text-sm">
                    <p class="flex items-center gap-2 font-medium text-danger-700">
                        <x-icon name="x-circle" class="h-4 w-4 shrink-0" /> {{ $item['item'] }}
                    </p>
                    <p class="ml-6 text-xs text-muted">{{ $item['reason'] }}</p>
                </div>
            @empty
                <p class="text-sm text-success-700">Aucune restriction : le besoin n'a pas encore d'engagement aval.</p>
            @endforelse
        </x-card>
    </div>
</div>
