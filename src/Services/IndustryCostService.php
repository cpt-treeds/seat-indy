<?php

namespace CptTreeds\\SeatIndy\\Services;

use Illuminate\\Support\\Facades\\Cache;
use Illuminate\\Support\\Facades\\Http;
use Illuminate\\Validation\\ValidationException;

class IndustryCostService
{
    public function manufacturingIndex(int $solarSystemId): float
    {
        $systems = Cache::remember('seat-indy.esi.industry-systems', now()->addMinutes(30), function (): array {
            $response = Http::acceptJson()
                ->timeout(45)
                ->retry(2, 500)
                ->get('https://esi.evetech.net/latest/industry/systems/', [
                    'datasource' => 'tranquility',
                ]);
            $response->throw();

            $result = [];
            foreach ($response->json() as $system) {
                $id = (int) ($system['solar_system_id'] ?? 0);
                foreach ($system['cost_indices'] ?? [] as $index) {
                    if (($index['activity'] ?? '') === 'manufacturing') {
                        $result[$id] = (float) ($index['cost_index'] ?? 0);
                        break;
                    }
                }
            }
            return $result;
        });

        if (! array_key_exists($solarSystemId, $systems)) {
            throw ValidationException::withMessages([
                'solar_system_id' => ['No manufacturing cost index was returned for this solar system.'],
            ]);
        }

        return (float) $systems[$solarSystemId];
    }
}
