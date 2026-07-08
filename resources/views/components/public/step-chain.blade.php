{{--
    <x-public.step-chain> — Frise de la chaîne de la dépense.
    Horizontale sur desktop, verticale sur mobile, avec connecteurs directionnels.
    Prop : steps = [['num'=>'1','icon'=>'document','title'=>'…','text'=>'…','color'=>'royal'], …]
--}}
@props(['steps' => []])

@php
    $tones = [
        'royal' => 'bg-royal text-white', 'bleu' => 'bg-bleu text-white',
        'ciel' => 'bg-ciel text-white', 'or' => 'bg-or text-white', 'nuit' => 'bg-nuit text-white',
    ];
@endphp

<ol class="flex flex-col gap-3 lg:flex-row lg:items-stretch lg:gap-2">
    @foreach ($steps as $s)
        <li class="flex-1">
            <div class="flex h-full flex-col rounded-2xl border border-ciel-100 bg-surface p-5 shadow-sm">
                <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $tones[$s['color'] ?? 'royal'] ?? $tones['royal'] }}">
                        <x-icon :name="$s['icon'] ?? 'flow'" class="h-5 w-5" />
                    </span>
                    <span class="text-xs font-extrabold uppercase tracking-wide text-royal">Étape {{ $s['num'] }}</span>
                </div>
                <h3 class="mt-3 text-base font-bold text-nuit">{{ $s['title'] }}</h3>
                <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $s['text'] }}</p>
            </div>
        </li>
        @if (! $loop->last)
            <li aria-hidden="true" class="flex items-center justify-center lg:px-0.5">
                <x-icon name="chevron-right" class="h-5 w-5 rotate-90 text-ciel lg:rotate-0" />
            </li>
        @endif
    @endforeach
</ol>
