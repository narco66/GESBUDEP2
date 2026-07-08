<?php

namespace App\Enums;

/**
 * Type d'un événement de la couche de modification d'une Expression de besoins (journal unifié
 * `need_modifications`). Couvre toutes les procédures de modification maîtrisée (§5-7). Chaîne.
 */
enum NeedModificationType: string
{
    case ReturnScope = 'return_scope';     // retour pour correction avec champs ciblés
    case Correction = 'correction';        // correction ciblée appliquée par le demandeur
    case Revision = 'revision';            // révision d'une version validée (nouvelle version)
    case Supplement = 'supplement';        // expression complémentaire liée
    case Reduction = 'reduction';          // réduction du montant non engagé
    case Reopening = 'reopening';          // réouverture exceptionnelle
    case Cancellation = 'cancellation';    // annulation avec traitement des impacts

    public function label(): string
    {
        return match ($this) {
            self::ReturnScope => 'Retour pour correction',
            self::Correction => 'Correction ciblée',
            self::Revision => 'Révision',
            self::Supplement => 'Expression complémentaire',
            self::Reduction => 'Réduction',
            self::Reopening => 'Réouverture',
            self::Cancellation => 'Annulation',
        };
    }
}
