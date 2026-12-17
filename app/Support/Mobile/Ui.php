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
