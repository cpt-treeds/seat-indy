<?php

use CptTreeds\\SeatIndy\\Http\\Controllers\\IndustryController;
use Illuminate\\Support\\Facades\\Route;

Route::group([
    'middleware' => ['web', 'auth', 'locale', 'can:global.industry_planner'],
    'prefix' => 'industry',
    'as' => 'seatindy::',
], function () {
    Route::get('/', [IndustryController::class, 'index'])->name('planner.index');
    Route::get('/search', [IndustryController::class, 'search'])->name('planner.search');
    Route::post('/calculate', [IndustryController::class, 'calculate'])->name('planner.calculate');
});
