<?php

namespace App\Services\Integration;

use App\Services\Integration\BankConnectors\BankConnectorInterface;
use App\Services\Integration\BankConnectors\HttpBankConnector;
use App\Services\Integration\BankConnectors\MockBankConnector;

class BankConnectorFactory
{
    public function make(): BankConnectorInterface
    {
        return match (config('bank.driver', 'mock')) {
            'http' => app(HttpBankConnector::class),
            default => app(MockBankConnector::class),
        };
    }
}
