{{--
    <x-chart> — Graphique (Chart.js, via le composant Alpine `chart`).
    Props :
      type     : doughnut | bar | line
      labels   : tableau de libellés
      datasets : tableau de datasets Chart.js ([['label'=>…,'data'=>[…]], …])
                 (les couleurs sont appliquées automatiquement depuis la palette du DS)
      options  : options Chart.js additionnelles (tableau)
      height   : hauteur en px (défaut 280)
      title    : titre affiché au-dessus
    Usage :
      <x-chart type="doughnut" :labels="['Ressources propres','États','PTF']"
        :datasets="[['data'=>[45,29,18]]]" />
--}}
@props([
    'type' => 'bar',
    'labels' => [],
    'datasets' => [],
    'options' => [],
    'height' => 280,
    'title' => null,
])

@php
    $config = ['type' => $type, 'data' => ['labels' => $labels, 'datasets' => $datasets], 'options' => (object) $options];
@endphp

<div {{ $attributes }}>
    @if ($title)
        <h3 class="mb-3 text-sm font-semibold text-ink">{{ $title }}</h3>
    @endif
    <div x-data="chart(@js($config))" class="relative w-full" style="height: {{ $height }}px">
        <canvas x-ref="canvas" role="img" aria-label="{{ $title ?? 'Graphique' }}"></canvas>
    </div>
</div>
