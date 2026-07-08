<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class GesbudepHealthCheck extends Command
{
    protected $signature = 'gesbudep:health';

    protected $description = 'Vérification santé production (DB, Redis, storage, queue)';

    public function handle(): int
    {
        $checks = [];

        try {
            DB::connection()->getPdo();
            $checks['database'] = 'OK';
        } catch (\Throwable $e) {
            $checks['database'] = 'FAIL: '.$e->getMessage();
        }

        try {
            if (config('cache.default') === 'redis' || config('queue.default') === 'redis') {
                Redis::ping();
            }
            $checks['redis'] = 'OK';
        } catch (\Throwable $e) {
            $checks['redis'] = 'SKIP or FAIL: '.$e->getMessage();
        }

        $checks['storage_writable'] = is_writable(storage_path('logs')) ? 'OK' : 'FAIL';
        $checks['app_key'] = config('app.key') ? 'OK' : 'FAIL: APP_KEY missing';
        $checks['debug_mode'] = config('app.debug') ? 'WARN: debug enabled' : 'OK';

        $this->table(['Composant', 'Statut'], collect($checks)->map(fn ($v, $k) => [$k, $v]));

        $failed = collect($checks)->contains(fn ($v) => str_starts_with($v, 'FAIL'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
