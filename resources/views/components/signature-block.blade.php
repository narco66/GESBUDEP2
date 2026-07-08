{{--
    <x-signature-block> — Blocs de visa / signature (certificats, états officiels).
    Props : signatures ([['role'=>'Contrôle Financier','name'=>'Marie NKODO','date'=>'…','validated'=>true], …])
    Usage : <x-signature-block :signatures="$visas" />
--}}
@props(['signatures' => []])

<div {{ $attributes->merge(['class' => 'grid gap-4 sm:grid-cols-2 lg:grid-cols-3']) }}>
    @foreach ($signatures as $sig)
        <div class="rounded-lg border border-border p-4 text-center">
            <p class="text-sm font-semibold text-primary-900">{{ $sig['role'] ?? '' }}</p>
            @if ($sig['validated'] ?? false)
                <p class="mt-0.5 text-xs font-semibold text-success-700">Validé électroniquement</p>
            @endif
            @if (!empty($sig['name']))<p class="mt-2 text-sm text-ink">{{ $sig['name'] }}</p>@endif
            @if (!empty($sig['date']))<p class="text-xs text-muted">{{ $sig['date'] }}</p>@endif
            <div class="mx-auto mt-3 h-px w-3/4 bg-border-strong"></div>
            @if (empty($sig['validated']))
                <p class="mt-1 text-[11px] text-muted-soft">Nom, prénom, signature et cachet</p>
            @endif
        </div>
    @endforeach
</div>
