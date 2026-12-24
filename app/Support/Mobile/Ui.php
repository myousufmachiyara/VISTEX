<?php

namespace App\Support\Mobile;

use Carbon\Carbon;

/** Small builders for the JSON the mobile app renders: fields, tables, form inputs, formatting. */
class Ui
{
    // ── formatting ──
    public static function money($v, int $d = 2): string { return $v === null || $v === '' ? '' : number_format((float) $v, $d); }
    public static function qty($v, int $d = 2): string { return $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, $d), '0'), '.'); }
    public static function date($v): string
    {
        if (!$v) return '';
        try { return Carbon::parse($v)->format('d-M-Y'); } catch (\Throwable $e) { return (string) $v; }
    }
    public static function ymd($v): ?string
    {
        if (!$v) return null;
        try { return Carbon::parse($v)->toDateString(); } catch (\Throwable $e) { return null; }
    }

    /** Status colour names the app knows: green, blue, orange, red, grey, purple. */
    public static function statusColor(?string $s): string
    {
        $s = strtolower((string) $s);
        return match (true) {
            str_contains($s, 'reject') || str_contains($s, 'cancel') || str_contains($s, 'bounce') || str_contains($s, 'void') => 'red',
            str_contains($s, 'draft') || str_contains($s, 'pending') || str_contains($s, 'submitted') || str_contains($s, 'review') || str_contains($s, 'open') => 'orange',
            str_contains($s, 'partial') || str_contains($s, 'progress') || str_contains($s, 'transit') || str_contains($s, 'issued') || str_contains($s, 'dispatch') => 'blue',
            str_contains($s, 'approv') || str_contains($s, 'complete') || str_contains($s, 'received') || str_contains($s, 'clear') || str_contains($s, 'paid') || str_contains($s, 'active') || str_contains($s, 'closed') || str_contains($s, 'posted') => 'green',
            default => 'grey',
        };
    }

    // ── detail sections ──
    /** @param array<string, mixed> $pairs label => value (null / '' values are skipped) */
    public static function fields(?string $title, array $pairs): array
    {
        $items = [];
        foreach ($pairs as $label => $value) {
            if ($value === null || $value === '' || $value === []) continue;
            $items[] = ['label' => (string) $label, 'value' => is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value];
        }
        return ['type' => 'fields', 'title' => $title, 'items' => $items];
    }

    /**
     * @param array $columns [['label'=>..,'align'=>'right'] | 'Label' ...]
     * @param array $rows    list of lists of cell strings
     */
    public static function table(?string $title, array $columns, array $rows, ?array $footer = null): array
    {
        $cols = array_map(fn($c) => is_array($c) ? $c + ['align' => 'left'] : ['label' => $c, 'align' => 'left'], $columns);
        return ['type' => 'table', 'title' => $title, 'columns' => $cols,
            'rows' => array_values(array_map(fn($r) => array_map(fn($v) => $v === null ? '' : (string) $v, array_values($r)), $rows)),
            'footer' => $footer ? array_map(fn($v) => $v === null ? '' : (string) $v, array_values($footer)) : null];
    }

    /** History of a record (who created / changed it) as a table section, or null when nothing is recorded. */
    public static function history($model): ?array
    {
        if (!$model || !\App\Services\ActivityLogger::ready()) return null;
        $logs = \App\Models\ActivityLog::for($model);
        if ($logs->isEmpty()) return null;
        return self::table('History', ['When', 'Who', 'Action', 'Details'], $logs->map(fn($l) => [
            $l->created_at?->format('d-M-y H:i'), $l->user->name ?? 'System', ucfirst($l->event),
            isset($l->changes['_lines']) ? 'lines changed' : (isset($l->changes['_new']) ? '' : collect($l->changes ?? [])->map(fn($p, $k) => str_replace('_', ' ', $k) . ': ' . (is_array($p[0] ?? null) ? '…' : ($p[0] ?? '—')) . ' → ' . (is_array($p[1] ?? null) ? '…' : ($p[1] ?? '—')))->implode('; ')),
        ])->all());
    }

    /** App form to deduct withholding tax on a document (GRN, mill bill, sale invoice). */
    public static function whtForm(string $refType, string $source, string $srcKey, callable $gross, string $what): array
    {
        return ['title' => 'Deduct WHT', 'route' => 'wht_notes.store', 'perm' => 'vouchers.index', 'source' => $source,
            'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
            'fields' => fn($src) => [Ui::input('reference_type', '', 'hidden'), Ui::input('reference_id', '', 'hidden'),
                Ui::req(Ui::input('note_date', 'Date', 'date')), Ui::input('base_amount', 'On amount', 'number'),
                Ui::input('rate', 'WHT %', 'number', ['help' => 'or enter the amount below']), Ui::input('amount', 'WHT amount', 'number'),
                Ui::input('certificate_no', 'Certificate / CPR no.'), Ui::input('remarks', 'Remarks')],
            'values' => fn($src) => ['reference_type' => $refType, 'reference_id' => $src[$srcKey]->id, 'note_date' => now()->toDateString(), 'base_amount' => round($gross($src[$srcKey]), 2)],
            'notes' => $what];
    }

    /** WHT notes of a document as a table section. */
    public static function whtTable(string $refType, int $id): ?array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('wht_notes')) return null;
        $n = \App\Models\WhtNote::forDocument($refType, $id);
        return $n->isEmpty() ? null : self::table('Withholding tax', ['WHT #', 'Date', 'Rate', ['label' => 'Amount', 'align' => 'right'], 'Certificate'],
            $n->map(fn($w) => [$w->wht_no, self::date($w->note_date), $w->rate !== null ? self::qty($w->rate, 3) . '%' : '', $w->currency . ' ' . self::money($w->amount), $w->certificate_no ?? ''])->all());
    }

    public static function text(?string $title, ?string $text): array { return ['type' => 'text', 'title' => $title, 'text' => (string) $text]; }

    /** A list of links to other records (opens their detail in the app). */
    public static function links(?string $title, array $links): array { return ['type' => 'links', 'title' => $title, 'items' => array_values($links)]; }
    public static function link(string $module, $id, string $label, ?string $sub = null): array { return ['module' => $module, 'id' => (int) $id, 'label' => $label, 'subtitle' => $sub]; }

    // ── form inputs ──
    public static function input(string $name, string $label, string $type = 'text', array $extra = []): array
    {
        return array_merge(['name' => $name, 'label' => $label, 'type' => $type, 'required' => false], $extra);
    }
    public static function req(array $f): array { $f['required'] = true; return $f; }

    /** @param iterable $items rows; $value / $label: attribute name or closure */
    public static function options(iterable $items, $value = 'id', $label = 'name'): array
    {
        $out = [];
        foreach ($items as $i) {
            $v = is_callable($value) ? $value($i) : data_get($i, $value);
            $l = is_callable($label) ? $label($i) : data_get($i, $label);
            $out[] = ['value' => (string) $v, 'label' => (string) $l];
        }
        return $out;
    }
    public static function pairs(array $map): array
    {
        $out = [];
        foreach ($map as $v => $l) $out[] = ['value' => (string) $v, 'label' => (string) $l];
        return $out;
    }
    public static function select(string $name, string $label, array $options, array $extra = []): array
    {
        return self::input($name, $label, 'select', ['options' => $options] + $extra);
    }
}
