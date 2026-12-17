<?php

namespace App\Support\Mobile;

use Illuminate\Http\Request;

/**
 * A master-data module (vendors, customers, units ...) whose web page is a list with add / edit / delete.
 * Subclasses describe the list row, the record fields and the form; saving posts to the web store / update routes.
 */
abstract class ResourceModule extends Module
{
    /** web route names: index, store, update, destroy (+ show/edit returning the record) */
    public string $routePrefix;
    /** key in the index view data holding the records */
    public string $collection;
    /** Eloquent model, to load one record for its page */
    public string $model;

    public function __construct()
    {
        $this->indexRoute ??= $this->routePrefix . '.index';
        $this->perm ??= str_replace('-', '_', $this->routePrefix) . '.index';
    }

    public function items(array $data, Request $r): iterable { return $data[$this->collection] ?? []; }

    /** label => value pairs for the record page */
    abstract protected function recordFields($rec): array;
    /** form inputs (create and edit) */
    abstract protected function formFields(?object $rec): array;
    /** prefill values for edit */
    protected function formValues($rec): array
    {
        $out = [];
        foreach ($this->formFields($rec) as $f) {
            if (!isset($f['name']) || ($f['type'] ?? '') === 'lines') continue;
            $v = data_get($rec, $f['name']);
            if ($v instanceof \DateTimeInterface) $v = $v->format('Y-m-d');
            if (is_bool($v)) $v = $v ? '1' : '0';
            $out[$f['name']] = $v;
        }
        return $out;
    }
    protected function loadRecord(int $id) { return ($this->model)::findOrFail($id); }
    protected function recordTitle($rec): string { return (string) ($rec->name ?? ('#' . $rec->id)); }
    protected function recordStatus($rec): ?string { return isset($rec->is_active) ? ($rec->is_active ? 'Active' : 'Inactive') : null; }
    protected function extraSections($rec): array { return []; }

    public function detail(array $data, int $id): array
    {
        $rec = $this->loadRecord($id);
        return ['title' => $this->recordTitle($rec), 'status' => $this->recordStatus($rec),
            'sections' => array_merge([Ui::fields(null, $this->recordFields($rec))], $this->extraSections($rec))];
    }

    /** The record page works without a web show page. */
    public function detailWithoutRoute(): bool { return true; }

    public function actions(array $data, int $id): array
    {
        $a = [];
        if (isset($this->forms()['edit'])) $a[] = $this->formAct('Edit', 'edit', ['id' => $id]);
        if ($this->hasRoute($this->routePrefix . '.destroy')) {
            $a[] = $this->act('Delete', $this->routePrefix . '.destroy', ['id' => $id], ['style' => 'danger', 'confirm' => 'Delete this record? This cannot be undone.']);
        }
        return $a;
    }

    public function forms(): array
    {
        $f = [];
        if ($this->hasRoute($this->routePrefix . '.store')) {
            $f['create'] = ['title' => 'New ' . $this->singular(), 'route' => $this->routePrefix . '.store',
                'fields' => fn($src, $ctx) => $this->formFields(null), 'values' => fn($src, $ctx) => $this->defaults()];
        }
        if ($this->hasRoute($this->routePrefix . '.update')) {
            $f['edit'] = ['title' => 'Edit ' . $this->singular(), 'route' => $this->routePrefix . '.update', 'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'fields' => fn($src, $ctx) => $this->formFields($this->loadRecord((int) ($ctx['id'] ?? 0))),
                'values' => fn($src, $ctx) => $this->formValues($this->loadRecord((int) ($ctx['id'] ?? 0)))];
        }
        return $f;
    }

    public function createForms(): array { return isset($this->forms()['create']) ? [['form' => 'create', 'label' => 'New ' . $this->singular()]] : []; }
    protected function defaults(): array { return []; }
    protected function singular(): string { return rtrim($this->title, 's'); }

    protected function hasRoute(string $name): bool { return (bool) \Illuminate\Support\Facades\Route::getRoutes()->getByName($name); }
}
