# SeAT Industry Planner

A SeAT 5 package for EVE Online manufacturing planning. It adds a permission-controlled **Industry Planner** page, imports CCP Static Data Export (SDE) blueprint recipes, calculates manufacturing materials with Material Efficiency (ME), combines multi-product orders, and builds a stock-aware shopping list with ISK estimates.

## Current scope

- Blueprint/product search for published manufactured items.
- Multiple products and run counts in one calculation.
- Manufacturing material requirements with ME (0–10).
- Combined material totals and stock deduction in the shopping list.
- Indicative material costs, user-entered sales prices, job fee and profit estimate.
- CSV export and clipboard shopping list.
- A manual SDE import command: `php artisan seatindy:sync-sde`.

## Requirements

- SeAT 5.x (Laravel 10) and PHP 8.2+
- MariaDB/MySQL database
- Outbound HTTPS from the SeAT application container to CCP SDE and ESI endpoints

## Install in SeAT Docker

The standard SeAT Docker `SEAT_PLUGINS` mechanism installs Composer packages. The package must first be published/tagged on Packagist for the normal Docker flow to resolve it.

After Packagist publication, add this to `/opt/seat-docker/.env`:

```dotenv
SEAT_PLUGINS=cpt-treeds/seat-indy
```

Preserve any other package names already in your `SEAT_PLUGINS` value, separated by commas. Recreate the SeAT 5 stack using the compose files you normally run, for example:

```bash
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml up -d
```

For development before Packagist publication, add this VCS repository to the SeAT application's Composer repositories and require `cpt-treeds/seat-indy:dev-main`. Do not replace your existing Composer repositories.

## First-time setup

Run migrations and import the game data from the SeAT application container:

```bash
php artisan migrate
php artisan seatindy:sync-sde
```

The importer downloads CCP's current SDE HTTP JSONL tables for item types and blueprints, then stores the published item names and manufacturing/reaction recipes in the SeAT database. It is also registered in Laravel's scheduler to refresh daily at 03:20 server time.

The ESI market price endpoint is cached for 30 minutes. Its adjusted/average prices are global indicative values, not Jita/Amarr regional order-book prices. The job fee is currently a manual input; facility tax, system cost index, structure bonuses, taxes and invention probability are not yet modeled.

## Permissions

Grant the global **Access the Industry Planner** permission to the SeAT roles that should use the calculator. The sidebar entry is hidden and the routes are blocked unless the permission is granted.

## Data sources

- CCP Static Data Export: https://developers.eveonline.com/docs/services/static-data/
- SDE over HTTP: https://developers.eveonline.com/blog/the-sde-over-http-static-data-dynamically
- ESI market prices: https://esi.evetech.net/latest/markets/prices/

The plugin is an independent community project and is not affiliated with or endorsed by CCP Games.
