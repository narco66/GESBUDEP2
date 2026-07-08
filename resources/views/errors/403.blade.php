@extends('layouts.error')
@section('title', 'Accès non autorisé')
@section('code', '403')
@section('heading', 'Accès non autorisé')
@section('message', "Votre habilitation ne vous permet pas d'accéder à cette ressource. L'accès à GESBUDEP est attribué par l'administrateur fonctionnel selon votre rôle.")
@section('action')
    <a href="/" class="inline-flex items-center gap-2 rounded-lg bg-white px-6 py-3 text-sm font-bold text-royal shadow-sm transition hover:bg-ciel-50">Retour à l'accueil</a>
    <a href="{{ route('login') }}" class="inline-flex items-center gap-2 rounded-lg border border-white/30 px-6 py-3 text-sm font-bold text-white transition hover:bg-white/10">Se connecter</a>
@endsection
