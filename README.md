# flagforge-php

PHP client for [FlagForge](https://flagforge.dev) feature flags. Zero external dependencies, uses cURL.

## Installazione

```bash
composer require flagforge/flagforge-php
```

## Utilizzo

### Inizializzazione

```php
use FlagForge\FlagForgeClient;

$client = new FlagForgeClient([
    'host'    => 'https://flagforge.myapp.com',
    'api_key' => 'ff_xxxx',
    'timeout' => 5, // opzionale, default 5 secondi
]);
```

### isEnabled

Verifica se un feature flag è abilitato per un utente con attributi opzionali. Lancia `FlagForgeException` in caso di errore.

```php
$enabled = $client->isEnabled('new-dashboard', [
    'userId'     => 'user-123',
    'attributes' => ['plan' => 'premium'],
]);

if ($enabled) {
    // mostra la nuova dashboard
}
```

### isEnabledSafe

Come `isEnabled`, ma restituisce `false` invece di lanciare un'eccezione in caso di errore.

```php
$enabled = $client->isEnabledSafe('new-dashboard', ['userId' => 'user-123']);

if ($enabled) {
    // mostra la nuova dashboard
}
```

### evaluateMany

Valuta più flag contemporaneamente per un utente. Restituisce un array associativo `flag => bool`.

```php
$results = $client->evaluateMany(['flag-a', 'flag-b'], ['userId' => 'user-123']);
// Returns: ['flag-a' => true, 'flag-b' => false]

foreach ($results as $flag => $enabled) {
    echo "$flag: " . ($enabled ? 'ON' : 'OFF') . PHP_EOL;
}
```

### evaluateAll

Valuta tutti i flag disponibili per un utente. Restituisce un array associativo `flag => bool`.

```php
$results = $client->evaluateAll(['userId' => 'user-123']);

foreach ($results as $flag => $enabled) {
    echo "$flag: " . ($enabled ? 'ON' : 'OFF') . PHP_EOL;
}
```

## Gestione errori

La classe `FlagForge\FlagForgeException` viene lanciata da `isEnabled` e `evaluateMany`/`evaluateAll` nei seguenti casi:

- Errore di connessione (cURL)
- Risposta HTTP non valida dal server
- Risposta JSON malformata

Usa `isEnabledSafe` per evitare eccezioni nei punti critici dell'applicazione:

```php
use FlagForge\FlagForgeException;

try {
    $enabled = $client->isEnabled('new-dashboard', ['userId' => 'user-123']);
} catch (FlagForgeException $e) {
    // gestisci l'errore
    error_log('FlagForge error: ' . $e->getMessage());
    $enabled = false;
}
```

## Requisiti

- PHP 8.1+
- ext-curl
