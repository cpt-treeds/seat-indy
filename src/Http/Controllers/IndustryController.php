<?php

namespace CptTreeds\\SeatIndy\\Http\\Controllers;

use CptTreeds\\SeatIndy\\Services\\IndustryCalculator;
use CptTreeds\\SeatIndy\\Services\\IndustryCostService;
use CptTreeds\\SeatIndy\\Services\\MarketPriceService;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Routing\\Controller;
use Illuminate\\Support\\Facades\\DB;

class IndustryController extends Controller
{
    public function index()
    {
        return view('seatindy::index', [
            'hasData' => DB::table('seat_indy_types')->exists(),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        if (mb_strlen($query) < 2) {
            return response()->json([]);
        }

        $matches = DB::table('seat_indy_types as types')
            ->join('seat_indy_blueprint_products as products', 'products.type_id', '=', 'types.type_id')
            ->where('products.activity', 'manufacturing')
            ->where('types.published', true)
            ->where('types.name', 'like', '%' . addcslashes($query, '%_\\\\') . '%')
            ->select([
                'types.type_id as product_type_id',
                'types.name as product_name',
                'products.blueprint_type_id',
                'products.quantity as output_quantity',
            ])
            ->orderBy('types.name')
            ->limit(20)
            ->get();

        return response()->json($matches);
    }

    public function calculate(
        Request $request,
        IndustryCalculator $calculator,
        MarketPriceService $marketPrices,
        IndustryCostService $industryCosts
    ): JsonResponse {
        $validated = $request->validate([
            'me' => ['required', 'integer', 'min:0', 'max:10'],
            'structure_me' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'rig_me' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'structure_job_bonus' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'facility_tax' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'scc_surcharge' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'alpha_tax' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'solar_system_id' => ['required', 'integer', 'min:1'],
            'build_components' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.blueprint_type_id' => ['required', 'integer', 'min:1'],
            'items.*.product_type_id' => ['required', 'integer', 'min:1'],
            'items.*.runs' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.sell_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $systemIndex = $industryCosts->manufacturingIndex((int) $validated['solar_system_id']);

        $ids = [];
        $queue = [];
        foreach ($validated['items'] as $item) {
            $queue[] = (int) $item['product_type_id'];
            $queue[] = (int) $item['blueprint_type_id'];
        }

        $seen = [];
        while ($queue !== [] && count($seen) < 10000) {
            $typeId = (int) array_pop($queue);
            if ($typeId < 1 || isset($seen[$typeId])) {
                continue;
            }
            $seen[$typeId] = true;
            $ids[] = $typeId;

            $materialIds = DB::table('seat_indy_blueprint_materials')
                ->where('blueprint_type_id', $typeId)
                ->where('activity', 'manufacturing')
                ->pluck('type_id')
                ->all();
            foreach ($materialIds as $materialId) {
                $queue[] = (int) $materialId;
            }

            $blueprintIds = DB::table('seat_indy_blueprint_products')
                ->where('type_id', $typeId)
                ->where('activity', 'manufacturing')
                ->pluck('blueprint_type_id')
                ->all();
            foreach ($blueprintIds as $blueprintId) {
                $ids[] = (int) $blueprintId;
                $queue[] = (int) $blueprintId;
            }
        }

        $prices = $marketPrices->forTypeIds(array_unique($ids));

        $result = $calculator->calculate(
            $validated['items'],
            (int) $validated['me'],
            $prices,
            $systemIndex,
            (float) ($validated['structure_me'] ?? 0),
            (float) ($validated['rig_me'] ?? 0),
            (float) ($validated['structure_job_bonus'] ?? 0),
            (float) ($validated['facility_tax'] ?? 0),
            (bool) ($validated['build_components'] ?? true),
            (float) ($validated['scc_surcharge'] ?? 0.04),
            (float) ($validated['alpha_tax'] ?? 0)
        );

        return response()->json($result);
    }
}
