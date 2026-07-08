<?php

namespace App\Services\Expenditure;

use App\Models\BankSignatory;
use App\Models\PayerAccount;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Contrôle des habilitations de SIGNATURE BANCAIRE (Lot 6). Un lot de paiement ne peut être signé que
 * par un signataire habilité, à la date de signature, sur le compte payeur concerné, dans la limite de
 * son plafond. Renvoie l'habilitation applicable (dont l'exigence éventuelle de co-signature).
 */
class BankSignatureService
{
    /** Renvoie l'habilitation qui couvre la signature, sinon lève une ValidationException motivée. */
    public function resolveSignatory(string $userId, PayerAccount $account, float $amount, ?CarbonInterface $date = null): BankSignatory
    {
        $day = ($date ?? now())->toDateString();

        $active = BankSignatory::query()
            ->activeOn($day)
            ->where('user_id', $userId)
            ->where(fn ($q) => $q->whereNull('payer_account_id')->orWhere('payer_account_id', $account->id))
            ->orderByDesc('valid_from')
            ->get();

        if ($active->isEmpty()) {
            throw ValidationException::withMessages([
                'signature' => 'Signature impossible : le signataire n\'est pas habilité sur ce compte payeur à cette date.',
            ]);
        }

        $covering = $active->first(fn (BankSignatory $s) => $s->ceiling === null || (float) $s->ceiling + 0.0001 >= $amount);
        if (! $covering) {
            throw ValidationException::withMessages([
                'signature' => 'Signature impossible : le montant du lot dépasse le plafond de signature.',
            ]);
        }

        return $covering;
    }
}
