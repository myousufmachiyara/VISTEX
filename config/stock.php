<?php

return [
    /*
     | Stock movements / gate passes: check that the item is in stock at the "From" location.
     | TEMPORARILY OFF (false) — movements are allowed even when the system shows less stock there
     | (e.g. while opening stock is still being entered). The source location can then go negative.
     | To turn the check back on: change false to true below, or add STOCK_MOVEMENT_CHECK=true to .env
     | (then run: php artisan config:clear).
     */
    'check_movement_availability' => env('STOCK_MOVEMENT_CHECK', false),
];
