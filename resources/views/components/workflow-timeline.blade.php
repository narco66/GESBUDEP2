{{--
    <x-workflow-timeline> — Circuit de validation vertical (alimenté par WorkflowService).
    États : completed (vert + coche) · current (bleu, anneau) · à venir (gris).
    Props : entity (modèle disposant d'un workflow), title
    Usage : <x-workflow-timeline :entity="$commitment" />
--}}
@props(['entity', 'title' => 'Circuit de validation'])

@php
    $workflowService = app(\App\Services\Workflow\WorkflowService::class);
    $timeline = $workflowService->timeline($entity);
@endphp

@if ($timeline->isNotEmpty())
    <x-card :title="$title" accent {{ $attributes }}>
        <ol class="relative">
            @foreach ($timeline as $index => $item)
                @php
                    $status = $item['status'];
                    $badge = match ($status) {
                        'completed' => ['Complétée', 'success'],
                        'current' => ['En cours', 'info'],
                        default => ['En attente', 'neutral'],
                    };
                @endphp
                <li class="relative flex gap-4 pb-6 last:pb-0">
                    @if (! $loop->last)
                        <span class="absolute left-4 top-9 h-[calc(100%-1rem)] w-0.5 -translate-x-1/2 {{ $status === 'completed' ? 'bg-success-300' : 'bg-border' }}"></span>
                    @endif
                    <span @class([
                        'relative z-10 flex h-8 w-8 shrink-0 items-center justify-center rounded-full border-2 text-xs font-bold',
                        'border-success-600 bg-success-600 text-white' => $status === 'completed',
                        'border-primary-600 bg-primary-600 text-white ring-4 ring-primary-100' => $status === 'current',
                        'border-border-strong bg-surface text-muted-soft' => ! in_array($status, ['completed', 'current']),
                    ])>
                        @if ($status === 'completed')<x-icon name="check" class="h-4 w-4" />@else{{ $index + 1 }}@endif
                    </span>
                    <div class="min-w-0 flex-1 pt-0.5">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-medium text-ink">{{ $item['step']->label }}</p>
                            <x-badge :variant="$badge[1]" size="sm">{{ $badge[0] }}</x-badge>
                        </div>
                        @if ($item['acted_at'])
                            <p class="mt-0.5 text-xs text-muted">
                                {{ \App\Support\Format::dateHeureFr($item['acted_at']) }}
                                @if ($item['actor']) — {{ $item['actor'] }} @endif
                            </p>
                        @elseif ($status === 'current')
                            <p class="mt-0.5 text-xs font-medium text-primary-600">En cours de traitement</p>
                        @else
                            <p class="mt-0.5 text-xs text-muted-soft">En attente</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </x-card>
@endif
