<?php

namespace CptTreeds\SeatIndy\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class MarketPriceService
{
    /**
     * Return the Tranquility adjusted/average price vector keyed by EVE type ID.
     * ESI /markets/prices is an indicative global reference, not a regional order book.
     */
    public function forTypeIds(array $typeIds): array
    {
        $wanted = array_fill_keys(array_map('intval', $typeIds), true);

        $allPrices = Cache::remember('seat-indy.esi.market-prices', now()->addMinutes(30), function (): array {
            $response = Http::acceptJson()
                ->timeout(45)
                ->retry(2, 500)
                ->get('https://esi.evetech.net/latest/markets/prices/', [
                    'datasource' => 'tranquility',
                ]);

            $response->throw();

            $prices = [];
            foreach ($response->json() as $row) {
                $id = (int) ($row['type_id'] ?? 0);
                if ($id > 0) {
                    $prices[$id] = (float) ($row['average_price'] ?? $row['adjusted_price'] ?? 0);
                }
            }

            return $prices;
        });

        return array_intersect_key($allPrices, $wanted);
    }
}
