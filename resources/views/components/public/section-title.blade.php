{{--
    <x-public.section-title> — Titre de section (surtitre + h2 + description).
    Props : eyebrow, title, description, center (bool), light (sur fond sombre)
--}}
{{-- level : 1 (h1, titre principal de page) ou 2 (h2, titre de section — défaut). --}}
@props(['eyebrow' => null, 'title', 'description' => null, 'center' => false, 'light' => false, 'level' => 2])

@php $tag = (int) $level === 1 ? 'h1' : 'h2'; @endphp

<div class="{{ $center ? 'mx-auto max-w-2xl text-center' : 'max-w-2xl' }}">
    @if ($eyebrow)
        <p class="text-sm font-bold uppercase tracking-wide {{ $light ? 'text-ciel' : 'text-royal' }}">{{ $eyebrow }}</p>
    @endif
    <{{ $tag }} class="mt-2 text-3xl font-extrabold tracking-tight {{ $light ? 'text-white' : 'text-nuit' }} sm:text-4xl">{{ $title }}</{{ $tag }}>
    @if ($description)
        <p class="mt-4 text-base leading-relaxed {{ $light ? 'text-white/70' : 'text-slate-600' }}">{{ $description }}</p>
    @endif
</div>
