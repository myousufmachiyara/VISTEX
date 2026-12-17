<?php

namespace App\Support\Mobile\Modules;

use App\Models\Vendor;
use App\Support\Mobile\{PartyFields, ResourceModule, Ui};

class Vendors extends ResourceModule
{
    public string $key = 'vendors';
    public string $title = 'Vendors';
    public string $icon = 'factory';
    public string $group = 'Parties';
    public int $order = 20;
    public string $routePrefix = 'vendors';
    public string $collection = 'vendors';
    public string $model = Vendor::class;

    public function row($v): array
    {
        return ['id' => $v->id, 'title' => $v->name, 'subtitle' => trim((Vendor::TYPES[$v->vendor_type] ?? $v->vendor_type) . ' · ' . $v->city, ' ·'),
            'meta' => $v->phone, 'status' => $v->is_active ? null : 'Inactive'];
    }

    protected function recordFields($v): array
    {
        return ['Type' => Vendor::TYPES[$v->vendor_type] ?? $v->vendor_type] + PartyFields::record($v);
    }

    protected function formFields(?object $v): array
    {
        return array_merge(
            [Ui::req(Ui::input('name', 'Name')), Ui::req(Ui::select('vendor_type', 'Vendor type', Ui::pairs(Vendor::TYPES)))],
            PartyFields::contact(),
            PartyFields::money('payable'),
            [Ui::input('notes', 'Notes', 'textarea'), Ui::input('is_active', 'Active', 'checkbox')]
        );
    }

    protected function defaults(): array
    {
        return ['payment_terms_type' => 'days_after_invoice', 'payment_days' => 30, 'currency' => 'PKR', 'opening_type' => 'payable', 'is_active' => '1'];
    }
}
