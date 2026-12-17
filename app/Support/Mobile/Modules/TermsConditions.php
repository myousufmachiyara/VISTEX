<?php

namespace App\Support\Mobile\Modules;

use App\Models\TermAndCondition;
use App\Support\Mobile\{ResourceModule, Ui};

class TermsConditions extends ResourceModule
{
    public string $key = 'terms_and_conditions';
    public string $title = 'Terms & Conditions';
    public string $icon = 'gavel';
    public string $group = 'Purchase';
    public int $order = 90;
    public string $routePrefix = 'terms_and_conditions';
    public string $collection = 'terms';
    public string $model = TermAndCondition::class;

    private const APPLIES = ['all' => 'All', 'purchase' => 'Purchase', 'weaving' => 'Weaving', 'processing' => 'Processing', 'customer_order' => 'Customer order'];

    public function row($t): array { return ['id' => $t->id, 'title' => $t->title, 'subtitle' => self::APPLIES[$t->applies_to] ?? $t->applies_to, 'meta' => \Illuminate\Support\Str::limit($t->description, 80), 'status' => $t->is_active ? null : 'Inactive']; }
    protected function singular(): string { return 'Term'; }
    protected function recordTitle($t): string { return $t->title; }
    protected function recordFields($t): array
    {
        return ['Applies to' => self::APPLIES[$t->applies_to] ?? $t->applies_to, 'Ticked by default' => $t->is_default_checked ? 'Yes' : 'No', 'Order' => $t->sort_order, 'Text' => $t->description];
    }
    protected function formFields(?object $t): array
    {
        return [Ui::req(Ui::input('title', 'Title')), Ui::req(Ui::input('description', 'Text', 'textarea')),
            Ui::req(Ui::select('applies_to', 'Applies to', Ui::pairs(self::APPLIES))), Ui::input('sort_order', 'Order', 'number'),
            Ui::input('is_default_checked', 'Ticked by default', 'checkbox'), Ui::input('is_active', 'Active', 'checkbox')];
    }
    protected function defaults(): array { return ['applies_to' => 'all', 'is_active' => '1', 'is_default_checked' => '1']; }
}
