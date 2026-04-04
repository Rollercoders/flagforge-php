# flagforge-php — Design Spec

**Date:** 2026-04-04
**Repository:** `~/Projects/misc/flagforge-php`
**Published to:** Packagist
**Requires:** PHP 8.1+, ext-curl

---

## Overview

A vanilla PHP client library for consuming FlagForge feature flags. Read-only — no flag management. Zero external dependencies, uses cURL for HTTP calls. Works with any PHP web framework or plain PHP.

**Prerequisite:** Requires `POST /api/evaluate/all` endpoint on the FlagForge server (see flagforge server spec).

---

## Project Structure

```
flagforge-php/
├── src/
│   ├── FlagForgeClient.php
│   └── FlagForgeException.php
├── tests/
│   └── FlagForgeClientTest.php
├── composer.json
└── README.md
```

---

## Client API

```php
$client = new FlagForgeClient([
    'host'    => 'https://flagforge.myapp.com',
    'api_key' => 'ff_xxxx',
    'timeout' => 5,  // seconds, optional — default: 5
]);

// Single flag — throws FlagForgeException on error
$enabled = $client->isEnabled('new-dashboard', [
    'userId'     => 'user-123',
    'attributes' => ['plan' => 'premium'],
]);

// Single flag — returns false on error (no exception)
$enabled = $client->isEnabledSafe('new-dashboard', [
    'userId' => 'user-123',
]);

// Multiple flags
$results = $client->evaluateMany(['flag-a', 'flag-b'], [
    'userId' => 'user-123',
]);
// Returns: ['flag-a' => true, 'flag-b' => false]

// All flags for the environment
$results = $client->evaluateAll([
    'userId' => 'user-123',
]);
```

Context array fields (`userId`, `attributes`) are always optional.

---

## Error Handling

- `FlagForgeException` thrown on: cURL error, non-2xx HTTP response, invalid JSON response
- `isEnabledSafe()` catches all exceptions and returns `false`
- `evaluateMany()` and `evaluateAll()` always throw on error — callers handle exceptions explicitly

---

## Caching

No built-in cache. PHP share-nothing model means each request makes its own HTTP call. Users can wrap calls with their preferred cache (APCu, Redis, etc.).

---

## composer.json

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
  }
}
```

---

## Testing

- PHPUnit 11
- HTTP mocked via a mock cURL handler injected into the client
- Test cases: successful evaluation, network error, HTTP 4xx/5xx, invalid JSON, `isEnabledSafe` fallback

---

## Out of Scope

- Flag management (create/update/delete)
- Built-in caching
- Laravel / Symfony integrations
