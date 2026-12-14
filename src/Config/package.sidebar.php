<?php

return [
    'industry' => [
        'name' => 'industry planner',
        'label' => 'seatindy::menu.industry_planner',
        'permission' => 'global.industry_planner',
        'icon' => 'fas fa-industry',
        'route_segment' => 'industry',
        'entries' => [
            [
                'name' => 'planner',
                'label' => 'seatindy::menu.planner',
                'icon' => 'fas fa-calculator',
                'route' => 'seatindy::planner.index',
            ],
        ],
    ],
];
