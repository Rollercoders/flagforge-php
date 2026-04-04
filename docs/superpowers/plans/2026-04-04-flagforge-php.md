# flagforge-php Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Creare una libreria PHP vanilla per consumare feature flag da FlagForge via cURL, senza dipendenze esterne, pubblicabile su Packagist.

**Architecture:** Un singolo client (`FlagForgeClient`) che esegue richieste HTTP a `POST /api/evaluate/all` usando cURL nativo. Un'eccezione custom (`FlagForgeException`) copre tutti gli errori. Il cURL handler è iniettabile per permettere il mocking nei test.

**Tech Stack:** PHP 8.1+, ext-curl, PHPUnit 11

---

## File Map

| File | Responsabilità |
|------|---------------|
| `composer.json` | Dipendenze, autoload PSR-4, metadati Packagist |
| `src/FlagForgeException.php` | Eccezione custom, nessuna logica |
| `src/FlagForgeClient.php` | Logica client: costruzione request, esecuzione cURL, parsing risposta |
| `tests/FlagForgeClientTest.php` | Test PHPUnit con cURL mockato |

---

### Task 1: Scaffolding del progetto

**Files:**
- Create: `composer.json`
- Create: `src/FlagForgeException.php`

- [ ] **Step 1: Crea `composer.json`**

```json
{
  "name": "flagforge/flagforge-php",
  "description": "PHP client for FlagForge feature flagging",
  "type": "library",
  "require": {
    "php": ">=8.1",
    "ext-curl": "*"
  },
  "require-dev": {
    "phpunit/phpunit": "^11"
  },
  "autoload": {
    "psr-4": { "FlagForge\\": "src/" }
  },
  "autoload-dev": {
    "psr-4": { "FlagForge\\Tests\\": "tests/" }
  }
}
```

- [ ] **Step 2: Installa le dipendenze di sviluppo**

```bash
composer install
```

Output atteso: cartella `vendor/` creata, `vendor/bin/phpunit` disponibile.

- [ ] **Step 3: Crea `src/FlagForgeException.php`**

```php
<?php

declare(strict_types=1);

namespace FlagForge;

class FlagForgeException extends \RuntimeException {}
```

- [ ] **Step 4: Verifica autoload**

```bash
php -r "require 'vendor/autoload.php'; new FlagForge\FlagForgeException('test'); echo 'OK';"
```

Output atteso: `OK`

- [ ] **Step 5: Commit**

```bash
git init
git add composer.json composer.lock src/FlagForgeException.php
git commit -m "feat: scaffolding progetto e FlagForgeException"
```

---

### Task 2: Struttura base di FlagForgeClient

**Files:**
- Create: `src/FlagForgeClient.php`
- Create: `tests/FlagForgeClientTest.php`

- [ ] **Step 1: Scrivi il test fallimentare per il costruttore**

Crea `tests/FlagForgeClientTest.php`:

```php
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
```

- [ ] **Step 2: Esegui il test per verificare che fallisca**

```bash
vendor/bin/phpunit tests/FlagForgeClientTest.php --testdox
```

Output atteso: `FAIL` — `Class "FlagForge\FlagForgeClient" not found`

- [ ] **Step 3: Crea `src/FlagForgeClient.php` con costruttore minimale**

```php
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
```

- [ ] **Step 4: Esegui il test per verificare che passi**

```bash
vendor/bin/phpunit tests/FlagForgeClientTest.php --testdox
```

Output atteso: `PASS`

- [ ] **Step 5: Commit**

```bash
git add src/FlagForgeClient.php tests/FlagForgeClientTest.php
git commit -m "feat: struttura base FlagForgeClient con costruttore"
```

---

### Task 3: Mock cURL e metodo `evaluateAll`

Il client accetta un callable `$curlHandler` opzionale nel costruttore per permettere il mocking nei test. Firma: `fn(string $url, array $headers, string $body): array{body: string, status: int}`.

**Files:**
- Modify: `src/FlagForgeClient.php`
- Modify: `tests/FlagForgeClientTest.php`

- [ ] **Step 1: Scrivi il test fallimentare per `evaluateAll`**

Aggiungi in `tests/FlagForgeClientTest.php` dentro la classe:

```php
    public function testEvaluateAllReturnsFlags(): void
    {
        $mockCurl = function (string $url, array $headers, string $body): array {
            $this->assertStringEndsWith('/api/evaluate/all', $url);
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
```

- [ ] **Step 2: Esegui il test per verificare che fallisca**

```bash
vendor/bin/phpunit tests/FlagForgeClientTest.php --filter testEvaluateAllReturnsFlags --testdox
```

Output atteso: `FAIL`

- [ ] **Step 3: Riscrivi `src/FlagForgeClient.php` con cURL handler e `evaluateAll`**

```php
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

    /** @param array<string, mixed> $context */
    private function request(array $context): array
    {
        $url     = $this->host . '/api/evaluate/all';
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];
        $body    = json_encode($context);

        $response = ($this->curlHandler)($url, $headers, $body);

        if ($response['status'] < 200 || $response['status'] >= 300) {
            throw new FlagForgeException(
                'FlagForge HTTP error: status ' . $response['status']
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
```

- [ ] **Step 4: Esegui i test per verificare che passino**

```bash
vendor/bin/phpunit tests/FlagForgeClientTest.php --testdox
```

Output atteso: tutti i test `PASS`

- [ ] **Step 5: Commit**

```bash
git add src/FlagForgeClient.php tests/FlagForgeClientTest.php
git commit -m "feat: evaluateAll con cURL handler iniettabile"
```

---

### Task 4: Metodi `isEnabled` e `evaluateMany`

**Files:**
- Modify: `src/FlagForgeClient.php`
- Modify: `tests/FlagForgeClientTest.php`

- [ ] **Step 1: Scrivi i test fallimentari**

Aggiungi in `tests/FlagForgeClientTest.php`:

```php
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
```

- [ ] **Step 2: Esegui i test per verificare che falliscano**

```bash
vendor/bin/phpunit tests/FlagForgeClientTest.php --testdox
```

Output atteso: 3 nuovi test `FAIL`

- [ ] **Step 3: Aggiungi `isEnabled` e `evaluateMany` in `FlagForgeClient.php`**

Aggiungi questi metodi dopo `evaluateAll`:

```php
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
```

- [ ] **Step 4: Esegui i test per verificare che passino**

```bash
vendor/bin/phpunit tests/FlagForgeClientTest.php --testdox
```

Output atteso: tutti i test `PASS`

- [ ] **Step 5: Commit**

```bash
git add src/FlagForgeClient.php tests/FlagForgeClientTest.php
git commit -m "feat: aggiunge isEnabled e evaluateMany"
```

---

### Task 5: Metodo `isEnabledSafe` e test gestione errori

**Files:**
- Modify: `src/FlagForgeClient.php`
- Modify: `tests/FlagForgeClientTest.php`

- [ ] **Step 1: Scrivi i test fallimentari**

Aggiungi in `tests/FlagForgeClientTest.php`:

```php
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

        $this->expectException(\FlagForge\FlagForgeException::class);
        $this->expectExceptionMessageMatches('/status 401/');
        $client->isEnabled('some-flag', []);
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
```

- [ ] **Step 2: Esegui i test per verificare che falliscano**

```bash
vendor/bin/phpunit tests/FlagForgeClientTest.php --testdox
```

Output atteso: 4 nuovi test `FAIL`

- [ ] **Step 3: Aggiungi `isEnabledSafe` in `FlagForgeClient.php`**

Aggiungi questo metodo dopo `isEnabled`:

```php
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
```

- [ ] **Step 4: Esegui i test per verificare che passino**

```bash
vendor/bin/phpunit tests/FlagForgeClientTest.php --testdox
```

Output atteso: tutti i test `PASS`

- [ ] **Step 5: Commit**

```bash
git add src/FlagForgeClient.php tests/FlagForgeClientTest.php
git commit -m "feat: aggiunge isEnabledSafe e test gestione errori"
```

---

### Task 6: README.md

**Files:**
- Create: `README.md`

- [ ] **Step 1: Crea `README.md`**

Contenuto:

```
# flagforge-php

PHP client per FlagForge feature flags. Zero dipendenze esterne, usa cURL nativo.

## Installazione

    composer require flagforge/flagforge-php

## Utilizzo

    use FlagForge\FlagForgeClient;
    use FlagForge\FlagForgeException;

    $client = new FlagForgeClient([
        'host'    => 'https://flagforge.myapp.com',
        'api_key' => 'ff_xxxx',
        'timeout' => 5,
    ]);

    $enabled = $client->isEnabled('new-dashboard', [
        'userId'     => 'user-123',
        'attributes' => ['plan' => 'premium'],
    ]);

    $enabled = $client->isEnabledSafe('new-dashboard', ['userId' => 'user-123']);

    $results = $client->evaluateMany(['flag-a', 'flag-b'], ['userId' => 'user-123']);

    $results = $client->evaluateAll(['userId' => 'user-123']);

## Gestione errori

FlagForgeException viene lanciata in caso di:
- Errore cURL (rete non raggiungibile, timeout)
- Risposta HTTP non 2xx
- JSON non valido nella risposta

Usa isEnabledSafe() per ottenere false silenziosamente.

## Requisiti

- PHP 8.1+
- ext-curl
```

- [ ] **Step 2: Commit**

```bash
git add README.md
git commit -m "docs: aggiunge README con esempi di utilizzo"
```

---

### Task 7: Verifica finale

- [ ] **Step 1: Esegui la suite completa dei test**

```bash
vendor/bin/phpunit tests/ --testdox
```

Output atteso: tutti i test `PASS`, nessun warning.

- [ ] **Step 2: Verifica che l'autoload funzioni**

```bash
php -r "require 'vendor/autoload.php'; echo 'Autoload OK' . PHP_EOL;"
```

Output atteso: `Autoload OK`

- [ ] **Step 3: Verifica la struttura del progetto**

```bash
find . -not -path './vendor/*' -not -path './.git/*' -type f | sort
```

Output atteso minimo:
```
./README.md
./composer.json
./composer.lock
./src/FlagForgeClient.php
./src/FlagForgeException.php
./tests/FlagForgeClientTest.php
```
