<?php

namespace App\Console\Commands;

use App\Services\Budget\PapBudgetLinkService;
use Illuminate\Console\Command;

class LinkPapBudgetCommand extends Command
{
    protected $signature = 'budget:link-pap';

    protected $description = 'Matérialise le budget PAP en lignes budgétaires (vue consolidée hors-PAP + PAP).';

    public function handle(PapBudgetLinkService $service): int
    {
        $r = $service->link();

        $this->table(
            ['Lignes PAP', 'Total budget PAP', 'Pilier 209 exclu (assises)'],
            [[
                $r['lines'],
                number_format($r['total'], 0, ',', ' '),
                number_format($r['excluded_pillar_total'], 0, ',', ' '),
            ]]
        );
        $this->info('Budget PAP rattaché. Vue consolidée disponible sur /budget/lignes et /dashboard.');

        return self::SUCCESS;
    }
}
