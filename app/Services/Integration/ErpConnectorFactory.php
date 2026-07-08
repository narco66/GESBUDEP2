<?php

namespace App\Services\Integration;

use App\Services\Integration\ErpConnectors\ErpConnectorInterface;
use App\Services\Integration\ErpConnectors\HttpErpConnector;
use App\Services\Integration\ErpConnectors\MockErpConnector;

class ErpConnectorFactory
{
    public function make(): ErpConnectorInterface
    {
        return match (config('erp.driver', 'mock')) {
            'http' => app(HttpErpConnector::class),
            default => app(MockErpConnector::class),
        };
    }
}
