{{--
    <x-report.header> — En-tête institutionnel CEEAC pour les aperçus de rapport (in-app).
    (La version PDF est dans resources/views/pdf/layouts — Phase 4.)
    Props : title, subtitle, meta (['Code rapport'=>…, 'Date d'édition'=>…, …]), qr (data-URI/URL), authId
    Usage :
      <x-report.header title="ÉTAT D'EXÉCUTION BUDGÉTAIRE PAR CHAPITRE"
        subtitle="Exercice 2026 — Période du 01/01/2026 au 30/06/2026"
        :meta="['Code rapport'=>'RPT-BUD-04', 'Date d\'édition'=>'12/06/2026']" />
--}}
@props(['title', 'subtitle' => null, 'meta' => [], 'qr' => null, 'authId' => null])

<div class="flex items-start justify-between gap-6 border-b-2 border-success-600 pb-4">
    <div class="flex items-center gap-3">
        <img src="{{ asset('images/logo-ceeac.png') }}" alt="CEEAC" class="h-14 w-14 shrink-0 object-contain">
        <div class="text-sm leading-tight">
            <p class="font-bold text-navy">COMMISSION DE LA CEEAC</p>
            <p class="text-xs text-muted">Communauté Économique des États de l'Afrique Centrale</p>
            <p class="text-xs text-muted">Gestion Intégrée de la Chaîne de la Dépense et de Suivi</p>
            <p class="text-xs font-semibold text-success-700">GESBUDEP</p>
        </div>
    </div>

    <div class="flex-1 text-center">
        <h1 class="text-xl font-extrabold uppercase text-primary-900">{{ $title }}</h1>
        @if ($subtitle)<p class="mt-1 text-sm font-semibold text-success-700">{{ $subtitle }}</p>@endif
    </div>

    <div class="flex shrink-0 items-start gap-3">
        <dl class="space-y-0.5 text-right text-[11px] text-muted">
            @foreach ($meta as $label => $value)
                <div class="flex justify-end gap-2">
                    <dt class="text-muted-soft">{{ $label }} :</dt>
                    <dd class="font-medium text-ink">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        @if ($qr)
            <div class="text-center">
                <img src="{{ $qr }}" alt="QR d'authenticité" class="h-16 w-16">
                @if ($authId)<p class="mt-1 text-[9px] text-muted-soft">ID : {{ $authId }}<br>Vérifier l'authenticité</p>@endif
            </div>
        @endif
    </div>
</div>
