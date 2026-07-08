{{--
    En-tête institutionnel CEEAC pour PDF (dans le flux).
    Props : $meta (['Code rapport'=>…, 'Date d'édition'=>…, 'Exercice'=>…, 'Page'=>'1 / 4']), $qr (data-URI ou null)
--}}
@php
    $logoPath = public_path('images/logo-ceeac.png');
    $logo = is_file($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : null;
@endphp
<table class="doc-header">
    <tr>
        <td style="width: 52px; vertical-align: top;">
            @if ($logo)<img src="{{ $logo }}" style="width: 46px; height: 46px;" alt="CEEAC">@endif
        </td>
        <td style="vertical-align: top;">
            <div class="brand-name">COMMISSION DE LA CEEAC</div>
            <div class="brand-sub">Communauté Économique des États de l'Afrique Centrale</div>
            <div class="brand-sub">Gestion Intégrée de la Chaîne de la Dépense et de Suivi</div>
            <div class="brand-app">GESBUDEP</div>
        </td>
        <td style="width: 210px; vertical-align: top;">
            <table class="meta" style="width: 100%;">
                @foreach (($meta ?? []) as $label => $value)
                    <tr><td class="lbl">{{ $label }} :</td><td class="val">{{ $value }}</td></tr>
                @endforeach
            </table>
        </td>
        @if (!empty($qr))
            <td style="width: 70px; vertical-align: top; text-align: right;">
                <img src="{{ $qr }}" style="width: 60px; height: 60px;" alt="QR">
            </td>
        @endif
    </tr>
</table>
<div class="header-rule"></div>
