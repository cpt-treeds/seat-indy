<?php

namespace CptTreeds\\SeatIndy\\Database\\Seeders;

use Seat\\Services\\Seeding\\AbstractScheduleSeeder;

class IndustryScheduleSeeder extends AbstractScheduleSeeder
{
    /**
     * Register the recurring tasks owned by this plugin in SeAT's scheduler.
     */
    public function getSchedules(): array
    {
        return [
            [
                'command' => 'seatindy:sync-sde',
                'expression' => '20 3 * * *',
                'allow_overlap' => false,
                'allow_maintenance' => false,
                'ping_before' => null,
                'ping_after' => null,
            ],
        ];
    }

    public function getDeprecatedSchedules(): array
    {
        return [];
    }
}
