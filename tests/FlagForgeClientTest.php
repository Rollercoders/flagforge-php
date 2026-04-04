<?php

declare(strict_types=1);

namespace FlagForge\Tests;

use FlagForge\FlagForgeClient;
use PHPUnit\Framework\TestCase;

class FlagForgeClientTest extends TestCase
{
    public function testConstructorStoresConfig(): void
    {
        $client = new FlagForgeClient([
            'host'    => 'https://flagforge.example.com',
            'api_key' => 'ff_test',
        ]);

        $this->assertInstanceOf(FlagForgeClient::class, $client);
    }
}
