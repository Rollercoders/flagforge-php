<?php

declare(strict_types=1);

namespace FlagForge;

class FlagForgeClient
{
    private string $host;
    private string $apiKey;
    private int $timeout;

    /** @param array{host: string, api_key: string, timeout?: int} $config */
    public function __construct(array $config)
    {
        $this->host    = rtrim($config['host'], '/');
        $this->apiKey  = $config['api_key'];
        $this->timeout = $config['timeout'] ?? 5;
    }
}
