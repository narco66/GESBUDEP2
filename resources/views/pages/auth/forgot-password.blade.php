@extends('layouts.guest')
@section('content')
    <h1 class="text-xl font-extrabold text-nuit">Mot de passe oublié</h1>
    <p class="mt-1 text-sm text-slate-600">
        Saisissez votre adresse e-mail institutionnelle. Si un compte y est associé, un lien de réinitialisation vous sera envoyé.
    </p>

    @if (session('status'))
        <x-alert variant="success" class="mt-4">{{ session('status') }}</x-alert>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
        @csrf
        <x-form.input label="Adresse e-mail" name="email" type="email" required
            autocomplete="username" icon="user" placeholder="prenom.nom@ceeac.int"
            value="{{ old('email') }}" />

        <button type="submit" class="focus-ring flex w-full items-center justify-center gap-2 rounded-lg bg-royal px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-royal-700">
            Envoyer le lien de réinitialisation
        </button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-600">
        <a href="{{ route('login') }}" class="focus-ring rounded font-semibold text-royal hover:text-royal-700">&larr; Retour à la connexion</a>
    </p>
@endsection
