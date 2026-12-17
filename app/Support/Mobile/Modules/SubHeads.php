<?php

namespace App\Support\Mobile\Modules;

use App\Models\{HeadOfAccounts, SubHeadOfAccounts};
use App\Support\Mobile\{ResourceModule, Ui};

class SubHeads extends ResourceModule
{
    public string $key = 'shoa';
    public string $title = 'Sub Heads';
    public string $icon = 'layers';
    public string $group = 'Accounts';
    public int $order = 20;
    public string $routePrefix = 'shoa';
    public string $collection = 'subHeadOfAccounts';
    public string $model = SubHeadOfAccounts::class;

    public function row($s): array { return ['id' => $s->id, 'title' => $s->name, 'subtitle' => $s->head->name ?? null]; }
    protected function singular(): string { return 'Sub Head'; }
    protected function recordStatus($s): ?string { return null; }
    protected function recordFields($s): array { return ['Head' => HeadOfAccounts::find($s->hoa_id)->name ?? null, 'Accounts' => $s->accounts()->count()]; }
    protected function formFields(?object $s): array
    {
        return [Ui::req(Ui::select('hoa_id', 'Head', Ui::options(HeadOfAccounts::orderBy('id')->get()))), Ui::req(Ui::input('name', 'Name'))];
    }
}
