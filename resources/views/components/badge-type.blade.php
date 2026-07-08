{{--
    <x-badge-type> — Badges de typologie (nature d'un enregistrement, non un statut de workflow).
    Usage : <x-badge-type type="pap" />  ·  <x-badge-type type="PDF" />
--}}
@props(['type'])

@php
    $key = \Illuminate\Support\Str::lower(trim((string) $type));
    $map = [
        'pap' => ['PAP', 'success'],
        'hors_pap' => ['Hors PAP', 'neutral'],
        'hors pap' => ['Hors PAP', 'neutral'],
        'internal' => ['Interne', 'primary'],
        'interne' => ['Interne', 'primary'],
        'external' => ['Externe', 'success'],
        'externe' => ['Externe', 'success'],
        'bilateral' => ['Bilatéral', 'primary'],
        'bilatéral' => ['Bilatéral', 'primary'],
        'multilateral' => ['Multilatéral', 'success'],
        'multilatéral' => ['Multilatéral', 'success'],
        'onu' => ['ONU', 'violet'],
        'administratif' => ['Administratif', 'primary'],
        'juridique' => ['Juridique', 'success'],
        'comptable' => ['Comptable', 'violet'],
        'supplier' => ['Fournisseur', 'neutral'],
        'fournisseur' => ['Fournisseur', 'neutral'],
        'contractor' => ['Prestataire', 'neutral'],
        'prestataire' => ['Prestataire', 'neutral'],
        // Priorités
        'haute' => ['Haute', 'danger'],
        'high' => ['Haute', 'danger'],
        'moyenne' => ['Moyenne', 'warning'],
        'medium' => ['Moyenne', 'warning'],
        'faible' => ['Faible', 'success'],
        'low' => ['Faible', 'success'],
        // Formats de fichier
        'pdf' => ['PDF', 'danger'],
        'xlsx' => ['XLSX', 'success'],
        'xls' => ['XLS', 'success'],
        'csv' => ['CSV', 'success'],
        'pptx' => ['PPTX', 'warning'],
        'docx' => ['DOCX', 'primary'],
    ];
    [$label, $variant] = $map[$key] ?? [\Illuminate\Support\Str::of($type)->headline()->toString(), 'neutral'];
@endphp

<x-badge :variant="$variant" {{ $attributes }}>{{ $label }}</x-badge>
