<?php

namespace CptTreeds\\SeatIndy\\Services;

use GuzzleHttp\\Client;
use Illuminate\\Support\\Facades\\DB;
use RuntimeException;
use Throwable;

class SdeImporter
{
    private const BASE_URL = 'https://sde.evetech.net/tranquility/latest';
    private const BATCH_SIZE = 500;

    public function sync(): array
    {
        $client = new Client([
            'timeout' => 180,
            'connect_timeout' => 20,
            'headers' => ['Accept-Encoding' => 'gzip'],
        ]);

        $typesFile = tempnam(sys_get_temp_dir(), 'seatindy-types-');
        $blueprintsFile = tempnam(sys_get_temp_dir(), 'seatindy-blueprints-');

        if ($typesFile === false || $blueprintsFile === false) {
            if (is_string($typesFile)) {
                @unlink($typesFile);
            }
            if (is_string($blueprintsFile)) {
                @unlink($blueprintsFile);
            }

            throw new RuntimeException('Unable to allocate temporary files for the SDE import.');
        }

        try {
            // Download both files before opening the database transaction. A network
            // failure therefore never replaces a previously imported dataset.
            $client->get(self::BASE_URL . '/types.jsonl', ['sink' => $typesFile]);
            $client->get(self::BASE_URL . '/blueprints.jsonl', ['sink' => $blueprintsFile]);

            $counts = ['types' => 0, 'blueprints' => 0, 'materials' => 0, 'products' => 0];

            DB::transaction(function () use ($typesFile, $blueprintsFile, &$counts): void {
                DB::table('seat_indy_blueprint_materials')->delete();
                DB::table('seat_indy_blueprint_products')->delete();
                DB::table('seat_indy_blueprints')->delete();
                DB::table('seat_indy_types')->delete();

                $typeBuffer = [];
                $this->readJsonLines($typesFile, function (array $row) use (&$typeBuffer, &$counts): void {
                    $id = (int) ($row['typeID'] ?? 0);
                    $nameValue = $row['name'] ?? null;
                    $name = is_array($nameValue)
                        ? ($nameValue['en'] ?? reset($nameValue))
                        : $nameValue;

                    if ($id < 1 || ! is_string($name) || $name === '') {
                        return;
                    }

                    $typeBuffer[] = [
                        'type_id' => $id,
                        'name' => $name,
                        'group_id' => isset($row['groupID']) ? (int) $row['groupID'] : null,
                        'published' => (bool) ($row['published'] ?? false),
                    ];

                    if (count($typeBuffer) >= self::BATCH_SIZE) {
                        DB::table('seat_indy_types')->insertOrIgnore($typeBuffer);
                        $counts['types'] += count($typeBuffer);
                        $typeBuffer = [];
                    }
                });

                if ($typeBuffer !== []) {
                    DB::table('seat_indy_types')->insertOrIgnore($typeBuffer);
                    $counts['types'] += count($typeBuffer);
                }

                $blueprintBuffer = [];
                $materialBuffer = [];
                $productBuffer = [];

                $flushRecipes = function () use (&$blueprintBuffer, &$materialBuffer, &$productBuffer, &$counts): void {
                    if ($blueprintBuffer !== []) {
                        DB::table('seat_indy_blueprints')->insertOrIgnore($blueprintBuffer);
                        $counts['blueprints'] += count($blueprintBuffer);
                        $blueprintBuffer = [];
                    }

                    if ($materialBuffer !== []) {
                        DB::table('seat_indy_blueprint_materials')->insert($materialBuffer);
                        $counts['materials'] += count($materialBuffer);
                        $materialBuffer = [];
                    }

                    if ($productBuffer !== []) {
                        DB::table('seat_indy_blueprint_products')->insert($productBuffer);
                        $counts['products'] += count($productBuffer);
                        $productBuffer = [];
                    }
                };

                $this->readJsonLines($blueprintsFile, function (array $row) use (
                    &$blueprintBuffer,
                    &$materialBuffer,
                    &$productBuffer,
                    $flushRecipes
                ): void {
                    $blueprintId = (int) ($row['blueprintTypeID'] ?? $row['typeID'] ?? 0);
                    $activities = $row['activities'] ?? [];

                    if ($blueprintId < 1 || ! is_array($activities)) {
                        return;
                    }

                    $hasRecipe = false;
                    foreach (['manufacturing', 'reaction'] as $activity) {
                        $definition = $activities[$activity] ?? null;
                        if (! is_array($definition)) {
                            continue;
                        }

                        $materials = $definition['materials'] ?? [];
                        $products = $definition['products'] ?? [];

                        if (! is_array($materials) || ! is_array($products) || count($products) === 0) {
                            continue;
                        }

                        $hasRecipe = true;

                        foreach ($materials as $material) {
                            $typeId = (int) ($material['typeID'] ?? 0);
                            $quantity = (int) ($material['quantity'] ?? 0);
                            if ($typeId > 0 && $quantity > 0) {
                                $materialBuffer[] = [
                                    'blueprint_type_id' => $blueprintId,
                                    'activity' => $activity,
                                    'type_id' => $typeId,
                                    'quantity' => $quantity,
                                ];
                            }
                        }

                        foreach ($products as $product) {
                            $typeId = (int) ($product['typeID'] ?? 0);
                            $quantity = (int) ($product['quantity'] ?? 0);
                            if ($typeId > 0 && $quantity > 0) {
                                $productBuffer[] = [
                                    'blueprint_type_id' => $blueprintId,
                                    'activity' => $activity,
                                    'type_id' => $typeId,
                                    'quantity' => $quantity,
                                ];
                            }
                        }

                        if (
                            count($materialBuffer) >= self::BATCH_SIZE
                            || count($productBuffer) >= self::BATCH_SIZE
                        ) {
                            // A blueprint is entered once per record, outside the activity loop.
                            $flushRecipes();
                        }
                    }

                    if ($hasRecipe) {
                        $blueprintBuffer[] = ['blueprint_type_id' => $blueprintId];
                    }

                    if (count($blueprintBuffer) >= self::BATCH_SIZE) {
                        $flushRecipes();
                    }
                });

                $flushRecipes();

                if ($counts['types'] === 0 || $counts['blueprints'] === 0) {
                    throw new RuntimeException('The SDE import returned no usable types or blueprint recipes; the previous database contents were preserved.');
                }
            }, 1);

            return $counts;
        } finally {
            @unlink($typesFile);
            @unlink($blueprintsFile);
        }
    }

    private function readJsonLines(string $path, callable $callback): void
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to read downloaded SDE file.');
        }

        try {
            while (($line = fgets($handle)) !== false) {
                if (trim($line) === '') {
                    continue;
                }

                $row = json_decode($line, true);
                if (is_array($row)) {
                    $callback($row);
                }
            }
        } catch (Throwable $exception) {
            throw $exception;
        } finally {
            fclose($handle);
        }
    }
}
