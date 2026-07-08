<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Devise d'affichage
    |--------------------------------------------------------------------------
    | Devise par défaut utilisée par les helpers de formatage et les directives
    | Blade (@montant). La CEEAC utilise le Franc CFA (XOF), affiché « FCFA ».
    */
    'devise' => env('GESBUDEP_DEVISE', 'FCFA'),
];
