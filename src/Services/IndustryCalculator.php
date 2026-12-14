<?php

namespace CptTreeds\SeatIndy\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IndustryCalculator
{
    private array $materials = [];
    private array $production = [];
    private float $estimatedItemValue = 0.0;
    private float $jobFee = 0.0;
    private array $prices = [];
    private int $blueprintMe = 0;
    private float $structureMe = 0.0;
    private float $rigMe = 0.0;
    private bool $buildComponents = true;
    private float $systemIndex = 0.0;
    private float $structureJobBonus = 0.0;
    private float $facilityTax = 0.0;
    private float $sccSurcharge = 0.04;
    private float $alphaTax = 0.0;

    public function calculate(
        array $items,
        int $me,
        array $prices,
        float $systemIndex,
        float $structureMe,
        float $rigMe,
        float $structureJobBonus,
        float $facilityTax,
        bool $buildComponents = true,
        float $sccSurcharge = 0.04,
        float $alphaTax = 0.0
    ): array {
        $this->materials = [];
        $this->production = [];
        $this->estimatedItemValue = 0.0;
        $this->jobFee = 0.0;
        $this->prices = $prices;
        $this->blueprintMe = max(0, min(10, $me));
        $this->structureMe = max(0, $structureMe);
        $this->rigMe = max(0, $rigMe);
        $this->buildComponents = $buildComponents;
        $this->systemIndex = max(0, $systemIndex);
        $this->structureJobBonus = max(0, min(100, $structureJobBonus));
        $this->facilityTax = max(0, $facilityTax);
        $this->sccSurcharge = max(0, $sccSurcharge);
        $this->alphaTax = max(0, $alphaTax);

        foreach ($items as $line) {
            $this->buildJob(
                (int) $line['blueprint_type_id'],
                (int) $line['product_type_id'],
                max(1, (int) $line['runs']),
                true,
                []
            );
        }

        $materials = array_values($this->materials);
        usort($materials, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        $materialCost = 0.0;
        foreach ($materials as &$material) {
            $material['cost'] = $material['quantity'] * $material['unit_price'];
            $materialCost += $material['cost'];
        }
        unset($material);

        $revenue = 0.0;
        $products = [];
        foreach ($items as $line) {
            $typeId = (int) $line['product_type_id'];
            $runs = max(1, (int) $line['runs']);
            $recipe = $this->productRecipe((int) $line['blueprint_type_id'], $typeId);
            $quantity = $runs * (int) $recipe->quantity;
            $price = (float) ($line['sell_price'] ?? 0);
            if ($price <= 0) {
                $price = (float) ($this->prices[$typeId]['buy'] ?? 0);
            }
            $type = DB::table('seat_indy_types')->where('type_id', $typeId)->first();
            $blueprint = DB::table('seat_indy_types')->where('type_id', (int) $line['blueprint_type_id'])->first();
            $products[] = [
                'type_id' => $typeId,
                'name' => $type->name ?? "Type {$typeId}",
                'blueprint_type_id' => (int) $line['blueprint_type_id'],
                'blueprint_name' => $blueprint->name ?? "Blueprint {$line['blueprint_type_id']}",
                'runs' => $runs,
                'quantity_per_run' => (int) $recipe->quantity,
                'total_quantity' => $quantity,
                'sell_price' => $price,
                'revenue' => $quantity * $price,
            ];
            $revenue += $quantity * $price;
        }

        return [
            'products' => $products,
            'production' => array_values($this->production),
            'materials' => $materials,
            'material_cost' => $materialCost,
            'estimated_item_value' => $this->estimatedItemValue,
            'job_fee' => $this->jobFee,
            'total_cost' => $materialCost + $this->jobFee,
            'revenue' => $revenue,
            'profit' => $revenue - $materialCost - $this->jobFee,
            'system_cost_index' => $this->systemIndex,
            'structure_me_bonus' => $this->structureMe,
            'rig_me_bonus' => $this->rigMe,
            'structure_job_cost_bonus' => $this->structureJobBonus,
            'facility_tax' => $this->facilityTax,
            'scc_surcharge' => $this->sccSurcharge,
            'alpha_tax' => $this->alphaTax,
            'price_source' => 'Jita IV - Moon 4 regional orders; CCP adjusted prices for EIV',
            'me' => $this->blueprintMe,
        ];
    }

    private function buildJob(int $blueprintId, int $productId, int $runs, bool $isRoot, array $path): void
    {
        if (isset($path[$productId])) {
            throw ValidationException::withMessages([
                'items' => ["Circular manufacturing recipe detected for type {$productId}."],
            ]);
        }

        $recipe = $this->productRecipe($blueprintId, $productId);
        $path[$productId] = true;
        $key = $blueprintId . ':' . $productId;

        if (! isset($this->production[$key])) {
            $type = DB::table('seat_indy_types')->where('type_id', $productId)->first();
            $blueprint = DB::table('seat_indy_types')->where('type_id', $blueprintId)->first();
            $this->production[$key] = [
                'blueprint_type_id' => $blueprintId,
                'blueprint_name' => $blueprint->name ?? "Blueprint {$blueprintId}",
                'product_type_id' => $productId,
                'product_name' => $type->name ?? "Type {$productId}",
                'runs' => 0,
                'output_quantity' => 0,
                'root' => $isRoot,
            ];
        }
        $this->production[$key]['runs'] += $runs;
        $this->production[$key]['output_quantity'] += $runs * (int) $recipe->quantity;

        $baseMaterials = DB::table('seat_indy_blueprint_materials')
            ->where('blueprint_type_id', $blueprintId)
            ->where('activity', 'manufacturing')
            ->get();

        $effectiveReduction = 1 - (
            (1 - $this->blueprintMe / 100)
            * (1 - $this->structureMe / 100)
            * (1 - $this->rigMe / 100)
        );

        $jobEiv = 0.0;
        foreach ($baseMaterials as $material) {
            $typeId = (int) $material->type_id;
            $baseQuantity = (int) $material->quantity;
            $adjustedPrice = (float) ($this->prices[$typeId]['adjusted'] ?? 0);
            $jobEiv += $baseQuantity * $runs * $adjustedPrice;
            $required = max($runs, (int) ceil($baseQuantity * $runs * (1 - $effectiveReduction)));

            $childRecipe = $this->buildComponents
                ? DB::table('seat_indy_blueprint_products')
                    ->where('type_id', $typeId)
                    ->where('activity', 'manufacturing')
                    ->orderBy('blueprint_type_id')
                    ->first()
                : null;

            if ($childRecipe && ! isset($path[$typeId])) {
                $childRuns = (int) ceil($required / max(1, (int) $childRecipe->quantity));
                $this->buildJob((int) $childRecipe->blueprint_type_id, $typeId, $childRuns, false, $path);
                continue;
            }

            if (! isset($this->materials[$typeId])) {
                $type = DB::table('seat_indy_types')->where('type_id', $typeId)->first();
                $this->materials[$typeId] = [
                    'type_id' => $typeId,
                    'name' => $type->name ?? "Type {$typeId}",
                    'quantity' => 0,
                    'unit_price' => (float) ($this->prices[$typeId]['sell'] ?? 0),
                    'market_buy' => (float) ($this->prices[$typeId]['buy'] ?? 0),
                    'adjusted_price' => $adjustedPrice,
                ];
            }
            $this->materials[$typeId]['quantity'] += $required;
        }

        $this->estimatedItemValue += $jobEiv;
        $grossIndexCost = $jobEiv * $this->systemIndex * (1 - $this->structureJobBonus / 100);
        $facilityFee = $jobEiv * $this->facilityTax;
        $sccFee = $jobEiv * $this->sccSurcharge;
        $alphaFee = $jobEiv * $this->alphaTax;
        $this->jobFee += floor($grossIndexCost)
            + floor($facilityFee)
            + floor($sccFee)
            + floor($alphaFee);
    }

    private function productRecipe(int $blueprintId, int $productId): object
    {
        $recipe = DB::table('seat_indy_blueprint_products')
            ->where('blueprint_type_id', $blueprintId)
            ->where('activity', 'manufacturing')
            ->where('type_id', $productId)
            ->first();

        if (! $recipe) {
            throw ValidationException::withMessages([
                'items' => ["No manufacturing recipe exists for product type {$productId}."],
            ]);
        }

        return $recipe;
    }
}
