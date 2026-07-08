{{-- <x-public.footer> — Pied de page institutionnel (fond nuit). --}}
@php $home = Route::has('home') ? route('home') : '/'; @endphp
<footer class="bg-nuit text-white">
    <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="grid gap-10 md:grid-cols-2 lg:grid-cols-4">
            {{-- Marque --}}
            <div class="lg:col-span-2">
                <div class="flex items-center gap-3">
                    <img src="{{ asset('images/logo-ceeac.png') }}" alt="Commission de la CEEAC" class="h-12 w-12 shrink-0 rounded-full bg-white/95 object-contain p-0.5">
                    <div class="leading-tight">
                        <p class="text-lg font-extrabold">GESBUDEP</p>
                        <p class="text-xs text-ciel">Système intégré de Gestion de la Chaîne de la Dépense et de Suivi</p>
                    </div>
                </div>
                <p class="mt-4 max-w-md text-sm text-white/70">
                    Plateforme officielle de la Commission de la CEEAC pour l'exécution et le suivi de la dépense publique,
                    du besoin au paiement, dans le respect de la séparation des fonctions et de la traçabilité.
                </p>
            </div>

            {{-- Navigation --}}
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wide text-ciel">Navigation</h2>
                <ul class="mt-4 space-y-2 text-sm text-white/80">
                    <li><a href="{{ $home }}" class="focus-ring rounded hover:text-white">Accueil</a></li>
                    <li><a href="{{ $home }}#chaine" class="focus-ring rounded hover:text-white">La chaîne de la dépense</a></li>
                    <li><a href="{{ Route::has('about') ? route('about') : $home }}" class="focus-ring rounded hover:text-white">À propos</a></li>
                    <li><a href="{{ Route::has('help') ? route('help') : $home }}" class="focus-ring rounded hover:text-white">Aide &amp; support</a></li>
                    <li><a href="{{ route('login') }}" class="focus-ring rounded hover:text-white">Connexion</a></li>
                </ul>
            </div>

            {{-- Contact / légal --}}
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wide text-ciel">Commission de la CEEAC</h2>
                <ul class="mt-4 space-y-2 text-sm text-white/80">
                    <li>Direction des Systèmes d'Information</li>
                    <li>Libreville, Gabon</li>
                    <li class="pt-2"><a href="{{ Route::has('legal') ? route('legal') : '#' }}" class="focus-ring rounded hover:text-white">Mentions légales</a></li>
                    <li><a href="{{ Route::has('privacy') ? route('privacy') : '#' }}" class="focus-ring rounded hover:text-white">Politique de confidentialité</a></li>
                </ul>
            </div>
        </div>

        <div class="mt-10 flex flex-col items-center justify-between gap-3 border-t border-white/10 pt-6 text-xs text-white/50 sm:flex-row">
            <p>© 2026 Commission de la CEEAC — Tous droits réservés.</p>
            <p>GESBUDEP v1.0.0 — Accès réservé aux utilisateurs habilités.</p>
        </div>
    </div>
</footer>
