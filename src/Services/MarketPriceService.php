<?php

namespace CptTreeds\\SeatIndy\\Services;

use Illuminate\\Support\\Facades\\Cache;
use Illuminate\\Support\\Facades\\Http;

class MarketPriceService
{
    private const REGION_ID = 10000002; // The Forge
    private const JITA_44 = 60003760;   // Jita IV - Moon 4 - Caldari Navy Assembly Plant

    /**
     * Return Jita best bid/ask and CCP adjusted prices, keyed by type ID.
     * Jita order-book data is cached per type to avoid repeated ESI calls.
     */
    public function forTypeIds(array $typeIds): array
    {
        $prices = [];
        foreach (array_unique(array_map('intval', $typeIds)) as $typeId) {
            if ($typeId < 1) {
                continue;
            }

            $prices[$typeId] = Cache::remember(
                'seat-indy.jita.price.' . $typeId,
                now()->addMinutes(5),
                fn () => $this->fetchJitaPrice($typeId)
            );
        }

        $adjusted = $this->adjustedPrices(array_keys($prices));
        foreach ($prices as $typeId => &$price) {
            $price['adjusted'] = (float) ($adjusted[$typeId] ?? 0);
        }
        unset($price);

        return $prices;
    }

    private function fetchJitaPrice(int $typeId): array
    {
        $bestBuy = 0.0;
        $bestSell = 0.0;
        $page = 1;
        $pages = 1;

        do {
            $response = Http::acceptJson()
                ->timeout(30)
                ->retry(2, 500)
                ->get('https://esi.evetech.net/latest/markets/' . self::REGION_ID . '/orders/', [
                    'datasource' => 'tranquility',
                    'order_type' => 'all',
                    'type_id' => $typeId,
                    'page' => $page,
                ]);

            $response->throw();
            $pages = (int) ($response->header('X-Pages') ?: 1);

            foreach ($response->json() as $order) {
                if ((int) ($order['location_id'] ?? 0) !== self::JITA_44) {
                    continue;
                }

                $price = (float) ($order['price'] ?? 0);
                if (($order['is_buy_order'] ?? false) === true) {
                    $bestBuy = max($bestBuy, $price);
                } elseif ($price > 0 && ($bestSell === 0.0 || $price < $bestSell)) {
                    $bestSell = $price;
                }
            }

            $page++;
        } while ($page <= $pages && $page <= 10);

        return [
            'buy' => $bestBuy,
            'sell' => $bestSell,
            'source' => 'Jita IV - Moon 4',
        ];
    }

    private function adjustedPrices(array $typeIds): array
    {
        $all = Cache::remember('seat-indy.esi.adjusted-prices', now()->addMinutes(30), function (): array {
            $response = Http::acceptJson()
                ->timeout(45)
                ->retry(2, 500)
                ->get('https://esi.evetech.net/latest/markets/prices/', [
                    'datasource' => 'tranquility',
                ]);
            $response->throw();

            $result = [];
            foreach ($response->json() as $row) {
                $id = (int) ($row['type_id'] ?? 0);
                if ($id > 0) {
                    $result[$id] = (float) ($row['adjusted_price'] ?? $row['average_price'] ?? 0);
                }
            }
            return $result;
        });

        return array_intersect_key($all, array_fill_keys($typeIds, true));
    }
}
