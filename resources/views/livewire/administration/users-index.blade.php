<div>
    <x-page-header
        title="Utilisateurs"
        description="Gérez les comptes utilisateurs, leurs rôles et leurs habilitations."
        :breadcrumbs="[['label' => 'Accueil', 'url' => route('dashboard')], ['label' => 'Administration'], ['label' => 'Utilisateurs']]"
    >
        <x-slot:actions>
            @can('users.manage')
                <x-button wire:click="openCreate" icon="plus">Nouvel utilisateur</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="mb-6 grid max-w-lg gap-4 sm:grid-cols-2">
        <x-stat-card label="Total utilisateurs" :value="$stats['total']" sub="Comptes enregistrés" color="primary" icon="users" />
        <x-stat-card label="Actifs" :value="$stats['active']" sub="Comptes en service" color="success" icon="check-circle" />
    </div>

    <x-card :padding="false">
        <x-toolbar>
            <x-form.search wire:model.live.debounce.300ms="search" placeholder="Rechercher un utilisateur (identifiant, nom, e-mail)…" />
            <x-slot:filters>
                <x-button variant="ghost" icon="refresh" wire:click="$set('search','')">Réinitialiser</x-button>
            </x-slot:filters>
        </x-toolbar>

        <div class="overflow-x-auto">
            <table class="gb-table">
                <thead>
                    <tr>
                        <th>Identifiant</th>
                        <th>Nom complet</th>
                        <th>E-mail</th>
                        <th>Rôle</th>
                        <th>Statut</th>
                        <th class="num">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr wire:key="user-{{ $user->id }}">
                            <td class="font-semibold text-primary-700">{{ $user->username }}</td>
                            <td class="text-ink">{{ $user->display_name }}</td>
                            <td class="text-muted">{{ $user->email }}</td>
                            <td>
                                @php $roleName = $user->roles->first()?->name; @endphp
                                @if ($roleName)
                                    <x-badge variant="primary">{{ str_replace('_', ' ', ucfirst($roleName)) }}</x-badge>
                                @else
                                    <span class="text-muted-soft">—</span>
                                @endif
                            </td>
                            <td><x-badge-statut :status="$user->status" /></td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('users.manage')
                                        <button type="button" wire:click="openEdit('{{ $user->id }}')" class="focus-ring rounded-lg border border-border p-1.5 text-muted hover:bg-canvas hover:text-primary-700" aria-label="Modifier l'utilisateur">
                                            <x-icon name="pencil" class="h-4 w-4" />
                                        </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-0!">
                                <x-empty-state icon="users" title="Aucun utilisateur"
                                    description="Aucun utilisateur ne correspond à votre recherche. Créez un compte pour commencer.">
                                    @can('users.manage')
                                        <x-button wire:click="openCreate" icon="plus">Nouvel utilisateur</x-button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-slot:footer>
            <x-pagination :paginator="$users" label="utilisateurs" />
        </x-slot:footer>
    </x-card>

    <x-modal :feedback="$modalFeedback ?? null" :show="$showModal" :title="$editingId ? 'Modifier l\'utilisateur' : 'Nouvel utilisateur'" size="lg">
        <div class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input label="Identifiant" name="username" required wire:model="username" placeholder="Ex : j.mbala" />
                <x-form.input label="E-mail" name="email" type="email" required wire:model="email" placeholder="Ex : j.mbala@ceeac.int" />
            </div>
            <x-form.input label="Nom complet" name="display_name" required wire:model="display_name" placeholder="Ex : Jean Mbala" />
            <x-form.input
                label="Mot de passe"
                name="password"
                type="password"
                :required="! $editingId"
                wire:model="password"
                :help="$editingId ? 'Laisser vide pour conserver le mot de passe actuel.' : 'Au moins 8 caractères.'"
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select label="Rôle" name="role_name" required wire:model="role_name">
                    @foreach ($roles as $role)
                        <option value="{{ $role->name }}">{{ str_replace('_', ' ', ucfirst($role->name)) }}</option>
                    @endforeach
                </x-form.select>
                <x-form.select label="Statut" name="status" wire:model="status">
                    <option value="active">Actif</option>
                    <option value="inactive">Inactif</option>
                </x-form.select>
            </div>
        </div>
        <x-slot:footer>
            <x-button variant="secondary" wire:click="$set('showModal', false)">Annuler</x-button>
            <x-button wire:click="save" icon="check">Enregistrer</x-button>
        </x-slot:footer>
    </x-modal>
</div>
