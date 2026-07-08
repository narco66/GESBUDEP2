<div>
    <x-page-header
        :title="'Tiers ' . $tp->code"
        :description="$tp->displayName()"
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Tiers', 'url' => route('referentiels.tiers')],
            ['label' => $tp->code],
        ]"
    >
        <x-slot:actions>
            <span class="mr-2"><x-badge-statut :status="$tp->status" /></span>
            @can('tiers.qualify')
                @if (in_array($tp->status, ['draft', 'incomplete', 'awaiting_completion', 'rejected']))
                    <x-button size="sm" variant="secondary" icon="paper-airplane" wire:click="submitTier">Soumettre</x-button>
                @elseif ($tp->status === 'in_verification')
                    <x-button size="sm" variant="primary" icon="check" wire:click="qualify">Qualifier</x-button>
                @endif
            @endcan
            @can('tiers.validate')
                @if (in_array($tp->status, ['qualified', 'in_verification']))
                    <x-button size="sm" variant="success" icon="check-circle" wire:click="validateTier">Valider</x-button>
                @endif
            @endcan
            @can('tiers.suspend')
                @if (in_array($tp->status, ['active', 'validated', 'qualified']))
                    <x-button size="sm" variant="ghost" icon="clock" wire:click="openReason('suspend')">Suspendre</x-button>
                @endif
            @endcan
            @can('tiers.block')
                @if (! in_array($tp->status, ['blocked', 'archived']))
                    <x-button size="sm" variant="danger-outline" icon="x-circle" wire:click="openReason('block')">Bloquer</x-button>
                @endif
            @endcan
            @can('tiers.restore')
                @if (in_array($tp->status, ['suspended', 'blocked', 'archived']))
                    <x-button size="sm" variant="secondary" icon="refresh" wire:click="openReason('restore')">Restaurer</x-button>
                @endif
            @endcan
            <x-button variant="secondary" icon="arrow-left" :href="route('referentiels.tiers')">Retour</x-button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success'))
        <div class="mb-4"><x-info-box icon="check-circle" title="Opération réussie">{{ session('success') }}</x-info-box></div>
    @endif

    @php($tabs = [
        'summary' => 'Résumé', 'contacts' => 'Contacts', 'bank' => 'Banque', 'tax' => 'Fiscalité',
        'documents' => 'Documents', 'qualification' => 'Qualification', 'risks' => 'Risques',
        'operations' => 'Opérations', 'history' => 'Historique',
    ])
    <div class="mb-4 flex flex-wrap gap-1 border-b border-border">
        @foreach ($tabs as $key => $label)
            <button wire:click="$set('tab', '{{ $key }}')"
                @class(['focus-ring -mb-px rounded-t-lg px-3 py-2 text-sm font-medium', 'border-b-2 border-primary-600 text-primary-700' => $tab === $key, 'text-muted hover:text-ink' => $tab !== $key])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    {{-- RÉSUMÉ / IDENTIFICATION --}}
    @if ($tab === 'summary')
        <x-card title="Identification" accent>
            <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 text-sm">
                <div><dt class="text-xs uppercase text-muted-soft">Code</dt><dd class="font-semibold">{{ $tp->code }}</dd></div>
                <div><dt class="text-xs uppercase text-muted-soft">Type</dt><dd>{{ \Illuminate\Support\Str::of($tp->type)->headline() }} @if ($tp->is_person)(personne physique)@endif</dd></div>
                <div><dt class="text-xs uppercase text-muted-soft">Raison sociale / Nom</dt><dd>{{ $tp->displayName() }}</dd></div>
                <div><dt class="text-xs uppercase text-muted-soft">Identifiant fiscal</dt><dd>{{ $tp->tax_id ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-muted-soft">Registre de commerce</dt><dd>{{ $tp->registration_no ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-muted-soft">Pays</dt><dd>{{ $tp->country_label ?? $tp->country_code ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-muted-soft">Courriel / Téléphone</dt><dd>{{ $tp->email ?? '—' }} · {{ $tp->phone ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-muted-soft">Niveau de risque</dt><dd><x-badge-statut :status="$tp->risk_level" /></dd></div>
                <div class="sm:col-span-2"><dt class="text-xs uppercase text-muted-soft">Catégories</dt>
                    <dd>@forelse ($tp->categories as $cat)<span class="mr-1 inline-block rounded bg-canvas px-2 py-0.5 text-xs">{{ $cat->label }}</span>@empty —@endforelse</dd></div>
            </dl>
        </x-card>
    @endif

    {{-- CONTACTS --}}
    @if ($tab === 'contacts')
        <x-card title="Contacts" accent>
            <ul class="mb-4 divide-y divide-border text-sm">
                @forelse ($tp->contacts as $c)
                    <li class="flex justify-between py-2"><span>{{ $c->name }} @if ($c->function)<span class="text-muted">— {{ $c->function }}</span>@endif @if ($c->is_primary)<span class="ml-1 text-xs text-success-700">(principal)</span>@endif</span><span class="text-muted">{{ $c->email ?? $c->phone ?? '' }}</span></li>
                @empty
                    <li class="py-2 text-muted">Aucun contact.</li>
                @endforelse
            </ul>
            @can('tiers.update')
                <div class="grid gap-2 sm:grid-cols-4">
                    <x-form.input placeholder="Nom" name="contact_name" wire:model="contact_name" />
                    <x-form.input placeholder="Fonction" name="contact_function" wire:model="contact_function" />
                    <x-form.input placeholder="Courriel" name="contact_email" wire:model="contact_email" />
                    <x-button icon="plus" wire:click="addContact">Ajouter</x-button>
                </div>
            @endcan
        </x-card>
    @endif

    {{-- BANQUE --}}
    @if ($tab === 'bank')
        <x-card title="Coordonnées bancaires" accent>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-border">
                    @forelse ($tp->bankAccounts as $acc)
                        <tr>
                            <td class="py-2">{{ $acc->bank_name ?? '—' }}</td>
                            <td class="py-2 font-mono">{{ $acc->maskedAccount() }}</td>
                            <td class="py-2"><x-badge-statut :status="$acc->status" /></td>
                            <td class="py-2 text-right">
                                @if (! $acc->isValidated())
                                    @can('tiers.bank-account.validate')
                                        <x-button size="sm" variant="success" wire:click="validateBankAccount('{{ $acc->id }}')">Valider</x-button>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="py-2 text-muted" colspan="4">Aucun compte bancaire.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @can('tiers.bank-account.create')
                <div class="mt-4 grid gap-2 sm:grid-cols-3">
                    <x-form.input placeholder="Banque" name="bank_name" wire:model="bank_name" />
                    <x-form.input placeholder="IBAN / N° de compte" name="iban_or_account" wire:model="iban_or_account" />
                    <x-button icon="plus" wire:click="addBankAccount">Ajouter</x-button>
                </div>
            @endcan
        </x-card>
    @endif

    {{-- FISCALITÉ --}}
    @if ($tab === 'tax')
        <x-card title="Profil fiscal & social" accent>
            @if ($tp->taxProfile)
                <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 text-sm">
                    <div><dt class="text-xs uppercase text-muted-soft">Régime fiscal</dt><dd>{{ $tp->taxProfile->tax_regime ?? '—' }}</dd></div>
                    <div><dt class="text-xs uppercase text-muted-soft">Assujetti</dt><dd>{{ $tp->taxProfile->is_taxable ? 'Oui' : 'Non' }}</dd></div>
                    <div><dt class="text-xs uppercase text-muted-soft">Retenues applicables</dt><dd>{{ implode(', ', $tp->taxProfile->withholding_codes ?? []) ?: '—' }}</dd></div>
                    <div><dt class="text-xs uppercase text-muted-soft">Exonération jusqu'au</dt><dd>{{ optional($tp->taxProfile->exemption_until)->format('d/m/Y') ?? '—' }}</dd></div>
                </dl>
            @else
                <p class="text-sm text-muted">Aucun profil fiscal renseigné.</p>
            @endif
        </x-card>
    @endif

    {{-- DOCUMENTS --}}
    @if ($tab === 'documents')
        <x-card title="Documents" accent>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-border">
                    @forelse ($tp->documents as $doc)
                        <tr>
                            <td class="py-2">{{ \Illuminate\Support\Str::of($doc->doc_type)->headline() }} @if ($doc->number)<span class="text-muted">n° {{ $doc->number }}</span>@endif</td>
                            <td class="py-2 text-muted">{{ optional($doc->expiry_date)->format('d/m/Y') ?? 'sans terme' }}</td>
                            <td class="py-2"><x-badge-statut :status="$doc->status" /></td>
                        </tr>
                    @empty
                        <tr><td class="py-2 text-muted" colspan="3">Aucune pièce.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </x-card>
    @endif

    {{-- QUALIFICATION --}}
    @if ($tab === 'qualification')
        <div class="grid gap-4 lg:grid-cols-2">
            <x-card title="Contrôles de qualification" accent>
                <ul class="space-y-2 text-sm">
                    @foreach ($checks as $check)
                        <li class="flex items-center gap-2">
                            <x-icon :name="$check['ok'] ? 'check-circle' : 'x-circle'" @class(['h-4 w-4 shrink-0', 'text-success-600' => $check['ok'], 'text-danger-500' => ! $check['ok']]) />
                            {{ $check['label'] }}
                        </li>
                    @endforeach
                </ul>
            </x-card>
            <x-card title="Doublons potentiels" accent>
                @forelse ($duplicates as $d)
                    <div class="flex items-center justify-between border-b border-border py-2 text-sm">
                        <span>{{ $d['third_party']->code }} — {{ $d['third_party']->displayName() }}</span>
                        <span class="text-xs text-warning-600">{{ implode(', ', $d['reasons']) }}</span>
                    </div>
                @empty
                    <p class="text-sm text-success-700">Aucun doublon potentiel détecté.</p>
                @endforelse
            </x-card>
        </div>
    @endif

    {{-- RISQUES --}}
    @if ($tab === 'risks')
        <x-card title="Risques & blocages" accent>
            <p class="mb-3 text-sm">Niveau courant : <x-badge-statut :status="$tp->risk_level" /> @if ($currentRisk)<span class="text-muted">— {{ $currentRisk->reason }}</span>@endif</p>
            <ul class="mb-4 divide-y divide-border text-sm">
                @forelse ($tp->blocks as $b)
                    <li class="flex justify-between py-2"><span>Blocage {{ $b->block_type }} — {{ $b->reason }} @if ($b->authority)({{ $b->authority }})@endif</span><x-badge-statut :status="$b->status" /></li>
                @empty
                    <li class="py-2 text-muted">Aucun blocage.</li>
                @endforelse
            </ul>
            @can('tiers.risk.manage')
                <div class="grid gap-2 sm:grid-cols-3">
                    <x-form.select name="risk_level" wire:model="risk_level">
                        <option value="low">Faible</option>
                        <option value="medium">Moyen</option>
                        <option value="high">Élevé</option>
                        <option value="critical">Critique</option>
                    </x-form.select>
                    <x-form.input placeholder="Motif" name="risk_reason" wire:model="risk_reason" />
                    <x-button icon="check" wire:click="assessRisk">Évaluer</x-button>
                </div>
            @endcan
        </x-card>
    @endif

    {{-- OPÉRATIONS --}}
    @if ($tab === 'operations')
        <x-card title="Opérations de la chaîne" accent>
            <div class="grid gap-4 sm:grid-cols-4 text-center">
                <div><p class="text-2xl font-bold">{{ \App\Models\Commitment::where('third_party_id', $tp->id)->count() }}</p><p class="text-xs text-muted">Engagements</p></div>
                <div><p class="text-2xl font-bold">{{ \App\Models\Contract::where('third_party_id', $tp->id)->count() }}</p><p class="text-xs text-muted">Contrats</p></div>
                <div><p class="text-2xl font-bold">{{ \App\Models\PaymentOrder::where('third_party_id', $tp->id)->count() }}</p><p class="text-xs text-muted">Ordonnancements</p></div>
                <div><p class="text-2xl font-bold">{{ \App\Models\SupplierInvoice::where('third_party_id', $tp->id)->count() }}</p><p class="text-xs text-muted">Factures</p></div>
            </div>
        </x-card>
    @endif

    {{-- HISTORIQUE --}}
    @if ($tab === 'history')
        <x-card title="Historique" accent>
            <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-2 text-sm">
                <div><dt class="text-xs uppercase text-muted-soft">Créé le</dt><dd>{{ optional($tp->created_at)->format('d/m/Y H:i') }}</dd></div>
                <div><dt class="text-xs uppercase text-muted-soft">Validé le</dt><dd>{{ optional($tp->validated_at)->format('d/m/Y H:i') ?? '—' }}</dd></div>
                <div><dt class="text-xs uppercase text-muted-soft">Version</dt><dd>{{ $tp->version }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs uppercase text-muted-soft">Notes</dt><dd>{{ $tp->notes ?? '—' }}</dd></div>
            </dl>
        </x-card>
    @endif

    <x-modal :feedback="$modalFeedback ?? null" :show="$showReasonModal" close="$set('showReasonModal', false)"
        :title="['suspend' => 'Suspendre le tiers', 'block' => 'Bloquer le tiers', 'reject' => 'Rejeter le tiers', 'restore' => 'Restaurer le tiers'][$reasonAction] ?? 'Motif'" size="md">
        <x-form.textarea label="Motif" name="reasonText" rows="4" required wire:model="reasonText" placeholder="Motif obligatoire (min. 3 caractères)" />
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showReasonModal', false)">Annuler</x-button>
            <x-button variant="primary" wire:click="confirmReason" icon="check">Confirmer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
