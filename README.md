# SeAT Industry Planner

A SeAT 5 package for EVE Online manufacturing planning. It adds a permission-controlled **Industry Planner** page, imports CCP Static Data Export (SDE) blueprint recipes, calculates manufacturing materials with Material Efficiency (ME), combines multi-product orders, and builds a stock-aware shopping list with ISK estimates.

## Current scope

- Blueprint/product search for published manufactured items.
- Multiple products and run counts in one calculation.
- Recursive manufacturing: optionally expand intermediate components into their own blueprint jobs and raw materials.
- Manufacturing material requirements with blueprint ME plus manually configured structure and rig ME bonuses.
- Combined raw-material totals and stock deduction in the shopping list.
- Jita IV - Moon 4 best buy/sell order prices, cached for five minutes.
- CCP adjusted-price Estimated Item Value (EIV) and live ESI manufacturing system cost index.
- Manufacturing job installation estimates including structure job-cost reduction, facility tax, SCC surcharge and optional Alpha clone tax.
- Production chain breakdown, sales revenue, total cost and estimated profit.
- CSV export and clipboard shopping list.
- A manual SDE import command: `php artisan seatindy:sync-sde`.

## Requirements

- SeAT 5.x (Laravel 10) and PHP 8.1+
- MariaDB/MySQL database
- Outbound HTTPS from the SeAT application container to CCP SDE and ESI endpoints

## Install in SeAT Docker

The standard SeAT Docker `SEAT_PLUGINS` mechanism installs Composer packages. The package must first be registered on Packagist and have a tagged release for the normal Docker flow to resolve it. The SeAT Docker entrypoint installs names listed in `SEAT_PLUGINS` using Composer.

To create a version tag, open GitHub Actions → **Publish release** → **Run workflow**, and enter a semantic version such as `0.1.0`. Then register `https://github.com/cpt-treeds/seat-indy` as a package on Packagist and enable its GitHub webhook/update integration. Packagist registration requires the repository owner's Packagist account; it cannot be completed by a repository commit.

After Packagist has indexed the release, add this to `/opt/seat-docker/.env`:

```dotenv
SEAT_PLUGINS=cpt-treeds/seat-indy
```

Preserve any other package names already in your `SEAT_PLUGINS` value, separated by commas. For a pinned release, use `SEAT_PLUGINS=cpt-treeds/seat-indy:^0.1` (or the exact Packagist version). Recreate the SeAT 5 stack using the compose files you normally run, for example:

```bash
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml up -d
```

For development before Packagist publication, add this VCS repository to the SeAT application's Composer repositories and require `cpt-treeds/seat-indy:dev-main`. Do not replace your existing Composer repositories.

## First-time setup

Run migrations and import the game data from the SeAT application container:

```bash
php artisan migrate
php artisan db:seed --class="Seat\\Services\\Database\\Seeders\\PluginDatabaseSeeder"
php artisan seatindy:sync-sde
```

The importer downloads CCP's current SDE HTTP JSONL tables for item types and blueprints, then stores the published item names and manufacturing/reaction recipes in the SeAT database. The daily 03:20 SDE refresh is registered through SeAT's native schedule seeder (not a hard-coded Laravel schedule closure). After installing or upgrading the plugin, run the SeAT plugin schedule seeder shown above so the task is added to SeAT's managed scheduler. It can then be viewed and managed alongside other scheduled SeAT tasks.

Jita market prices use the best buy and sell orders at Jita IV - Moon 4 in The Forge (region 10000002, station 60003760); order-book data is cached for five minutes. CCP adjusted prices are used for EIV, and the manufacturing system cost index is loaded from ESI and cached for 30 minutes.

The cost estimate follows the EVE industry quote model: EIV multiplied by the system cost index after the entered structure job-cost reduction, plus facility tax, the 4% SCC surcharge and optional Alpha clone tax. NPC stations have a 0.25% facility tax; player structures use the rate configured by their owner. Enter the real facility values from your structure's Industry Service settings. The default solar system ID is Jita (30000142).

Structure ME and rig ME bonuses are manual inputs because bonuses vary by structure type, rig family, rig tier and system security. The same ME and structure inputs are applied to every blueprint in a recursive chain; this first implementation does not read a character's individual blueprint ME/TE or automatically infer fitted rigs. TE/time calculations, invention probability, market transaction taxes and hauling costs are not yet modeled. ESI market orders are best visible order prices, not a guarantee of executable volume for a large shopping list.

## Permissions

Grant the global **Access the Industry Planner** permission to the SeAT roles that should use the calculator. The sidebar entry is hidden and the routes are blocked unless the permission is granted.

## Data sources

- CCP Static Data Export: https://developers.eveonline.com/docs/services/static-data/
- SDE over HTTP: https://developers.eveonline.com/blog/the-sde-over-http-static-data-dynamically
- ESI market prices: https://esi.evetech.net/latest/markets/prices/

The plugin is an independent community project and is not affiliated with or endorsed by CCP Games.
