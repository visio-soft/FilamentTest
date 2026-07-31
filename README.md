# FilamentTest

Reusable Playwright browser-test library for Laravel applications using Filament 4 or 5. It contains no Zone business logic.

## Setup

```sh
composer require --dev visiosoft/filament-test
php artisan vendor:publish --tag=filament-test-config
```

## Usage

```php
use Modules\FilamentTest\Testing\FilamentTestEngine;

$engine = new FilamentTestEngine;
$engine->registerPanel('Admin', 'admin', 'admin@example.com', 'password');
$engine->boot();

try {
    $engine->runPanel('Admin');
} finally {
    $engine->teardown();
}
```

Requires Node.js and Chromium. `registerPanel()` accepts tenant route parameters and excluded route fragments; `CrudConfigRepository` loads CRUD fixtures.

## Configuration

| Environment variable                   | Default                 | Purpose                                         |
| -------------------------------------- | ----------------------- | ----------------------------------------------- |
| `FILAMENT_TEST_BASE_URL`               | `APP_URL`               | Application URL tested by Playwright            |
| `FILAMENT_TEST_TIMEOUT_MS`             | `60000`                 | Playwright process timeout                      |
| `FILAMENT_TEST_NAVIGATION_TIMEOUT_MS`  | `20000`                 | Page navigation and authenticated-state timeout |
| `FILAMENT_TEST_IGNORE_HTTPS_ERRORS`    | `true`                  | Accept local/self-signed TLS certificates       |
| `FILAMENT_TEST_AUTHENTICATED_SELECTOR` | `.fi-user-menu-trigger` | Selector proving Filament login succeeded       |

Credentials are passed by the consuming project and are never read or stored by this package.
