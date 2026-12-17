<?php

namespace App\Support\Mobile\Modules;

use App\Models\{Location, User, Vendor};
use App\Support\Mobile\{ResourceModule, Ui};

class Locations extends ResourceModule
{
    public string $key = 'locations';
    public string $title = 'Locations';
    public string $icon = 'place';
    public string $group = 'Parties';
    public int $order = 40;
    public string $routePrefix = 'locations';
    public string $collection = 'locations';
    public string $model = Location::class;

    public function row($l): array
    {
        return ['id' => $l->id, 'title' => $l->name, 'subtitle' => $l->vendor_id ? 'Vendor site · ' . ($l->vendor->name ?? '') : 'Our warehouse' . ($l->is_default ? ' · default' : ''),
            'meta' => $l->inCharge->name ?? null, 'status' => $l->is_active ? null : 'Inactive'];
    }
    protected function recordTitle($l): string { return $l->name; }
    protected function recordFields($l): array
    {
        return ['Type' => $l->vendor_id ? 'Vendor site' : 'Our warehouse', 'Vendor' => $l->vendor->name ?? null, 'Address' => $l->address,
            'Contact person' => $l->contact_person, 'Phone' => $l->phone, 'In-charge' => $l->inCharge->name ?? null, 'Default' => $l->is_default ? 'Yes' : null];
    }
    protected function formFields(?object $l): array
    {
        return [
            Ui::req(Ui::select('location_type', 'Type', Ui::pairs(['own' => 'Our warehouse', 'vendor' => 'Vendor site (mill)']))),
            Ui::select('vendor_id', 'Vendor', Ui::options(Vendor::active()->orderBy('name')->get()), ['show_if' => ['field' => 'location_type', 'in' => ['vendor']], 'required' => true]),
            Ui::req(Ui::input('name', 'Name')),
            Ui::input('address', 'Address', 'textarea'), Ui::input('contact_person', 'Contact person'), Ui::input('phone', 'Phone', 'phone'),
            Ui::select('in_charge_user_id', 'In-charge', Ui::options(User::orderBy('name')->get())),
            Ui::input('is_default', 'Default location', 'checkbox'), Ui::input('is_active', 'Active', 'checkbox'),
        ];
    }
    protected function formValues($l): array { return parent::formValues($l) + ['location_type' => $l->vendor_id ? 'vendor' : 'own']; }
    protected function defaults(): array { return ['location_type' => 'own', 'is_active' => '1']; }
}
