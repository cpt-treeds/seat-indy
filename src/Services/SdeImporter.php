<?php

namespace CptTreeds\SeatIndy\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class SdeImporter
{
    private const BASE_URL = 'https://sde.evetech.net/tranquility/latest';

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
            throw new RuntimeException('Unable to allocate temporary files for the SDE import.');
        }

        try {
            $client->get(self::BASE_URL . '/types.jsonl', ['sink' => $typesFile]);
            $client->get(self::BASE_URL . '/blueprints.jsonl', ['sink' => $blueprintsFile]);

            $counts = ['types' => 0, 'blueprints' => 0, 'materials' => 0, 'products' => 0];

            DB::transaction(function () use ($typesFile, $blueprintsFile, &$counts): void {
                DB::table('seat_indy_blueprint_materials')->delete();
                DB::table('seat_indy_blueprint_products')->delete();
                DB::table('seat_indy_blueprints')->delete();
                DB::table('seat_indy_types')->delete();

                $this->readJsonLines($typesFile, function (array $row) use (&$counts): void {
                    $id = (int) ($row['typeID'] ?? 0);
                    $nameValue = $row['name'] ?? null;
                    $name = is_array($nameValue)
                        ? ($nameValue['en'] ?? reset($nameValue))
                        : $nameValue;

                    if ($id < 1 || ! is_string($name) || $name === '') {
                        return;
                    }

                    DB::table('seat_indy_types')->insertOrIgnore([
                        'type_id' => $id,
                        'name' => $name,
                        'group_id' => isset($row['groupID']) ? (int) $row['groupID'] : null,
                        'published' => (bool) ($row['published'] ?? false),
                    ]);
                    $counts['types']++;
                });

                $this->readJsonLines($blueprintsFile, function (array $row) use (&$counts): void {
                    $blueprintId = (int) ($row['blueprintTypeID'] ?? $row['typeID'] ?? 0);
                    $activities = $row['activities'] ?? [];

                    if ($blueprintId < 1 || ! is_array($activities)) {
                        return;
                    }

                    $hasManufacturing = false;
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

                        $hasManufacturing = true;
                        foreach ($materials as $material) {
                            $typeId = (int) ($material['typeID'] ?? 0);
                            $quantity = (int) ($material['quantity'] ?? 0);
                            if ($typeId > 0 && $quantity > 0) {
                                DB::table('seat_indy_blueprint_materials')->insert([
                                    'blueprint_type_id' => $blueprintId,
                                    'activity' => $activity,
                                    'type_id' => $typeId,
                                    'quantity' => $quantity,
                                ]);
                                $counts['materials']++;
                            }
                        }

                        foreach ($products as $product) {
                            $typeId = (int) ($product['typeID'] ?? 0);
                            $quantity = (int) ($product['quantity'] ?? 0);
                            if ($typeId > 0 && $quantity > 0) {
                                DB::table('seat_indy_blueprint_products')->insert([
                                    'blueprint_type_id' => $blueprintId,
                                    'activity' => $activity,
                                    'type_id' => $typeId,
                                    'quantity' => $quantity,
                                ]);
                                $counts['products']++;
                            }
                        }
                    }

                    if ($hasManufacturing) {
                        DB::table('seat_indy_blueprints')->insertOrIgnore([
                            'blueprint_type_id' => $blueprintId,
                        ]);
                        $counts['blueprints']++;
                    }
                });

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
