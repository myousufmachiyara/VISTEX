<?php

namespace App\Support\Mobile\Modules;

use App\Support\Mobile\Module;

/** Challan inspection by the category in-charge (app's own screens; shown to in-charges only). */
class ChallanReview extends Module
{
    public string $key = 'challan_review';
    public string $title = 'Inspect Challans';
    public string $icon = 'fact_check';
    public string $group = 'Purchase';
    public int $order = 21;
    public ?string $perm = 'challans.index';
    public ?string $native = 'challan_review';
}
