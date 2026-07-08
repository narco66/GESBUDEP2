<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;

/**
 * Pages publiques (vitrine + pages annexes). Contrôleur léger : rend des vues
 * statiques, aucune logique métier.
 */
class PageController extends Controller
{
    public function home()
    {
        return view('pages.public.home');
    }

    public function about()
    {
        return view('pages.public.about');
    }

    public function help()
    {
        return view('pages.public.help');
    }

    public function legal()
    {
        return view('pages.public.legal');
    }

    public function privacy()
    {
        return view('pages.public.privacy');
    }
}
