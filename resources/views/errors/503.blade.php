@extends('layouts.error')
@section('title', 'Maintenance en cours')
@section('code', '503')
@section('heading', 'Maintenance en cours')
@section('message', "GESBUDEP est momentanément indisponible pour une opération de maintenance planifiée. Le service sera rétabli dans les meilleurs délais. Merci de votre compréhension.")
@section('action')
    <span class="inline-flex items-center gap-2 rounded-lg bg-white/10 px-6 py-3 text-sm font-bold text-white/80">
        <span class="h-2 w-2 animate-pulse rounded-full bg-ciel"></span> Retour prévu prochainement
    </span>
@endsection
