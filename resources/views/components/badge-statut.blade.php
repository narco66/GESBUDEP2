{{--
    <x-badge-statut> — Badge des statuts métier (chaîne de la dépense + états courants).
    Mapping canonique : voir design/DESIGN_SYSTEM.md §3.3.
    Usage : <x-badge-statut status="approved" />  ·  <x-badge-statut status="reserved" />
    Le libellé et la couleur sont dérivés du statut ; un libellé explicite peut
    être passé en slot pour surcharger.
--}}
@props(['status'])

@php
    // [libellé, variante x-badge]
    $map = [
        // Chaîne de la dépense
        'draft' => ['Brouillon', 'neutral'],
        'submitted' => ['Soumis', 'amber'],
        'in_review' => ['En examen', 'info'],
        'in_control' => ['En contrôle', 'info'],
        'arbitrated' => ['Arbitré', 'warning'],
        'reserved' => ['Réservé', 'violet'],
        'approved' => ['Validé', 'success'],
        'validated' => ['Validé', 'success'],
        'vised' => ['Visé', 'success'],
        'liquidated' => ['Liquidé', 'teal'],
        'ordered' => ['Ordonnancé', 'warning'],
        'awaiting_signature' => ['Attente signature', 'violet'],
        'issued' => ['Émis', 'success'],
        'transmitted' => ['Transmis', 'info'],
        'mandated' => ['Mandaté', 'success'],
        'paid' => ['Payé', 'success'],
        'executed' => ['Exécuté', 'success'],
        'reconciled' => ['Rapproché', 'teal'],
        'service_done' => ['Service fait', 'info'],
        'rejected' => ['Rejeté', 'danger'],
        'returned' => ['Retourné', 'amber'],
        'cancelled' => ['Annulé', 'danger'],
        'transformed' => ['Transformé', 'info'],
        // Engagement — décisions & étapes de contrôle
        'budget_control' => ['Contrôle budgétaire', 'info'],
        'financial_control' => ['Contrôle financier', 'info'],
        'awaiting_visa' => ['Attente de visa', 'warning'],
        'visa_reserved' => ['Visa sous réserve', 'warning'],
        'visa_refused' => ['Visa refusé', 'danger'],
        'accounted' => ['Comptabilisé', 'success'],
        // Tiers — qualification & risque
        'in_verification' => ['En vérification', 'info'],
        'awaiting_completion' => ['Attente complément', 'warning'],
        'qualified' => ['Qualifié', 'success'],
        'blocked' => ['Bloqué', 'danger'],
        'lifted' => ['Levé', 'neutral'],
        'low' => ['Risque faible', 'success'],
        'normal' => ['Risque normal', 'neutral'],
        'medium' => ['Risque moyen', 'warning'],
        'high' => ['Risque élevé', 'amber'],
        'critical' => ['Risque critique', 'danger'],
        'valid' => ['Valide', 'success'],
        'expiring' => ['Bientôt expiré', 'warning'],
        'expired' => ['Expiré', 'danger'],
        // Paiement — circuit bancaire
        'in_preparation' => ['En préparation', 'neutral'],
        'awaiting_treasury' => ['Attente trésorerie', 'warning'],
        'scheduled' => ['Programmé', 'warning'],
        'in_validation' => ['En validation', 'info'],
        'in_signature' => ['En signature', 'info'],
        'signed' => ['Signé', 'success'],
        'ready_to_transmit' => ['Prêt à transmettre', 'info'],
        'received_by_bank' => ['Reçu par la banque', 'info'],
        'in_bank_processing' => ['En traitement bancaire', 'info'],
        'partially_executed' => ['Partiellement exécuté', 'warning'],
        'rejected_by_bank' => ['Rejeté (banque)', 'danger'],
        'to_regularize' => ['À régulariser', 'amber'],
        'regularized' => ['Régularisé', 'success'],
        'in_reconciliation' => ['En rapprochement', 'info'],
        'partially_paid' => ['Partiellement payé', 'warning'],
        'fully_paid' => ['Totalement payé', 'success'],
        // Ordonnancement — chaîne comptable (bordereau / prise en charge)
        'received' => ['Reçu', 'info'],
        'acknowledged' => ['Réceptionné', 'info'],
        'taken_charge' => ['Pris en charge', 'success'],
        'partially_taken_charge' => ['Partiellement pris en charge', 'warning'],
        'returned_by_accountant' => ['Retourné (comptable)', 'amber'],
        'rejected_by_accountant' => ['Rejeté (comptable)', 'danger'],
        'suspended' => ['Suspendu', 'amber'],
        'reduced' => ['Réduit', 'neutral'],
        'expired' => ['Expiré', 'danger'],
        'archived' => ['Archivé', 'neutral'],
        // États génériques
        'active' => ['Actif', 'success'],
        'inactive' => ['Inactif', 'danger'],
        'open' => ['Ouvert', 'success'],
        'closed' => ['Clôturé', 'neutral'],
        'pending' => ['En attente', 'warning'],
        'in_progress' => ['En cours', 'warning'],
        'completed' => ['Terminé', 'success'],
        'failed' => ['Échoué', 'danger'],
        'partial' => ['Partiel', 'warning'],
        // Journal d'audit
        'created' => ['Création', 'success'],
        'updated' => ['Modification', 'info'],
        'deleted' => ['Suppression', 'danger'],
    ];
    [$label, $variant] = $map[$status] ?? [\Illuminate\Support\Str::of($status)->headline()->toString(), 'neutral'];
@endphp

<x-badge :variant="$variant" {{ $attributes }}>{{ trim($slot) !== '' ? $slot : $label }}</x-badge>
