<?php

namespace App\Services\Expenditure;

use App\Models\Contract;
use App\Models\Exercise;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ContractService
{
    public function generateReference(int $fiscalYear): string
    {
        $count = Contract::query()
            ->whereHas('exercise', fn ($q) => $q->where('fiscal_year', $fiscalYear))
            ->count() + 1;

        return sprintf('CTR-%d-%04d', $fiscalYear, $count);
    }

    public function create(array $data, string $userId): Contract
    {
        return DB::transaction(fn () => Contract::query()->create(array_merge($data, [
            'created_by' => $userId,
            'status' => 'active',
        ])));
    }

    public function forThirdParty(string $thirdPartyId, ?Exercise $exercise = null): Collection
    {
        $exercise = $exercise ?? Exercise::current();

        return Contract::query()
            ->when($exercise, fn ($q) => $q->where('exercise_id', $exercise->id))
            ->where('third_party_id', $thirdPartyId)
            ->where('status', 'active')
            ->orderBy('reference')
            ->get();
    }
}
