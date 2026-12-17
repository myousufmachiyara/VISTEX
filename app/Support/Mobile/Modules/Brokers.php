<?php

namespace App\Support\Mobile\Modules;

use App\Models\Broker;
use App\Support\Mobile\{ResourceModule, Ui};

class Brokers extends ResourceModule
{
    public string $key = 'brokers';
    public string $title = 'Brokers';
    public string $icon = 'support_agent';
    public string $group = 'Parties';
    public int $order = 30;
    public string $routePrefix = 'brokers';
    public string $collection = 'brokers';
    public string $model = Broker::class;

    public function row($b): array { return ['id' => $b->id, 'title' => $b->name, 'subtitle' => $b->phone, 'status' => $b->is_active ? null : 'Inactive']; }
    protected function recordFields($b): array { return ['Phone' => $b->phone, 'Notes' => $b->notes]; }
    protected function formFields(?object $b): array
    {
        return [Ui::req(Ui::input('name', 'Name')), Ui::input('phone', 'Phone', 'phone'), Ui::input('notes', 'Notes', 'textarea'), Ui::input('is_active', 'Active', 'checkbox')];
    }
    protected function defaults(): array { return ['is_active' => '1']; }
}
