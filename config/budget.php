<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Réconciliation du budget adopté
    |--------------------------------------------------------------------------
    |
    | Chiffres de référence issus du budget officiel adopté (annexe n° 2 —
    | Évaluation des dépenses). Le détail « par nature » (fonctionnement,
    | assises, dotations, équipement) est calculé EN DIRECT à partir des
    | allocations en base ; seule l'enveloppe « Programmes et projets (PAP) »
    | — non détaillée par nature dans le document et gérée par le module Plan
    | Annuel de Performance — est référencée ici pour la réconciliation.
    |
    | total_expenses = détail par nature (live) + pap_programmes.
    |
    */

    'reconciliation' => [
        2026 => [
            'total_expenses' => 40_305_795_803,
            'pap_programmes' => 22_365_281_000,
            'source' => 'Budget 2026 adopté — Annexe n° 2, Évaluation des dépenses',
        ],
    ],

];
