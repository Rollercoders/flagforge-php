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

    public function testEvaluateAllReturnsFlags(): void
    {
        $mockCurl = function (string $url, array $headers, string $body): array {
            $this->assertStringEndsWith('/api/evaluate/all', $url);
            $this->assertContains('Content-Type: application/json', $headers);
            $this->assertContains('Authorization: Bearer ff_test', $headers);
            $decoded = json_decode($body, true);
            $this->assertSame('user-123', $decoded['userId']);

            return [
                'body'   => json_encode(['flag-a' => true, 'flag-b' => false]),
                'status' => 200,
            ];
        };

        $client = new FlagForgeClient([
            'host'    => 'https://flagforge.example.com',
            'api_key' => 'ff_test',
        ], $mockCurl);

        $result = $client->evaluateAll(['userId' => 'user-123']);

        $this->assertSame(['flag-a' => true, 'flag-b' => false], $result);
    }

    public function testEvaluateAllThrowsOnHttpError(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => '',
            'status' => 500,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);

        $this->expectException(\FlagForge\FlagForgeException::class);
        $this->expectExceptionMessageMatches('/status 500/');
        $client->evaluateAll();
    }

    public function testEvaluateAllThrowsOnInvalidJson(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => 'not-valid-json',
            'status' => 200,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);

        $this->expectException(\FlagForge\FlagForgeException::class);
        $this->expectExceptionMessageMatches('/invalid JSON/');
        $client->evaluateAll();
    }

    public function testEvaluateAllThrowsOnCurlError(): void
    {
        $mockCurl = function (string $url, array $headers, string $body): array {
            throw new \FlagForge\FlagForgeException('FlagForge cURL error: connection refused');
        };

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);

        $this->expectException(\FlagForge\FlagForgeException::class);
        $this->expectExceptionMessageMatches('/cURL error/');
        $client->evaluateAll();
    }

    public function testIsEnabledReturnsTrueForEnabledFlag(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => json_encode(['new-dashboard' => true, 'other-flag' => false]),
            'status' => 200,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);
        $result = $client->isEnabled('new-dashboard', ['userId' => 'user-123']);

        $this->assertTrue($result);
    }

    public function testIsEnabledReturnsFalseForDisabledFlag(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => json_encode(['new-dashboard' => false]),
            'status' => 200,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);
        $result = $client->isEnabled('new-dashboard', []);

        $this->assertFalse($result);
    }

    public function testIsEnabledReturnsFalseForMissingFlag(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => json_encode(['other-flag' => true]),
            'status' => 200,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);
        $result = $client->isEnabled('missing-flag', []);

        $this->assertFalse($result);
    }

    public function testEvaluateManyReturnsSubsetOfFlags(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => json_encode(['flag-a' => true, 'flag-b' => false, 'flag-c' => true]),
            'status' => 200,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);
        $result = $client->evaluateMany(['flag-a', 'flag-b'], ['userId' => 'user-123']);

        $this->assertSame(['flag-a' => true, 'flag-b' => false], $result);
    }

    public function testIsEnabledSafeReturnsFalseOnNetworkError(): void
    {
        $mockCurl = function (string $url, array $headers, string $body): array {
            throw new \FlagForge\FlagForgeException('FlagForge cURL error: connection refused');
        };

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);
        $result = $client->isEnabledSafe('some-flag', ['userId' => 'user-123']);

        $this->assertFalse($result);
    }

    public function testIsEnabledThrowsOnHttpError(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => 'Unauthorized',
            'status' => 401,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);

        try {
            $client->isEnabled('some-flag', []);
            $this->fail('Expected FlagForgeException not thrown');
        } catch (\FlagForge\FlagForgeException $e) {
            $this->assertStringContainsString('status 401', $e->getMessage());
            $this->assertSame(401, $e->getHttpStatusCode());
        }
    }

    public function testIsEnabledThrowsOnInvalidJson(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => 'not-json',
            'status' => 200,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);

        $this->expectException(\FlagForge\FlagForgeException::class);
        $this->expectExceptionMessageMatches('/invalid JSON/');
        $client->isEnabled('some-flag', []);
    }

    public function testIsEnabledSafeReturnsFalseOnHttpError(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => 'Server Error',
            'status' => 500,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);
        $result = $client->isEnabledSafe('some-flag', []);

        $this->assertFalse($result);
    }

    public function testIsEnabledSafeReturnsFalseOnInvalidJson(): void
    {
        $mockCurl = fn(string $url, array $headers, string $body): array => [
            'body'   => 'not-valid-json',
            'status' => 200,
        ];

        $client = new FlagForgeClient(['host' => 'https://flagforge.example.com', 'api_key' => 'ff_test'], $mockCurl);
        $result = $client->isEnabledSafe('some-flag', []);

        $this->assertFalse($result);
    }
}
