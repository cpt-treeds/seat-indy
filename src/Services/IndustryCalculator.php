<?php

namespace CptTreeds\SeatIndy\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IndustryCalculator
{
    /**
     * Calculate an order containing one or more manufacturing products.
     *
     * @param array<int, array{blueprint_type_id:int, product_type_id:int, runs:int, sell_price?:float}> $items
     */
    public function calculate(array $items, int $me, float $jobFee, array $prices): array
    {
        $me = max(0, min(10, $me));
        $materials = [];
        $products = [];

        foreach ($items as $line) {
            $blueprintId = (int) $line['blueprint_type_id'];
            $productId = (int) $line['product_type_id'];
            $runs = max(1, (int) $line['runs']);

            $output = DB::table('seat_indy_blueprint_products')
                ->where('blueprint_type_id', $blueprintId)
                ->where('activity', 'manufacturing')
                ->where('type_id', $productId)
                ->first();

            if (! $output) {
                throw ValidationException::withMessages([
                    'items' => ["No manufacturing recipe exists for product type {$productId}."],
                ]);
            }

            $product = DB::table('seat_indy_types')->where('type_id', $productId)->first();
            $blueprint = DB::table('seat_indy_types')->where('type_id', $blueprintId)->first();

            $totalOutput = $runs * (int) $output->quantity;
            $sellPrice = max(0, (float) ($line['sell_price'] ?? 0));

            $products[] = [
                'type_id' => $productId,
                'name' => $product->name ?? "Type {$productId}",
                'blueprint_type_id' => $blueprintId,
                'blueprint_name' => $blueprint->name ?? "Blueprint {$blueprintId}",
                'runs' => $runs,
                'quantity_per_run' => (int) $output->quantity,
                'total_quantity' => $totalOutput,
                'sell_price' => $sellPrice,
                'revenue' => $totalOutput * $sellPrice,
            ];

            $requiredMaterials = DB::table('seat_indy_blueprint_materials')
                ->where('blueprint_type_id', $blueprintId)
                ->where('activity', 'manufacturing')
                ->get();

            foreach ($requiredMaterials as $material) {
                $typeId = (int) $material->type_id;
                $baseQuantity = (int) $material->quantity;

                // EVE industry rounds the total required quantity up and applies a
                // minimum of one unit per run.
                $required = max($runs, (int) ceil($baseQuantity * $runs * (1 - ($me / 100))));

                if (! isset($materials[$typeId])) {
                    $type = DB::table('seat_indy_types')->where('type_id', $typeId)->first();
                    $materials[$typeId] = [
                        'type_id' => $typeId,
                        'name' => $type->name ?? "Type {$typeId}",
                        'quantity' => 0,
                        'unit_price' => (float) ($prices[$typeId] ?? 0),
                    ];
                }

                $materials[$typeId]['quantity'] += $required;
            }
        }

        uasort($materials, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        $materialCost = 0.0;
        foreach ($materials as &$material) {
            $material['cost'] = $material['quantity'] * $material['unit_price'];
            $materialCost += $material['cost'];
        }
        unset($material);

        $revenue = array_sum(array_column($products, 'revenue'));
        $totalCost = $materialCost + max(0, $jobFee);

        return [
            'products' => array_values($products),
            'materials' => array_values($materials),
            'material_cost' => $materialCost,
            'job_fee' => max(0, $jobFee),
            'total_cost' => $totalCost,
            'revenue' => $revenue,
            'profit' => $revenue - $totalCost,
            'price_source' => 'ESI global average/adjusted price reference',
            'me' => $me,
        ];
    }
}
