<?php

namespace App\Services\Expenditure;

use App\Models\PayerAccount;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Models\ThirdPartyBankAccount;
use App\Models\User;
use App\Notifications\PaymentDecisionNotification;
use App\Services\Budget\BudgetLedgerService;
use App\Services\Expenditure\Concerns\GeneratesDocumentReference;
use App\Services\Workflow\SodService;
use App\Services\Workflow\WorkflowCoordinator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    use GeneratesDocumentReference;

    public function __construct(
        private readonly BudgetLedgerService $ledger,
        private readonly WorkflowCoordinator $workflow,
        private readonly SodService $sod,
        private readonly PaymentFraudControlService $fraud,
        private readonly TreasuryService $treasury,
        private readonly PaymentCalculationService $calc,
    ) {}

    /** Types de paiement autorisés (déterminent champs, contrôles et documents). */
    public const PAYMENT_TYPES = [
        'total', 'partial', 'definitive', 'balance', 'advance',
        'withholding', 'reversal', 'regularization', 'collective',
    ];

    /** Modes de règlement autorisés. */
    public const PAYMENT_METHODS = [
        'transfer', 'wire', 'check', 'cash', 'electronic', 'compensation', 'mobile',
    ];

    /** Valide le type et le mode de paiement fournis contre les référentiels autorisés. */
    private function assertTypeAndMethod(array $data): void
    {
        if (isset($data['payment_type']) && ! in_array($data['payment_type'], self::PAYMENT_TYPES, true)) {
            throw ValidationException::withMessages(['payment_type' => 'Type de paiement non autorisé.']);
        }
        if (isset($data['payment_method']) && ! in_array($data['payment_method'], self::PAYMENT_METHODS, true)) {
            throw ValidationException::withMessages(['payment_method' => 'Mode de paiement non autorisé.']);
        }
    }

    /**
     * PROGRAMMATION (Lot 4) : affecte un COMPTE PAYEUR et planifie le décaissement (date programmée,
     * échéance, priorité). Contrôle l'usage du compte (actif, devise, plafond) et la disponibilité de
     * trésorerie : le paiement passe « programmé » si la trésorerie couvre le montant, sinon « en
     * attente de trésorerie ». La disponibilité budgétaire (grand livre) est distincte de la trésorerie.
     */
    public function program(Payment $payment, array $data, string $userId): Payment
    {
        if (in_array($payment->status, ['executed', 'reconciled', 'paid', 'transmitted', 'rejected', 'cancelled', 'closed', 'archived'], true)) {
            throw ValidationException::withMessages(['status' => 'Ce paiement ne peut plus être programmé dans son état actuel.']);
        }
        $account = PayerAccount::query()->findOrFail($data['payer_account_id']);
        $amount = (float) $payment->amount;
        $this->treasury->assertUsable($account, $amount, $payment->currency_id);

        return DB::transaction(function () use ($payment, $account, $amount, $data, $userId) {
            $old = $payment->status;
            $sufficient = $this->treasury->hasSufficientTreasury($account, $amount, $payment->getKey());
            $status = $sufficient ? 'scheduled' : 'awaiting_treasury';

            $payment->update([
                'payer_account_id' => $account->id,
                'scheduled_date' => $data['scheduled_date'] ?? now()->toDateString(),
                'due_date' => $data['due_date'] ?? null,
                'priority' => $data['priority'] ?? 'normal',
                'programmed_by' => $userId,
                'programmed_at' => now(),
                'status' => $status,
            ]);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, $status, 'program', null, 'payments.create');

            return $payment->fresh();
        });
    }

    /**
     * Résout le compte bancaire du règlement : celui fourni, sinon le compte principal actif du
     * bénéficiaire au référentiel des tiers. Renvoie null si aucun compte exploitable.
     */
    public function resolveBankAccount(PaymentOrder $order, ?string $accountId = null): ?ThirdPartyBankAccount
    {
        if ($accountId) {
            return ThirdPartyBankAccount::query()->find($accountId);
        }
        $order->loadMissing('liquidation.commitment.thirdParty.bankAccounts');
        $accounts = $order->liquidation?->commitment?->thirdParty?->bankAccounts;
        if (! $accounts) {
            return null;
        }

        return $accounts->firstWhere(fn ($a) => in_array($a->status, ['active', 'verified'], true) && $a->is_primary)
            ?? $accounts->firstWhere(fn ($a) => in_array($a->status, ['active', 'verified'], true))
            ?? $accounts->first();
    }

    /**
     * Contrôle bloquant du bénéficiaire et de ses coordonnées bancaires (Lot 3) : tiers actif + compte
     * bancaire validé au référentiel appartenant au bénéficiaire. Appelé avant la préparation.
     */
    public function assertBeneficiaryEligible(PaymentOrder $order, ?ThirdPartyBankAccount $account): void
    {
        $order->loadMissing('liquidation.commitment.thirdParty');
        $tp = $order->liquidation?->commitment?->thirdParty;
        if (! $tp || ! $tp->isEligible()) {
            throw ValidationException::withMessages(['beneficiary' => 'Le bénéficiaire est inactif/bloqué ou non validé : paiement impossible.']);
        }
        if (! $account) {
            throw ValidationException::withMessages(['beneficiary' => 'Aucune coordonnée bancaire validée au référentiel des tiers.']);
        }
        if ((string) $account->third_party_id !== (string) $tp->id) {
            throw ValidationException::withMessages(['beneficiary' => 'Le compte bancaire n\'appartient pas au bénéficiaire.']);
        }
        if (! in_array($account->status, ['active', 'verified'], true)) {
            throw ValidationException::withMessages(['beneficiary' => 'Les coordonnées bancaires ne sont pas validées au référentiel.']);
        }
    }

    /**
     * Analyse anti-fraude du règlement (liste d'alertes classées). Non bloquant : voir
     * assertNoCriticalFraud pour le blocage des alertes critiques.
     *
     * @return array<int, array{code:string, severity:string, message:string}>
     */
    public function fraudReport(PaymentOrder $order, float $amount, ?ThirdPartyBankAccount $account, ?string $excludePaymentId = null): array
    {
        return $this->fraud->analyze($order, $amount, $account, $excludePaymentId);
    }

    /** Bloque le paiement en présence d'au moins une alerte anti-fraude CRITIQUE. */
    public function assertNoCriticalFraud(PaymentOrder $order, float $amount, ?ThirdPartyBankAccount $account, ?string $excludePaymentId = null): void
    {
        $alerts = $this->fraud->analyze($order, $amount, $account, $excludePaymentId);
        if ($this->fraud->hasCritical($alerts)) {
            $critical = array_values(array_filter($alerts, fn ($a) => $a['severity'] === 'critical'));
            throw ValidationException::withMessages([
                'fraud' => 'Alerte anti-fraude critique : '.implode(' ', array_column($critical, 'message')),
            ]);
        }
    }

    public function generateReference(int $fiscalYear): string
    {
        return $this->nextReference(Payment::class, 'PAY', $fiscalYear);
    }

    /** Statuts de paiement comptant dans le cumul payé (exécutés et aval, hors annulés/rejetés/brouillons). */
    private const COUNTED = [
        'executed', 'partially_executed', 'in_accounting', 'accounted',
        'in_reconciliation', 'reconciled', 'partially_paid', 'fully_paid', 'paid',
    ];

    /**
     * Reste à payer d'un ordonnancement = montant ordonnancé NET − cumul des paiements exécutés et non
     * annulés/rejetés. Base des paiements partiels et de l'invariant « cumul payé ≤ ordonnancé ».
     */
    public function remainingToPay(PaymentOrder $order): float
    {
        $paid = (float) $order->payments()->whereIn('status', self::COUNTED)->sum('amount');

        return round((float) $order->net_amount - $paid, 4);
    }

    /**
     * Un ordonnancement est payable s'il est pris en charge par le comptable (ou émis, chemin
     * historique) et conserve un reste à payer strictement positif (mandat non totalement payé).
     */
    public function isPayable(PaymentOrder $order): bool
    {
        return in_array($order->status, ['issued', 'taken_charge'], true) && $this->remainingToPay($order) > 0.0001;
    }

    public function execute(PaymentOrder $order, array $data, string $userId): Payment
    {
        $this->assertTypeAndMethod($data);

        return DB::transaction(function () use ($order, $data, $userId) {
            // Verrou pessimiste + recontrôle du reste-à-payer DANS la transaction :
            // sérialise les paiements concurrents d'un même ordonnancement (anti double-décaissement).
            $order = PaymentOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            // Payable dès l'émission (chemin historique) ou après prise en charge comptable (Lot 6).
            if (! in_array($order->status, ['issued', 'taken_charge'], true)) {
                throw ValidationException::withMessages(['status' => 'L\'ordonnancement doit être émis (ou pris en charge) avant paiement.']);
            }

            // Séparation des fonctions : le payeur ne peut pas être l'émetteur de l'ordonnancement.
            $this->sod->assertDistinctActor($order->issued_by, $userId, 'le paiement');

            // Reste à payer sur le NET ordonnancé (cumul payé ≤ ordonnancé, anti double paiement).
            $remaining = $this->remainingToPay($order);
            if ($remaining <= 0.0001) {
                throw ValidationException::withMessages(['status' => 'Cet ordonnancement est déjà totalement payé.']);
            }
            $amount = (float) ($data['amount'] ?? $remaining);

            if ($amount <= 0 || $amount > $remaining + 0.001) {
                throw ValidationException::withMessages([
                    'amount' => 'Montant invalide. Reste à payer : '.number_format($remaining, 0, ',', ' ').' FCFA',
                ]);
            }

            $order->load(['liquidation.commitment.lines.budgetLine', 'exercise']);
            $mandateId = $order->mandates()->where('status', 'signed')->value('id');

            $payment = Payment::query()->create([
                'exercise_id' => $order->exercise_id,
                'payment_order_id' => $order->id,
                // Liens de traçabilité de la chaîne (repris sans ressaisie).
                'need_id' => $order->need_id,
                'commitment_id' => $order->commitment_id,
                'liquidation_id' => $order->liquidation_id,
                'payment_mandate_id' => $mandateId,
                'third_party_bank_account_id' => $data['third_party_bank_account_id'] ?? null,
                'reference' => $data['reference'] ?? $this->generateReference($order->exercise->fiscal_year),
                'payment_method' => $data['payment_method'] ?? 'transfer',
                'payment_type' => $amount + 0.0001 >= $remaining ? 'total' : 'partial',
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'value_date' => $data['value_date'] ?? null,
                'amount' => $amount,
                'currency_id' => $order->currency_id,
                'bank_reference' => $data['bank_reference'] ?? null,
                'status' => 'executed',
                'created_by' => $userId,
                'manager_id' => $userId,
                'executed_by' => $userId,
                'executed_at' => now(),
            ]);

            // Décomposition serveur + retenues suivies séparément (Lot 5).
            $this->calc->apply($payment, $order, (float) ($data['exchange_rate'] ?? 1.0));
            $this->postLedgerEntries($order, $payment, $amount);
            $this->closeOrderIfFullyPaid($order);

            // Traçabilité de l'étape monétaire : historique de statut + action workflow
            // (WF-PAYMENT non défini → transition enregistre l'historique et sort proprement).
            $this->workflow->transition($payment, 'WF-PAYMENT', null, 'executed', 'execute', 'executed', 'payments.create');

            return $payment->load('paymentOrder.liquidation.commitment');
        });
    }

    /**
     * Répartition proportionnelle d'un décaissement entre les lignes budgétaires de l'engagement, SANS
     * dérive d'arrondi : le reliquat (différence due aux arrondis à 4 décimales) est affecté à la
     * dernière ligne, de sorte que la somme des parts postées égale exactement le montant.
     */
    private function postLedgerEntries(PaymentOrder $order, Payment $payment, float $amount): void
    {
        $order->loadMissing('liquidation.commitment.lines.budgetLine');
        $lines = $order->liquidation->commitment->lines->values();
        $totalCommitment = (float) $lines->sum('amount');
        $lastIndex = $lines->count() - 1;

        $distributed = 0.0;
        foreach ($lines as $i => $line) {
            if ($i === $lastIndex) {
                $share = round($amount - $distributed, 4);
            } else {
                $share = $totalCommitment > 0
                    ? round($amount * ((float) $line->amount / $totalCommitment), 4)
                    : round($amount / $lines->count(), 4);
                $distributed += $share;
            }

            $this->ledger->postPaymentEntry($line->budgetLine, $share, 'PAY-'.$payment->reference, Payment::class, $payment->id);
        }
    }

    /**
     * Clôture l'ordonnancement lorsqu'il est totalement payé (reste à payer épuisé) : il passe à
     * « payé ». (Correction de la régression historique qui le repassait à tort à « transmis ».)
     */
    private function closeOrderIfFullyPaid(PaymentOrder $order): void
    {
        if ($this->remainingToPay($order->fresh()) <= 0.0001) {
            $order->update(['status' => 'paid']);
        }
    }

    /**
     * WORKFLOW ENRICHI (Lot 2) — Étape 2 : création du DOSSIER de paiement (brouillon) à partir d'un
     * ordonnancement payable, sans décaissement. Reprend les liens de la chaîne (anti-ressaisie). Le
     * chemin historique execute() (paiement en un coup) reste disponible et inchangé.
     */
    public function prepare(PaymentOrder $order, array $data, string $userId): Payment
    {
        if (! $this->isPayable($order)) {
            throw ValidationException::withMessages(['status' => 'Ordonnancement non payable (non pris en charge ou déjà totalement payé).']);
        }

        $this->assertTypeAndMethod($data);
        // Contrôle bloquant du bénéficiaire/coordonnées bancaires + anti-fraude critique (Lot 3).
        $account = $this->resolveBankAccount($order, $data['third_party_bank_account_id'] ?? null);
        $this->assertBeneficiaryEligible($order, $account);
        $requestedAmount = (float) ($data['amount'] ?? $this->remainingToPay($order));
        $this->assertNoCriticalFraud($order, $requestedAmount, $account);

        return DB::transaction(function () use ($order, $data, $userId, $account) {
            $order = PaymentOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $order->loadMissing('exercise');

            $remaining = $this->remainingToPay($order);
            $amount = (float) ($data['amount'] ?? $remaining);
            if ($amount <= 0 || $amount > $remaining + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Montant invalide. Reste à payer : '.number_format($remaining, 0, ',', ' ').' FCFA']);
            }

            $payment = Payment::query()->create([
                'exercise_id' => $order->exercise_id,
                'payment_order_id' => $order->id,
                'need_id' => $order->need_id,
                'commitment_id' => $order->commitment_id,
                'liquidation_id' => $order->liquidation_id,
                'payment_mandate_id' => $order->mandates()->where('status', 'signed')->value('id'),
                'third_party_bank_account_id' => $account?->id,
                'reference' => $data['reference'] ?? $this->generateReference($order->exercise->fiscal_year),
                'payment_method' => $data['payment_method'] ?? 'transfer',
                'payment_type' => $data['payment_type'] ?? ($amount + 0.0001 >= (float) $order->net_amount ? 'total' : 'partial'),
                'payment_date' => $data['payment_date'] ?? now()->toDateString(),
                'amount' => $amount,
                'currency_id' => $order->currency_id,
                'status' => 'draft',
                'created_by' => $userId,
                'manager_id' => $userId,
            ]);
            // Décomposition serveur (brut/retenues/contre-valeur) + retenues suivies séparément (Lot 5).
            $this->calc->apply($payment, $order, (float) ($data['exchange_rate'] ?? 1.0));
            $this->workflow->transition($payment, 'WF-PAYMENT', null, 'draft', 'create', 'draft', 'payments.create');

            return $payment->fresh();
        });
    }

    /** Soumission du dossier préparé au contrôle comptable. Notifie les valideurs. */
    public function submit(Payment $payment, string $userId): Payment
    {
        if (! in_array($payment->status, ['draft', 'in_preparation', 'incomplete', 'returned', 'resubmitted', 'scheduled', 'awaiting_treasury'], true)) {
            throw ValidationException::withMessages(['status' => 'Le dossier doit être préparé avant soumission.']);
        }

        return DB::transaction(function () use ($payment) {
            $old = $payment->status;
            $payment->update(['status' => 'submitted', 'submitted_at' => $payment->submitted_at ?? now()]);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'submitted', 'submit', null, 'payments.create', 'payments.validate');

            return $payment->fresh();
        });
    }

    /** Éligibilité à la validation comptable : dossier soumis ou en cours de contrôle. */
    private function isValidatable(Payment $payment): bool
    {
        return in_array($payment->status, ['submitted', 'resubmitted', 'in_validation', 'accounting_control'], true);
    }

    /**
     * VALIDATION comptable (Lot 2) : le contrôleur/agent comptable approuve le paiement. SoD : le
     * valideur ne peut pas être le préparateur du dossier.
     */
    public function validate(Payment $payment, string $userId): Payment
    {
        if (! $this->isValidatable($payment)) {
            throw ValidationException::withMessages(['status' => 'Paiement non éligible à la validation.']);
        }
        $this->sod->assertDistinctActor($payment->created_by, $userId, 'la validation');

        $result = DB::transaction(function () use ($payment, $userId) {
            $old = $payment->status;
            $payment->update(['status' => 'validated', 'validated_by' => $userId, 'validated_at' => now()]);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'validated', 'validate', null, 'payments.validate');

            return $payment->fresh();
        });

        $this->notifyManager($result, 'validated');

        return $result;
    }

    /**
     * SIGNATURE de l'ordre de règlement (Lot 2, signature bancaire enrichie au Lot 6). SoD : le
     * signataire ne peut pas être le préparateur.
     */
    public function sign(Payment $payment, string $userId): Payment
    {
        if (! in_array($payment->status, ['validated', 'in_signature'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un paiement validé peut être signé.']);
        }
        $this->sod->assertDistinctActor($payment->created_by, $userId, 'la signature');

        return DB::transaction(function () use ($payment) {
            $old = $payment->status;
            $payment->update(['status' => 'signed']);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'signed', 'sign', null, 'payments.validate');

            return $payment->fresh();
        });
    }

    /**
     * TRANSMISSION à la banque (Lot 2 ; canal/fichier réels au Lot 6). Un ordre signé devient
     * « transmis à la banque » — dès lors immuable.
     */
    public function transmit(Payment $payment, string $userId): Payment
    {
        if (! in_array($payment->status, ['signed', 'ready_to_transmit'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un paiement signé peut être transmis à la banque.']);
        }

        return DB::transaction(function () use ($payment) {
            $old = $payment->status;
            $payment->update(['status' => 'transmitted']);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'transmitted', 'transmit', null, 'payments.create');

            return $payment->fresh();
        });
    }

    /**
     * CONFIRMATION D'EXÉCUTION (Lot 2) : la banque/caisse a réglé — le paiement devient « exécuté »,
     * les écritures budgétaires sont postées et l'ordonnancement clôturé s'il est totalement payé. Le
     * paiement n'est réputé exécuté qu'à cette confirmation (pas au simple statut « transmis »). SoD :
     * le confirmateur ≠ préparateur et ≠ émetteur de l'ordonnancement (anti double décaissement + verrou).
     */
    public function confirmExecution(Payment $payment, array $data, string $userId): Payment
    {
        if (! in_array($payment->status, ['transmitted', 'received_by_bank', 'in_bank_processing'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un paiement transmis à la banque peut être confirmé exécuté.']);
        }

        return DB::transaction(function () use ($payment, $data, $userId) {
            $payment = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $order = PaymentOrder::query()->whereKey($payment->payment_order_id)->lockForUpdate()->firstOrFail();

            $amount = (float) $payment->amount;
            if ($this->remainingToPay($order) + 0.0001 < $amount) {
                throw ValidationException::withMessages(['amount' => 'Le montant confirmé dépasse le reste à payer de l\'ordonnancement.']);
            }
            $this->sod->assertDistinctActor($order->issued_by, $userId, 'l\'exécution du paiement');
            $this->sod->assertDistinctActor($payment->created_by, $userId, 'l\'exécution du paiement');

            // Contrôle & débit de trésorerie (si le paiement a été programmé sur un compte payeur).
            $account = $payment->payer_account_id ? PayerAccount::query()->whereKey($payment->payer_account_id)->lockForUpdate()->first() : null;
            if ($account) {
                $this->treasury->assertUsable($account, $amount, $payment->currency_id);
                $this->treasury->assertSufficientTreasury($account, $amount, $payment->getKey());
            }

            $old = $payment->status;
            $payment->update([
                'status' => 'executed',
                'executed_by' => $userId,
                'executed_at' => now(),
                'bank_reference' => $data['bank_reference'] ?? $payment->bank_reference,
                'value_date' => $data['value_date'] ?? $payment->value_date,
            ]);

            if ($account) {
                $this->treasury->debit($account, $amount);
            }

            $this->postLedgerEntries($order, $payment, $amount);
            $this->closeOrderIfFullyPaid($order);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'executed', 'confirm-execution', null, 'payments.create');

            return $payment->fresh();
        });
    }

    /** Retour pour correction (motivé) : le dossier repart au gestionnaire. Acteur ≠ préparateur (SoD). */
    public function returnForCorrection(Payment $payment, string $userId, string $reason): Payment
    {
        if (! in_array($payment->status, ['submitted', 'resubmitted', 'in_validation', 'accounting_control', 'validated'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un paiement en cours de contrôle peut être retourné.']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de retour est obligatoire.']);
        }
        $this->sod->assertDistinctActor($payment->created_by, $userId, 'le retour pour correction');

        $result = DB::transaction(function () use ($payment, $reason) {
            $old = $payment->status;
            $payment->update(['status' => 'returned']);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'returned', 'return', null, 'payments.validate', 'payments.create', $reason);

            return $payment->fresh();
        });

        $this->notifyManager($result, 'returned', $reason);

        return $result;
    }

    /** Rejet définitif (motivé). Acteur ≠ préparateur (SoD). */
    public function reject(Payment $payment, string $reason, ?string $userId = null): Payment
    {
        if (in_array($payment->status, ['executed', 'reconciled', 'paid', 'closed', 'archived', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => 'Ce paiement ne peut plus être rejeté dans son état actuel.']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de rejet est obligatoire.']);
        }
        $userId ??= (string) auth()->id();
        $this->sod->assertDistinctActor($payment->created_by, $userId, 'le rejet');

        $result = DB::transaction(function () use ($payment, $reason) {
            $old = $payment->status;
            $payment->update(['status' => 'rejected']);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'rejected', 'reject', null, 'payments.validate', null, $reason);

            return $payment->fresh();
        });

        $this->notifyManager($result, 'rejected', $reason);

        return $result;
    }

    /** Suspension temporaire (motivée) tant que le paiement n'est pas exécuté. Acteur ≠ préparateur (SoD). */
    public function suspend(Payment $payment, string $userId, string $reason): Payment
    {
        if (in_array($payment->status, ['executed', 'reconciled', 'paid', 'transmitted', 'closed', 'archived', 'rejected', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => 'Ce paiement ne peut pas être suspendu dans son état actuel.']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif de suspension est obligatoire.']);
        }
        $this->sod->assertDistinctActor($payment->created_by, $userId, 'la suspension');

        $result = DB::transaction(function () use ($payment, $reason) {
            $old = $payment->status;
            $payment->update(['status' => 'suspended']);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'suspended', 'suspend', null, 'payments.validate', null, $reason);

            return $payment->fresh();
        });

        $this->notifyManager($result, 'suspended', $reason);

        return $result;
    }

    /** Notifie le gestionnaire (préparateur) de la décision prise sur son paiement. */
    private function notifyManager(Payment $payment, string $decision, ?string $reason = null): void
    {
        $managerId = $payment->manager_id ?? $payment->created_by;
        $manager = $managerId ? User::query()->find($managerId) : null;
        if ($manager) {
            Notification::send($manager, new PaymentDecisionNotification($payment->reference, $decision, $reason));
        }
    }

    /**
     * COMPTABILISATION (Lot 9) : un paiement exécuté est comptabilisé (les écritures budgétaires ont été
     * postées à l'exécution ; cette étape trace la prise en compte comptable définitive).
     */
    public function account(Payment $payment, string $userId): Payment
    {
        if ($payment->status !== 'executed') {
            throw ValidationException::withMessages(['status' => 'Seul un paiement exécuté peut être comptabilisé.']);
        }

        return DB::transaction(function () use ($payment) {
            $payment->update(['status' => 'accounted']);
            $this->workflow->transition($payment, 'WF-PAYMENT', 'executed', 'accounted', 'account', null, 'payments.reconcile');

            return $payment->fresh();
        });
    }

    /**
     * RAPPROCHEMENT BANCAIRE (Lot 9) : un paiement exécuté (ou comptabilisé) est rapproché avec le relevé.
     */
    public function reconcile(Payment $payment): Payment
    {
        if (! in_array($payment->status, ['executed', 'accounted', 'in_reconciliation'], true)) {
            throw ValidationException::withMessages(['status' => 'Seuls les paiements exécutés peuvent être rapprochés.']);
        }

        return DB::transaction(function () use ($payment) {
            $old = $payment->status;
            $payment->update(['status' => 'reconciled']);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'reconciled', 'reconcile', 'reconciled', 'payments.reconcile');

            return $payment->fresh();
        });
    }

    /**
     * ANNULATION (Lot 9) : un paiement NON exécuté/transmis peut être annulé (motivé). Un paiement
     * exécuté/transmis ne peut PAS être annulé directement — il relève d'une régularisation/remboursement.
     */
    public function cancel(Payment $payment, string $userId, string $reason): Payment
    {
        if (in_array($payment->status, ['executed', 'partially_executed', 'reconciled', 'accounted', 'paid', 'transmitted', 'closed', 'archived'], true)) {
            throw ValidationException::withMessages(['status' => 'Un paiement exécuté ou transmis ne peut pas être annulé directement (régularisation requise).']);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Un motif d\'annulation est obligatoire.']);
        }

        $result = DB::transaction(function () use ($payment, $reason) {
            $old = $payment->status;
            $payment->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $this->workflow->transition($payment, 'WF-PAYMENT', $old, 'cancelled', 'cancel', null, 'payments.create', null, $reason);

            return $payment->fresh();
        });

        $this->notifyManager($result, 'rejected', $reason);

        return $result;
    }

    /**
     * RÉGULARISATION (Lot 9) d'un paiement rejeté (interne ou bancaire) : conserve le paiement initial,
     * produit une NOUVELLE VERSION rattachée (parent + version+1, type « régularisation ») après
     * re-contrôle du bénéficiaire/coordonnées. L'original passe « régularisé » (exclu du cumul). Anti
     * double débit : la nouvelle version repart du brouillon, le montant restant à payer étant recontrôlé.
     */
    public function regularize(Payment $payment, array $data, string $userId): Payment
    {
        if (! in_array($payment->status, ['rejected', 'rejected_by_bank', 'to_regularize'], true)) {
            throw ValidationException::withMessages(['status' => 'Seul un paiement rejeté peut être régularisé.']);
        }

        $order = $payment->paymentOrder;
        $account = $this->resolveBankAccount($order, $data['third_party_bank_account_id'] ?? $payment->third_party_bank_account_id);
        $this->assertBeneficiaryEligible($order, $account);

        return DB::transaction(function () use ($payment, $order, $account, $data, $userId) {
            $order = PaymentOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $order->loadMissing('exercise');

            $remaining = $this->remainingToPay($order);
            $amount = (float) ($data['amount'] ?? $payment->amount);
            if ($amount <= 0 || $amount > $remaining + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Montant de régularisation invalide (reste : '.number_format($remaining, 0, ',', ' ').').']);
            }
            $this->assertNoCriticalFraud($order, $amount, $account);

            $new = Payment::query()->create([
                'exercise_id' => $payment->exercise_id,
                'payment_order_id' => $payment->payment_order_id,
                'need_id' => $payment->need_id,
                'commitment_id' => $payment->commitment_id,
                'liquidation_id' => $payment->liquidation_id,
                'payment_mandate_id' => $payment->payment_mandate_id,
                'third_party_bank_account_id' => $account?->id,
                'parent_payment_id' => $payment->id,
                'version' => (int) $payment->version + 1,
                'reference' => $this->generateReference((int) $order->exercise->fiscal_year),
                'payment_method' => $payment->payment_method,
                'payment_type' => 'regularization',
                'payment_date' => now()->toDateString(),
                'amount' => $amount,
                'currency_id' => $payment->currency_id,
                'status' => 'draft',
                'created_by' => $userId,
                'manager_id' => $userId,
            ]);
            $this->calc->apply($new, $order);

            $payment->update(['status' => 'regularized']);
            $this->workflow->transition($new, 'WF-PAYMENT', null, 'draft', 'regularize', 'draft', 'payments.create');

            return $new->fresh();
        });
    }
}
