<div>
    <x-page-header
        title="Habilitations CEEAC"
        description="Rôles hiérarchiques, filières, incompatibilités et plafonds d'autorisation de la chaîne de la dépense."
        :breadcrumbs="[
            ['label' => 'Accueil', 'url' => route('dashboard')],
            ['label' => 'Administration'],
            ['label' => 'Habilitations'],
        ]"
    >
        <x-slot:actions>
            <x-button variant="secondary" icon="key" :href="route('administration.access-simulator')">Simulateur d'accès</x-button>
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-stat-card label="Rôles CEEAC" :value="$stats['roles']" color="primary" icon="users" />
        <x-stat-card label="Incompatibilités (filières)" :value="$stats['incompatibilities']" color="danger" icon="exclamation" />
        <x-stat-card label="Plafonds d'autorisation" :value="$stats['limits']" color="violet" icon="currency" />
        <x-stat-card label="Délégations actives" :value="$stats['delegations']" color="teal" icon="paper-airplane" />
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            <x-card title="Rôles hiérarchiques & filières" :padding="false">
                <x-table :heads="[
                    'Code', 'Rôle', 'Filière', ['label' => 'Grade', 'num' => true], ['label' => 'Permissions', 'num' => true], 'Issu de',
                ]">
                    @foreach ($profiles as $profile)
                        <tr class="cursor-pointer hover:bg-canvas @if ($selected && $selected->id === $profile->id) bg-primary-50 @endif"
                            wire:click="selectRole('{{ $profile->id }}')">
                            <td class="font-mono text-xs">{{ $profile->code }}</td>
                            <td class="font-medium">{{ $profile->role?->name ?? '—' }}</td>
                            <td><x-badge variant="neutral">{{ $categoryLabel($profile->category) }}</x-badge></td>
                            <td class="num">{{ $profile->grade_level }}</td>
                            <td class="num">{{ $profile->role?->permissions->count() ?? 0 }}</td>
                            <td class="text-xs text-muted">{{ implode(', ', (array) ($profile->mapped_from ?? [])) ?: '—' }}</td>
                        </tr>
                    @endforeach
                </x-table>
            </x-card>
        </div>

        <div>
            @if ($selected)
                <x-card :title="'Permissions — '.($selected->role?->name ?? $selected->code)">
                    <p class="mb-3 text-xs text-muted">
                        Filière {{ $categoryLabel($selected->category) }} · grade {{ $selected->grade_level }}
                        @if ($selected->default_org_code) · périmètre par défaut {{ $selected->default_org_code }} @endif
                    </p>
                    @php $perms = $selected->role?->permissions->pluck('name')->sort()->values() ?? collect(); @endphp
                    @if ($perms->isEmpty())
                        <x-empty-state title="Aucune permission" description="Ce rôle ne porte aucune permission." icon="key" />
                    @else
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($perms as $perm)
                                <span class="rounded bg-canvas px-2 py-0.5 font-mono text-[11px] text-muted">{{ $perm }}</span>
                            @endforeach
                        </div>
                    @endif
                </x-card>
            @else
                <x-card title="Détail d'un rôle">
                    <x-empty-state title="Sélectionnez un rôle" description="Cliquez sur une ligne pour afficher ses permissions." icon="eye" />
                </x-card>
            @endif
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-card title="Matrice des incompatibilités (séparation des fonctions)" :padding="false">
            <x-table :heads="['Filière A', 'Filière B', 'Motif']">
                @foreach ($incompatibilities as $inc)
                    <tr>
                        <td><x-badge variant="danger">{{ $categoryLabel($inc->ref_a) }}</x-badge></td>
                        <td><x-badge variant="danger">{{ $categoryLabel($inc->ref_b) }}</x-badge></td>
                        <td class="text-xs text-muted">{{ $inc->reason }}</td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>

        <x-card title="Plafonds d'autorisation & escalade" :padding="false">
            <x-table :heads="['Sujet', 'Opération', ['label' => 'Plafond', 'num' => true], 'Escalade']">
                @foreach ($limits as $limit)
                    <tr>
                        <td class="font-medium">{{ $limit->subject_ref }}</td>
                        <td>{{ $limit->operationEnum()?->label() ?? $limit->operation }}</td>
                        <td class="num">
                            {{ $limit->max_amount === null ? 'Illimité' : number_format((float) $limit->max_amount, 0, ',', ' ').' '.$limit->currency }}
                        </td>
                        <td class="text-xs text-muted">{{ $limit->escalation_subject_ref ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-table>
        </x-card>
    </div>
</div>
