@extends('layouts.guest')
@section('content')
    <h1 class="text-xl font-extrabold text-nuit">Nouveau mot de passe</h1>
    <p class="mt-1 text-sm text-slate-600">Choisissez un mot de passe robuste pour sécuriser votre accès.</p>

    <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-form.input label="Adresse e-mail" name="email" type="email" required
            autocomplete="username" icon="user"
            value="{{ old('email', $email) }}" />

        <x-form.input label="Nouveau mot de passe" name="password" type="password" required
            autocomplete="new-password" icon="key" />

        <x-form.input label="Confirmer le mot de passe" name="password_confirmation" type="password" required
            autocomplete="new-password" icon="key" />

        <div class="rounded-lg bg-ciel-50 px-3 py-2.5 text-xs text-slate-600">
            <p class="font-semibold text-nuit">Votre mot de passe doit contenir :</p>
            <ul class="mt-1 list-inside list-disc space-y-0.5">
                <li>au moins 8 caractères</li>
                <li>des majuscules et des minuscules</li>
                <li>au moins un chiffre et un caractère spécial</li>
            </ul>
        </div>

        <button type="submit" class="focus-ring flex w-full items-center justify-center gap-2 rounded-lg bg-royal px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-royal-700">
            Réinitialiser le mot de passe
        </button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-600">
        <a href="{{ route('login') }}" class="focus-ring rounded font-semibold text-royal hover:text-royal-700">&larr; Retour à la connexion</a>
    </p>
@endsection
