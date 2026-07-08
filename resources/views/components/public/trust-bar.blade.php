{{--
    <x-public.trust-bar> — Bandeau de repères de confiance.
    Prop : items = [['value'=>'22','label'=>'modules intégrés'], …]
--}}
@props(['items' => []])

<dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
    @foreach ($items as $item)
        <div class="rounded-2xl border border-ciel-100 bg-surface p-5 text-center shadow-sm">
            <dt class="text-3xl font-extrabold text-royal tabular">{{ $item['value'] }}</dt>
            <dd class="mt-1 text-sm font-semibold text-slate-600">{{ $item['label'] }}</dd>
        </div>
    @endforeach
</dl>
