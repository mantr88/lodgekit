# Lodgekit for Filament

[![Latest Version on Packagist](https://img.shields.io/packagist/v/mantr88/lodgekit.svg?style=flat-square)](https://packagist.org/packages/mantr88/lodgekit)
[![Tests](https://img.shields.io/github/actions/workflow/status/mantr88/lodgekit/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/mantr88/lodgekit/actions/workflows/tests.yml)
[![Code style](https://img.shields.io/github/actions/workflow/status/mantr88/lodgekit/code-style.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/mantr88/lodgekit/actions/workflows/code-style.yml)

A booking engine for small lodging properties (guest houses, mini-hotels) as a Filament panel plugin: room types, units, guests, reservations with check-in and check-out, and a guarantee against double-booking a unit.

> **Status:** under development, not ready for use.

## Requirements

- PHP 8.3+
- Laravel 12 or 13
- Filament 5

## Installation

```bash
composer require mantr88/lodgekit
php artisan lodgekit:install
```

Register the plugin in your panel provider:

```php
use Lodgekit\LodgekitPlugin;

$panel->plugin(LodgekitPlugin::make());
```

## Demo data

```bash
php artisan lodgekit:demo [--force]
```

Fills an install with a property, room types, units, guests and reservations around today (arrivals, in-house, departures, overdue, cancelled), for a demo panel or screenshots. Without `--force` the command refuses to run if reservations already exist.

## Testing

```bash
composer test      # Pest
composer analyse   # PHPStan
composer test:lint # Pint
```

## Changelog

See [CHANGELOG](CHANGELOG.md).

## Contributing

See [CONTRIBUTING](.github/CONTRIBUTING.md). Domain vocabulary is defined in [GLOSSARY.md](GLOSSARY.md); architectural decisions live in [docs/adr](docs/adr).

## Security Vulnerabilities

See [our security policy](.github/SECURITY.md).

## License

The MIT License (MIT). See [License File](LICENSE.md).
