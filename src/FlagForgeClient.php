<?php

declare(strict_types=1);

namespace FlagForge;

class FlagForgeClient
{
    private string $host;
    private string $apiKey;
    private int $timeout;
    /** @var callable */
    private $curlHandler;

    /**
     * @param array{host: string, api_key: string, timeout?: int} $config
     * @param callable|null $curlHandler fn(string $url, array $headers, string $body): array{body: string, status: int}
     */
    public function __construct(array $config, ?callable $curlHandler = null)
    {
        $this->host        = rtrim($config['host'], '/');
        $this->apiKey      = $config['api_key'];
        $this->timeout     = $config['timeout'] ?? 5;
        $this->curlHandler = $curlHandler ?? $this->defaultCurlHandler();
    }

    /**
     * @param array{userId?: string, attributes?: array<string, mixed>} $context
     * @return array<string, bool>
     * @throws FlagForgeException
     */
    public function evaluateAll(array $context = []): array
    {
        return $this->request($context);
    }

    /**
     * @param array{userId?: string, attributes?: array<string, mixed>} $context
     * @throws FlagForgeException
     */
    public function isEnabled(string $flag, array $context = []): bool
    {
        $all = $this->request($context);

        return (bool) ($all[$flag] ?? false);
    }

    /**
     * Come isEnabled ma restituisce false invece di lanciare eccezioni.
     *
     * @param array{userId?: string, attributes?: array<string, mixed>} $context
     */
    public function isEnabledSafe(string $flag, array $context = []): bool
    {
        try {
            return $this->isEnabled($flag, $context);
        } catch (FlagForgeException) {
            return false;
        }
    }

    /**
     * @param string[] $flags
     * @param array{userId?: string, attributes?: array<string, mixed>} $context
     * @return array<string, bool>
     * @throws FlagForgeException
     */
    public function evaluateMany(array $flags, array $context = []): array
    {
        $all = $this->request($context);

        $result = [];
        foreach ($flags as $flag) {
            $result[$flag] = (bool) ($all[$flag] ?? false);
        }

        return $result;
    }

    /** @param array<string, mixed> $context */
    private function request(array $context): array
    {
        $url     = $this->host . '/api/evaluate/all';
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];
        $body    = json_encode($context);

        if ($body === false) {
            throw new FlagForgeException('FlagForge failed to encode context: ' . json_last_error_msg());
        }

        $response = ($this->curlHandler)($url, $headers, $body);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new FlagForgeException(
                'FlagForge HTTP error: status ' . $response['status'],
                $response['status']
            );
        }

        $decoded = json_decode($response['body'], true);

        if (!is_array($decoded)) {
            throw new FlagForgeException('FlagForge invalid JSON response');
        }

        return $decoded;
    }

    private function defaultCurlHandler(): callable
    {
        return function (string $url, array $headers, string $body): array {
            $ch = curl_init($url);

            if ($ch === false) {
                throw new FlagForgeException('FlagForge failed to initialize cURL');
            }

            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $this->timeout,
            ]);

            $responseBody = curl_exec($ch);

            if ($responseBody === false) {
                $error = curl_error($ch);
                curl_close($ch);
                throw new FlagForgeException('FlagForge cURL error: ' . $error);
            }

            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            return ['body' => $responseBody, 'status' => $status];
        };
    }
}
