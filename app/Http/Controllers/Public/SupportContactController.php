<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Formulaire de contact du support (page d'aide publique). Validation + accusé
 * de réception ; l'acheminement effectif relève de la configuration de messagerie.
 */
class SupportContactController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:180'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:2000'],
        ], [], [
            'name' => 'nom',
            'email' => 'adresse e-mail',
            'subject' => 'sujet',
            'message' => 'message',
        ]);

        // Journalisation de la demande (acheminement e-mail à activer selon la config).
        logger()->info('Demande de support GESBUDEP', $data);

        return back()->with('support_success', 'Votre demande a bien été enregistrée. Le support de la DSI vous répondra à votre adresse institutionnelle.');
    }
}
