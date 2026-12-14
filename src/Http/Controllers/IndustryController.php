<?php

namespace CptTreeds\SeatIndy\Http\Controllers;

use CptTreeds\SeatIndy\Services\IndustryCalculator;
use CptTreeds\SeatIndy\Services\MarketPriceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class IndustryController extends Controller
{
    public function index()
    {
        $hasData = DB::table('seat_indy_types')->exists();

        return view('seatindy::index', ['hasData' => $hasData]);
    }

    public function search(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2) {
            return response()->json([]);
        }

        $matches = DB::table('seat_indy_types as types')
            ->join('seat_indy_blueprint_products as products', 'products.type_id', '=', 'types.type_id')
            ->join('seat_indy_blueprints as blueprints', 'blueprints.blueprint_type_id', '=', 'products.blueprint_type_id')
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
        MarketPriceService $marketPrices
    ): JsonResponse {
        $validated = $request->validate([
            'me' => ['required', 'integer', 'min:0', 'max:10'],
            'job_fee' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.blueprint_type_id' => ['required', 'integer', 'min:1'],
            'items.*.product_type_id' => ['required', 'integer', 'min:1'],
            'items.*.runs' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.sell_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $ids = [];
        foreach ($validated['items'] as $item) {
            $ids[] = (int) $item['product_type_id'];
            $blueprintId = (int) $item['blueprint_type_id'];
            $ids[] = $blueprintId;
            $materialIds = DB::table('seat_indy_blueprint_materials')
                ->where('blueprint_type_id', $blueprintId)
                ->where('activity', 'manufacturing')
                ->pluck('type_id')
                ->all();
            $ids = array_merge($ids, $materialIds);
        }

        $prices = $marketPrices->forTypeIds(array_unique($ids));

        $result = $calculator->calculate(
            $validated['items'],
            (int) $validated['me'],
            (float) ($validated['job_fee'] ?? 0),
            $prices
        );

        return response()->json($result);
    }
}
