<?php

namespace App\Support\Mobile;

use Illuminate\Http\Request;

/**
 * One web module as the mobile app sees it: a list, a record page, forms and record actions.
 *
 * Every read goes through the web controller's own index / show action (WebBridge), so the app shows the same
 * records with the same filters and visibility rules as the web page; every write posts to the same web route.
 *
 * Form definition (forms()):
 *   'create' => [
 *     'title'  => 'New Vendor',
 *     'route'  => 'vendors.store',            // web route the form submits to
 *     'params' => fn(array $ctx) => [],       // its route parameters (ctx = query of the form request: id, ...)
 *     'source' => 'vendors.index',            // optional web GET route whose view data feeds the options
 *     'source_params' => fn(array $ctx) => [],
 *     'fields' => fn(array $src, array $ctx) => [ Ui::input(...), ... , ['type'=>'lines', ...] ],
 *     'values' => fn(array $src, array $ctx) => [...],   // prefill (edit)
 *     'perm'   => 'vendors.create',           // optional, else the submit route's permission
 *   ]
 */
abstract class Module
{
    public string $key;
    public string $title;
    public string $icon = 'folder';
    public string $group = 'Other';
    /** permission to see the module (menu + list) */
    public ?string $perm = null;

    public ?string $indexRoute = null;
    public ?string $showRoute = null;
    /** name of the record id parameter in the web routes */
    public string $idParam = 'id';
    /** the app has its own screen for this module (e.g. challans) */
    public ?string $native = null;
    public int $perPage = 30;
    /** web JSON lookup routes this module's forms use (allowed through /api/m/options) */
    public array $optionRoutes = [];
    /** web print / export routes this module opens (allowed through /api/m/file) */
    public array $fileRoutes = [];
    /** other web pages of this module a save may redirect to (e.g. the edit page) — opened as this module's record */
    public array $targetRoutes = [];
    /** position inside its menu group */
    public int $order = 50;
    /** the web index paginates itself (items() returns its paginator): the app's pages are the web's pages */
    public bool $webPaginated = false;
    /** shown on the home menu (sub-records such as packing lists open from their parent only) */
    public bool $inMenu = true;

    /** May the signed-in user open this module? */
    public function visible(): bool { return !$this->perm || (bool) auth()->user()?->can($this->perm); }

    // ── list ──
    /** Records out of the index view's data. */
    public function items(array $data, Request $r): iterable { return []; }
    /** One list row: id, title, subtitle, meta, status, amount, date. */
    public function row($item): array { return ['id' => $item->id, 'title' => (string) ($item->name ?? $item->id)]; }
    /** Route parameters of the web index (e.g. the voucher type). */
    public function indexParams(Request $r): array { return []; }
    /** Query string passed on to the web index (filters). */
    public function indexQuery(Request $r): array { return array_filter($r->except(['page', 'q']), fn($v) => $v !== null && $v !== ''); }
    /** Filter inputs shown above the list. */
    public function filters(array $data, Request $r): array { return []; }
    /** "New" buttons: [['form'=>'create','label'=>'New vendor'], ...] (shown when the user has the form's permission). */
    public function createForms(): array { return isset($this->forms()['create']) ? [['form' => 'create', 'label' => 'New']] : []; }

    // ── record ──
    /** Route parameters of the web show page for record $id (a sub-record may need its parent's id too). */
    public function showParams(int $id): array { return [$this->idParam => $id]; }
    /** Record page out of the show view's data (or loaded directly when there is no web show page). */
    public function detail(array $data, int $id): array { return ['title' => '#' . $id, 'sections' => []]; }
    /** Actions on the record page: ['label','form'] (opens a form) or ['label','route','params','method','confirm'] (runs at once). */
    public function actions(array $data, int $id): array { return []; }

    // ── forms ──
    public function forms(): array { return []; }

    // ── helpers for subclasses ──
    protected function can(string $perm): bool { return (bool) auth()->user()?->can($perm); }
    protected function act(string $label, string $route, array $params, array $opt = []): array
    {
        return array_merge(['label' => $label, 'route' => $route, 'params' => $params], $opt);
    }
    protected function formAct(string $label, string $form, array $ctx = [], array $opt = []): array
    {
        return array_merge(['label' => $label, 'form' => $form, 'ctx' => $ctx], $opt);
    }
}
