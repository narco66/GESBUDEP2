{{--
    <x-public.profile-card> — Carte de profil / habilitation utilisateur.
    Props : icon, role
--}}
@props(['icon' => 'user', 'role'])

<div {{ $attributes->merge(['class' => 'flex items-start gap-3 rounded-xl border border-ciel-100 bg-surface p-4 shadow-sm']) }}>
    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-ciel-50 text-royal">
        <x-icon :name="$icon" class="h-5 w-5" />
    </span>
    <div>
        <p class="text-sm font-bold text-nuit">{{ $role }}</p>
        <p class="mt-0.5 text-xs leading-relaxed text-slate-600">{{ $slot }}</p>
    </div>
</div>
