<?php

namespace App\Support\Mobile\Modules;

use App\Models\Customer;
use App\Support\Mobile\{PartyFields, ResourceModule, Ui};

class Customers extends ResourceModule
{
    public string $key = 'customers';
    public string $title = 'Customers';
    public string $icon = 'groups';
    public string $group = 'Parties';
    public int $order = 10;
    public string $routePrefix = 'customers';
    public string $collection = 'customers';
    public string $model = Customer::class;

    public function row($c): array
    {
        return ['id' => $c->id, 'title' => $c->name, 'subtitle' => trim($c->city . ' · ' . $c->currency, ' ·'), 'meta' => $c->phone,
            'status' => $c->is_active ? null : 'Inactive'];
    }

    protected function recordFields($c): array
    {
        return PartyFields::record($c) + ['Credit limit' => (float) $c->credit_limit ? Ui::money($c->credit_limit) : null];
    }

    protected function formFields(?object $c): array
    {
        return array_merge(
            [Ui::req(Ui::input('name', 'Name'))],
            PartyFields::contact(),
            PartyFields::money('receivable'),
            [Ui::input('credit_limit', 'Credit limit', 'number'), Ui::input('notes', 'Notes', 'textarea'), Ui::input('is_active', 'Active', 'checkbox')]
        );
    }

    protected function defaults(): array
    {
        return ['payment_terms_type' => 'days_after_invoice', 'payment_days' => 30, 'currency' => 'PKR', 'opening_type' => 'receivable', 'is_active' => '1'];
    }
}
