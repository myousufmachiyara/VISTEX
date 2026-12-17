<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Mobile\Registry;
use App\Support\Mobile\WebBridge;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile app API for every web module (/api/m/...). Reads and writes go through the web controllers (WebBridge),
 * so the app follows exactly the same rules, permissions and flow as the web app.
 */
class MobileController extends Controller
{
    // GET /api/m/menu — the modules this user may open, grouped like the web sidebar
    public function menu()
    {
        $groups = [];
        foreach (Registry::all() as $m) {
            if (!$m->inMenu || !$m->visible()) continue;
            $groups[$m->group][] = ['key' => $m->key, 'title' => $m->title, 'icon' => $m->icon, 'native' => $m->native];
        }
        $out = [];
        foreach (Registry::GROUPS as $g) if (!empty($groups[$g])) $out[] = ['title' => $g, 'modules' => $groups[$g]];
        foreach ($groups as $g => $mods) if (!in_array($g, Registry::GROUPS)) $out[] = ['title' => $g, 'modules' => $mods];
        return response()->json(['groups' => $out]);
    }

    // GET /api/m/{module}?q=&page=&<filters>
    public function index(Request $request, string $module)
    {
        $m = Registry::get($module);
        abort_unless($m->visible(), 403, 'You do not have access to ' . $m->title . '.');
        $data = [];
        $page = max(1, (int) $request->query('page', 1));
        if ($m->indexRoute) {
            $query = $m->indexQuery($request);
            if ($m->webPaginated) $query += array_filter(['page' => $page, 'q' => $request->query('q')]);
            $res = WebBridge::call($m->indexRoute, $m->indexParams($request), $query);
            $data = $res['view'] ? $res['view']->getData() : [];
        }
        $rows = [];
        $items = $m->items($data, $request);
        foreach ($items as $item) $rows[] = $m->row($item);
        if ($m->webPaginated && $items instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            foreach ($rows as &$r0) if (!empty($r0['status']) && empty($r0['status_color'])) $r0['status_color'] = \App\Support\Mobile\Ui::statusColor($r0['status']);
            unset($r0);
            $creates = array_values(array_filter($m->createForms(), fn($c) => $this->formAllowed($m, $c['form'])));
            return response()->json(['module' => $m->key, 'title' => $m->title, 'rows' => $rows, 'page' => $items->currentPage(), 'total' => $items->total(),
                'has_more' => $items->hasMorePages(), 'filters' => $m->filters($data, $request), 'creates' => $creates,
                'has_detail' => (bool) ($m->showRoute || method_exists($m, 'detailWithoutRoute'))]);
        }
        if ($q = trim((string) $request->query('q'))) {
            $needle = Str::lower($q);
            $rows = array_values(array_filter($rows, fn($r) => Str::contains(Str::lower(implode(' ', array_filter([
                $r['title'] ?? '', $r['subtitle'] ?? '', $r['meta'] ?? '', $r['status'] ?? '']))), $needle)));
        }
        $total = count($rows);
        $rows = array_slice($rows, ($page - 1) * $m->perPage, $m->perPage);
        foreach ($rows as &$r) {
            if (!empty($r['status']) && empty($r['status_color'])) $r['status_color'] = \App\Support\Mobile\Ui::statusColor($r['status']);
        }
        $creates = array_values(array_filter($m->createForms(), fn($c) => $this->formAllowed($m, $c['form'])));
        return response()->json([
            'module' => $m->key, 'title' => $m->title, 'rows' => $rows, 'page' => $page, 'total' => $total,
            'has_more' => $page * $m->perPage < $total, 'filters' => $m->filters($data, $request), 'creates' => $creates,
            'has_detail' => (bool) ($m->showRoute || method_exists($m, 'detailWithoutRoute')),
        ]);
    }

    // GET /api/m/{module}/{id}
    public function show(Request $request, string $module, int $id)
    {
        $m = Registry::get($module);
        abort_unless($m->visible(), 403, 'You do not have access to ' . $m->title . '.');
        $data = $this->recordData($m, $id);
        $detail = $m->detail($data, $id);
        $actions = [];
        foreach ($m->actions($data, $id) as $i => $a) {
            if (isset($a['form'])) { if (!$this->formAllowed(isset($a['module']) ? Registry::get($a['module']) : $m, $a['form'])) continue; }
            elseif (isset($a['route'])) {
                $perm = WebBridge::permissionOf(WebBridge::route($a['route']));
                if ($perm && !auth()->user()->can($perm)) continue;
                unset($a['route'], $a['params']);
            }
            elseif (isset($a['print'])) { /* print link */ }
            $actions[] = ['index' => $i] + $a;
        }
        $detail['actions'] = $actions;
        if (!empty($detail['status']) && empty($detail['status_color'])) $detail['status_color'] = \App\Support\Mobile\Ui::statusColor($detail['status']);
        return response()->json($detail + ['module' => $m->key, 'id' => $id]);
    }

    // POST /api/m/{module}/{id}/actions/{index} — run a one-click action (approve, submit, cancel ...)
    public function runAction(Request $request, string $module, int $id, int $index)
    {
        $m = Registry::get($module);
        $data = $this->recordData($m, $id);
        $a = $m->actions($data, $id)[$index] ?? null;
        abort_unless($a && isset($a['route']), 404, 'This action is no longer available — refresh the page.');
        $res = WebBridge::call($a['route'], $a['params'] ?? [], array_merge($a['input'] ?? [], $request->except('_ctx')), $request->allFiles(), $a['method'] ?? null);
        return $this->result($res, $m, $id);
    }

    // GET /api/m/{module}/forms/{form}?id=..
    public function form(Request $request, string $module, string $form)
    {
        $m = Registry::get($module);
        $def = $m->forms()[$form] ?? abort(404, 'Unknown form.');
        abort_unless($this->formAllowed($m, $form), 403, 'You do not have permission to perform this action.');
        $ctx = $request->query();
        $src = $this->formSource($def, $ctx);
        $fields = ($def['fields'])($src, $ctx);
        $values = isset($def['values']) ? ($def['values'])($src, $ctx) : [];
        return response()->json([
            'module' => $m->key, 'form' => $form, 'title' => is_callable($def['title']) ? ($def['title'])($src, $ctx) : $def['title'],
            'submit_label' => $def['submit_label'] ?? 'Save', 'fields' => array_values($fields), 'values' => (object) $values,
            'notes' => is_callable($def['notes'] ?? null) ? ($def['notes'])($src, $ctx) : ($def['notes'] ?? null), 'ctx' => (object) $ctx,
            'buttons' => $def['buttons'] ?? null, 'preview' => isset($def['preview']), 'confirm' => $def['confirm'] ?? null,
        ]);
    }

    // POST /api/m/{module}/forms/{form}/preview — calculation of the values entered so far, nothing is saved
    public function preview(Request $request, string $module, string $form)
    {
        $m = Registry::get($module);
        $def = $m->forms()[$form] ?? abort(404, 'Unknown form.');
        abort_unless(isset($def['preview']), 404, 'This form has no preview.');
        abort_unless($this->formAllowed($m, $form), 403, 'You do not have permission to perform this action.');
        $out = ($def['preview'])($request->all(), $request->query());
        return response()->json(['title' => $out['title'] ?? 'Preview', 'sections' => array_values($out['sections'] ?? [])]);
    }

    // POST /api/m/{module}/forms/{form}?id=..   (JSON, or multipart when files are attached)
    public function submit(Request $request, string $module, string $form)
    {
        $m = Registry::get($module);
        $def = $m->forms()[$form] ?? abort(404, 'Unknown form.');
        abort_unless($this->formAllowed($m, $form), 403, 'You do not have permission to perform this action.');
        $ctx = $request->query();
        $input = $request->except(['_ctx', '_changed']);
        if (isset($def['transform'])) $input = ($def['transform'])($input, $ctx);
        $route = is_callable($def['route']) ? ($def['route'])($ctx, $input) : $def['route'];
        $params = isset($def['params']) ? ($def['params'])($ctx, $input) : [];
        $res = WebBridge::call($route, $params, $input, $request->allFiles(), $def['method'] ?? null);
        return $this->result($res, $m, isset($ctx['id']) ? (int) $ctx['id'] : null);
    }

    // GET /api/m/options/{route}?...  — the web's own lookup endpoints (vendor locations, PO lines, stock ...)
    public function options(Request $request, string $route)
    {
        abort_unless(in_array($route, Registry::optionRoutes(), true), 404, 'Unknown lookup.');
        $r = WebBridge::route($route);
        $params = [];
        foreach ($r->parameterNames() as $p) $params[$p] = $request->query($p);
        $res = WebBridge::call($route, $params, $request->except($r->parameterNames()));
        $resp = $res['response'];
        if ($resp instanceof \Illuminate\Http\JsonResponse) return $resp;
        if ($res['view']) return response()->json($this->plain($res['view']->getData()));
        return response()->json($resp);
    }

    // GET /api/m/file?route=..&<params> — prints and exports (PDF / HTML / CSV) streamed back to the app
    public function file(Request $request)
    {
        $name = (string) $request->query('route');
        abort_unless(in_array($name, array_merge(Registry::fileRoutes(), ['reports.show']), true), 404, 'Unknown document.');
        $r = WebBridge::route($name);
        $params = [];
        foreach ($r->parameterNames() as $p) $params[$p] = $request->query($p);
        ob_start();
        $res = WebBridge::call($name, $params, $request->except(array_merge(['route'], $r->parameterNames())));
        $echoed = ob_get_clean();
        $resp = $res['response'];
        if ($res['view']) return response($res['view']->render())->header('Content-Type', 'text/html; charset=UTF-8');
        if ($resp instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            ob_start(); $resp->sendContent(); $body = ob_get_clean();
            return response($body, 200, ['Content-Type' => $resp->headers->get('Content-Type') ?: 'application/octet-stream',
                'Content-Disposition' => $resp->headers->get('Content-Disposition') ?: 'inline']);
        }
        if ($resp instanceof Response && $resp->getContent() !== false && $resp->getContent() !== '') return $resp;
        // TCPDF prints with Output(..., 'I') echo the PDF directly
        if ($echoed !== '' && $echoed !== false) return response($echoed, 200, ['Content-Type' => str_starts_with($echoed, '%PDF') ? 'application/pdf' : 'text/html; charset=UTF-8']);
        if (is_string($resp)) return response($resp, 200, ['Content-Type' => str_starts_with($resp, '%PDF') ? 'application/pdf' : 'text/html; charset=UTF-8']);
        abort(404, 'Nothing to show.');
    }

    // GET /api/m/file-link?route=..&<params> — a 10-minute signed link, so the phone's browser can open the document
    public function fileLink(Request $request)
    {
        $name = (string) $request->query('route');
        abort_unless(in_array($name, array_merge(Registry::fileRoutes(), ['reports.show']), true), 404, 'Unknown document.');
        $perm = WebBridge::permissionOf(WebBridge::route($name));
        abort_unless(!$perm || auth()->user()->can($perm), 403, 'You do not have permission to open this document.');
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('mobile.file.signed', now()->addMinutes(10),
            array_merge($request->query(), ['u' => auth()->id()]));
        return response()->json(['url' => $url]);
    }

    // GET /api/m/file-signed?...&signature= — opened by the browser (no token): runs as the user who asked for the link
    public function fileSigned(Request $request)
    {
        $user = \App\Models\User::findOrFail((int) $request->query('u'));
        abort_unless($user->is_active ?? true, 403);
        auth()->setUser($user);
        $request->query->remove('u'); $request->query->remove('signature'); $request->query->remove('expires');
        return $this->file($request);
    }

    // ── helpers ──

    private function recordData($m, int $id): array
    {
        if (!$m->showRoute || $m instanceof \App\Support\Mobile\ResourceModule) return [];
        $res = WebBridge::call($m->showRoute, $m->showParams($id));
        if ($res['status'] >= 400) abort($res['status'], $res['message'] ?: 'Could not open the record.');
        if ($res['view']) return $res['view']->getData();
        // some web modules load their edit dialog as JSON (vendors, customers ...)
        if ($res['response'] instanceof \Illuminate\Http\JsonResponse) return ['record' => $res['response']->getData(true)];
        abort(404, $res['message'] ?: 'Could not open the record.');
    }

    private function formSource(array $def, array $ctx): array
    {
        if (empty($def['source'])) return [];
        $params = isset($def['source_params']) ? ($def['source_params'])($ctx) : [];
        $query = $def['source_query'] ?? [];
        if (is_callable($query)) $query = $query($ctx);
        $res = WebBridge::call($def['source'], $params, array_filter($query, fn($v) => $v !== null));
        if (!$res['view']) abort($res['status'] >= 400 ? $res['status'] : 422, $res['message'] ?: 'This form cannot be opened now.');
        return $res['view']->getData();
    }

    private function formAllowed($m, string $form): bool
    {
        $def = $m->forms()[$form] ?? null;
        if (!$def) return false;
        $perm = $def['perm'] ?? (is_string($def['route']) ? WebBridge::permissionOf(WebBridge::route($def['route'])) : null);
        return !$perm || auth()->user()->can($perm);
    }

    private function result(array $res, $m, ?int $id)
    {
        if ($res['status'] >= 400) {
            return response()->json(['message' => $res['message'] ?: 'Could not save.', 'errors' => $res['errors'] ?? (object) []], $res['status']);
        }
        $target = null;
        if ($res['target']) $target = Registry::targetFor($res['target']['route'], $res['target']['params']);
        return response()->json(['message' => $res['message'] ?: 'Saved.', 'warnings' => $res['warnings'] ?? [], 'target' => $target]);
    }

    private function plain($data)
    {
        return json_decode(json_encode($data), true);
    }
}
