{{--
    <x-wizard-stepper> — Fil d'étapes horizontal.
    États : fait = vert + coche · actif = bleu · à venir = gris (DESIGN_SYSTEM.md §2 C/D).
    Props : steps (tableau de libellés), current (n° d'étape actif, base 1)
    Usage : <x-wizard-stepper :steps="['Informations','Réservation','Pièces','Validation']" :current="2" />
--}}
@props(['steps' => [], 'current' => 1])

<nav {{ $attributes->merge(['class' => 'mb-6']) }} aria-label="Étapes">
    <ol class="flex items-center">
        @foreach ($steps as $index => $label)
            @php
                $num = $index + 1;
                $done = $num < $current;
                $active = $num === $current;
            @endphp
            <li class="flex items-center {{ ! $loop->last ? 'flex-1' : '' }}">
                <div class="flex items-center gap-2.5">
                    <span @class([
                        'flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold',
                        'bg-success-600 text-white' => $done,
                        'bg-primary-700 text-white ring-4 ring-primary-100' => $active,
                        'border border-border-strong bg-surface text-muted-soft' => ! $done && ! $active,
                    ])
                    @if ($active) aria-current="step" @endif>
                        @if ($done)<x-icon name="check" class="h-4 w-4" />@else{{ $num }}@endif
                    </span>
                    <span @class([
                        'hidden whitespace-nowrap text-sm font-medium sm:block',
                        'text-ink' => $done || $active,
                        'text-muted-soft' => ! $done && ! $active,
                    ])>{{ $label }}</span>
                </div>
                @if (! $loop->last)
                    <span class="mx-3 h-0.5 flex-1 rounded {{ $done ? 'bg-success-500' : 'bg-border' }}"></span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
