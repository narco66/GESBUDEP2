<?php

namespace App\Console\Commands;

use App\Models\Need;
use App\Services\Expenditure\NeedVersioningService;
use Illuminate\Console\Command;

/**
 * Migration/reprise (Lot 9, §23) : crée la VERSION INITIALE (V1) des expressions de besoins existantes
 * qui n'en ont pas encore, à partir de leur état courant. Idempotent (ne touche pas les besoins déjà
 * versionnés) — aucune donnée n'est modifiée ni supprimée, un snapshot immuable est simplement ajouté.
 */
class InitializeNeedVersionsCommand extends Command
{
    protected $signature = 'needs:initialize-versions';

    protected $description = 'Crée la version initiale (V1) des expressions de besoins existantes sans version';

    public function handle(NeedVersioningService $versioning): int
    {
        $count = 0;

        Need::query()->doesntHave('versions')->with('lines')->chunkById(200, function ($needs) use ($versioning, &$count) {
            foreach ($needs as $need) {
                $versioning->snapshot($need, ['reason' => 'Version initiale (reprise des données).', 'user_id' => $need->created_by]);
                $count++;
            }
        });

        $this->info("{$count} expression(s) de besoins versionnée(s) (V1).");

        return self::SUCCESS;
    }
}
