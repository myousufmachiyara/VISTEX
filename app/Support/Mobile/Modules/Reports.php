<?php

namespace App\Support\Mobile\Modules;

use App\Support\Mobile\Module;

/** The Reports centre (yarn, greige, packaging, processing, accounts) — app screen reads /api/m/reports. */
class Reports extends Module
{
    public string $key = 'reports';
    public string $title = 'All Reports';
    public string $icon = 'bar_chart';
    public string $group = 'Reports';
    public int $order = 10;
    public ?string $native = 'reports';

    public function visible(): bool
    {
        return (bool) auth()->user()?->canAny(['reports.yarn', 'reports.greige', 'reports.packaging', 'reports.processing', 'reports.accounts'])
            || \App\Http\Controllers\ReportController::allowed('accounts');
    }
}
