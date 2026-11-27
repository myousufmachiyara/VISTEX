<?php

namespace App\Services;

use App\Models\{CuttingProgramImport, CuttingProgramLine, Customer, ProductionMaster};
use Illuminate\Support\Facades\{DB, Storage};
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Imports the client's cutting program sheet (the "Cutting Program" tab; any sheet with the same headings works,
 * columns in any order). Upload → preview (new / changed / unchanged / no longer in the sheet) → confirm.
 *
 * A line is the same line on re-import when PO + SKU + design + article + put-up + consignee match; identical
 * repeated rows are told apart by their order. Ship date, quantities, allowance etc. are then updated in place.
 */
class CuttingProgramImportService
{
    // Sheet heading (lower-case, spaces collapsed) => field
    private const HEADINGS = [
        'planned ship date' => 'planned_ship_date', 'ship date' => 'planned_ship_date',
        'customer' => 'customer_name', 'direct/drop ship' => 'shipment_type', 'direct / drop' => 'shipment_type',
        'consignee' => 'consignee', 'po' => 'po_number', 'po #' => 'po_number', 'sku' => 'sku', 'design' => 'design',
        'width' => 'width', 'quality' => 'quality', 'article' => 'article', 'put-up' => 'put_up', 'put up' => 'put_up',
        'total yards' => 'total_yards', 'total units' => 'total_units', '+/- allowance' => 'allowance_pct', '+/- allow.' => 'allowance_pct',
        'tp allowed' => 'tp_allowed', 'tp' => 'tp_allowed', 'bolt/tube size' => 'bolt_tube_size', 'bolt/tube' => 'bolt_tube_size',
        'bellyband' => 'belly_band', 'belly band' => 'belly_band',
    ];
    private const REQUIRED = ['customer_name', 'po_number', 'sku', 'total_yards'];
    private const METERS_PER_YARD = 0.9144;

    // ── 1. Read the file ────────────────────────────────────────────

    /** @return array{sheet:string, rows:array, warnings:array} */
    public function read(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        if (method_exists($reader, 'setReadDataOnly')) $reader->setReadDataOnly(true);
        $book = $reader->load($path);

        // Prefer the "Cutting Program" tab, else the first sheet whose first row has the needed headings
        $sheet = null; $map = null;
        $candidates = $book->getSheetByName('Cutting Program') ? [$book->getSheetByName('Cutting Program')] : $book->getAllSheets();
        foreach ($candidates as $ws) {
            $m = $this->headingMap($ws);
            if (!array_diff(self::REQUIRED, array_values($m))) { $sheet = $ws; $map = $m; break; }
        }
        if (!$sheet) {
            throw new \Exception('No sheet with the cutting program headings was found. The first row needs at least: Customer, PO, SKU, Total Yards.');
        }

        $rows = []; $warnings = [];
        $maxRow = $sheet->getHighestDataRow();
        for ($r = 2; $r <= $maxRow; $r++) {
            $raw = [];
            foreach ($map as $col => $field) $raw[$field] = $this->cell($sheet, $col . $r);
            if (!array_filter($raw, fn($v) => $v !== null && $v !== '')) continue; // blank row

            $row = $this->normalise($raw);
            $row['sheet_row'] = $r;
            $missing = array_filter(self::REQUIRED, fn($f) => $row[$f] === null || $row[$f] === '');
            if ($missing) { $warnings[] = "Row {$r}: skipped — missing " . implode(', ', $missing) . '.'; continue; }
            if ($row['total_yards'] === null) { $warnings[] = "Row {$r}: skipped — Total Yards is not a number."; continue; }
            if ($row['_putup_note']) $warnings[] = "Row {$r}: put-up \"{$row['put_up']}\" {$row['_putup_note']}";
            unset($row['_putup_note']);
            $rows[] = $row;
        }
        if (!$rows) throw new \Exception('The sheet has no cutting program lines.');

        // Identity keys (repeated identical rows get #2, #3 …)
        $seen = [];
        foreach ($rows as &$row) {
            $base = $this->baseKey($row);
            $seen[$base] = ($seen[$base] ?? 0) + 1;
            $row['line_key'] = hash('sha256', $base . '#' . $seen[$base]);
        }
        unset($row);

        return ['sheet' => $sheet->getTitle(), 'rows' => $rows, 'warnings' => $warnings];
    }

    private function headingMap($ws): array
    {
        $map = [];
        $lastCol = $ws->getHighestDataColumn(1);
        foreach ($ws->rangeToArray("A1:{$lastCol}1", null, true, false, true)[1] ?? [] as $col => $title) {
            $k = strtolower(preg_replace('/\s+/', ' ', trim((string) $title)));
            if (isset(self::HEADINGS[$k]) && !in_array(self::HEADINGS[$k], $map, true)) $map[$col] = self::HEADINGS[$k];
        }
        return $map;
    }

    /** Cell value; formulas give the value saved in the file (the sheet's own result). */
    private function cell($ws, string $ref)
    {
        $c = $ws->getCell($ref);
        $v = $c->isFormula() ? $c->getOldCalculatedValue() : $c->getValue();
        if ($v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) $v = $v->getPlainText();
        return is_string($v) ? trim($v) : $v;
    }

    private function normalise(array $r): array
    {
        $text = fn($v, $max = 255) => ($v === null || $v === '' || strcasecmp((string) $v, 'none') === 0) ? null : mb_substr(trim((string) $v), 0, $max);
        $num = fn($v) => is_numeric($v) ? (float) $v : (is_string($v) && is_numeric(str_replace(',', '', $v)) ? (float) str_replace(',', '', $v) : null);

        // Ship date: Excel serial, date object or text
        $date = null; $d = $r['planned_ship_date'] ?? null;
        if (is_numeric($d)) $date = ExcelDate::excelToDateTimeObject((float) $d)->format('Y-m-d');
        elseif ($d instanceof \DateTimeInterface) $date = $d->format('Y-m-d');
        elseif (is_string($d) && $d !== '' && strtotime($d)) $date = date('Y-m-d', strtotime($d));

        // Put-up: a number of yards, a size with a unit ("8 Metres"), or a word ("Sample Yardage")
        $putUpRaw = $r['put_up'] ?? null; $putUpYards = null; $note = null;
        if (is_numeric($putUpRaw)) {
            $putUpYards = (float) $putUpRaw;
        } elseif (is_string($putUpRaw) && preg_match('/^([\d.]+)\s*(m|mtr|mtrs|meter|meters|metre|metres|yd|yds|yard|yards)\b/i', $putUpRaw, $m)) {
            $isMeters = str_starts_with(strtolower($m[2]), 'm');
            $putUpYards = $isMeters ? round((float) $m[1] / self::METERS_PER_YARD, 4) : (float) $m[1];
            if ($isMeters) $note = 'read as ' . rtrim(rtrim(number_format($putUpYards, 3), '0'), '.') . ' yd.';
        }

        // Allowance: 0.1 or "10%" → 10
        $allow = $r['allowance_pct'] ?? null; $allowPct = null;
        if (is_numeric($allow)) $allowPct = (float) $allow <= 1 ? round((float) $allow * 100, 3) : round((float) $allow, 3);
        elseif (is_string($allow) && preg_match('/^([\d.]+)\s*%$/', $allow, $m)) $allowPct = (float) $m[1];

        $yards = $num($r['total_yards'] ?? null);
        $units = $num($r['total_units'] ?? null);
        if ($units === null && $yards !== null && $putUpYards) $units = ceil($yards / $putUpYards - 1e-9);

        return [
            'planned_ship_date' => $date,
            'customer_name' => $text($r['customer_name'] ?? null, 150),
            'shipment_type' => $text($r['shipment_type'] ?? null, 30),
            'consignee' => $text($r['consignee'] ?? null),
            'po_number' => $text($r['po_number'] ?? null, 100),
            'sku' => $text($r['sku'] ?? null, 150),
            'design' => $text($r['design'] ?? null),
            'width' => $text($r['width'] ?? null, 30),
            'quality' => $text($r['quality'] ?? null, 60),
            'article' => $text($r['article'] ?? null, 100),
            'put_up' => $text(is_float($putUpRaw) ? rtrim(rtrim(number_format($putUpRaw, 4, '.', ''), '0'), '.') : $putUpRaw, 60),
            'put_up_yards' => $putUpYards,
            'total_yards' => $yards === null ? null : round($yards, 3),
            'total_units' => $units === null ? null : round($units, 3),
            'allowance_pct' => $allowPct,
            'tp_allowed' => $text($r['tp_allowed'] ?? null, 10),
            'bolt_tube_size' => $text($r['bolt_tube_size'] ?? null, 30),
            'belly_band' => $text($r['belly_band'] ?? null, 10),
            '_putup_note' => $note,
        ];
    }

    private function baseKey(array $r): string
    {
        $n = fn($v) => mb_strtolower(trim((string) $v));
        return implode('|', [$n($r['po_number']), $n($r['sku']), $n($r['design']), $n($r['article']), $n($r['put_up']), $n($r['consignee'])]);
    }

    // ── 2. Preview ──────────────────────────────────────────────────

    /** Compare with what is saved: new / changed (with the fields that change) / unchanged / not in sheet. */
    public function preview(array $parsed): array
    {
        $existing = CuttingProgramLine::whereIn('line_key', array_column($parsed['rows'], 'line_key'))->get()->keyBy('line_key');
        $new = []; $changed = []; $same = 0;
        foreach ($parsed['rows'] as $row) {
            $line = $existing[$row['line_key']] ?? null;
            if (!$line) { $new[] = $row; continue; }
            $diff = $this->diff($line, $row);
            $diff ? $changed[] = ['row' => $row, 'diff' => $diff] : $same++;
        }
        $missing = CuttingProgramLine::whereNotIn('line_key', array_column($parsed['rows'], 'line_key'))->where('in_latest_sheet', true)
            ->orderBy('planned_ship_date')->orderBy('po_number')->get();
        return compact('new', 'changed', 'same', 'missing');
    }

    private function diff(CuttingProgramLine $line, array $row): array
    {
        $out = [];
        foreach (CuttingProgramLine::DATA_FIELDS as $f) {
            $old = $line->$f instanceof \DateTimeInterface ? $line->$f->format('Y-m-d') : $line->$f;
            $new = $row[$f] ?? null;
            $same = (is_numeric($old) || is_numeric($new)) ? abs((float) $old - (float) $new) < 0.0005 && (($old === null) === ($new === null))
                                                           : (string) $old === (string) $new;
            if (!$same) $out[$f] = [$old, $new];
        }
        return $out;
    }

    // ── 3. Apply ────────────────────────────────────────────────────

    public function apply(array $parsed, string $fileName, int $userId): CuttingProgramImport
    {
        return DB::transaction(function () use ($parsed, $fileName, $userId) {
            $p = $this->preview($parsed);
            $import = CuttingProgramImport::create([
                'file_name' => mb_substr($fileName, 0, 255), 'sheet' => $parsed['sheet'], 'rows_total' => count($parsed['rows']),
                'added' => count($p['new']), 'updated' => count($p['changed']), 'unchanged' => $p['same'], 'not_in_sheet' => $p['missing']->count(),
                'warnings' => $parsed['warnings'] ?: null, 'imported_by' => $userId,
            ]);

            $customers = Customer::pluck('id', 'name')->mapWithKeys(fn($id, $name) => [mb_strtolower(trim($name)) => $id]);
            $articles = ProductionMaster::ofType('article')->pluck('id', 'name')->mapWithKeys(fn($id, $name) => [mb_strtolower($name) => $id]);

            foreach ($parsed['rows'] as $row) {
                $data = array_intersect_key($row, array_flip(array_merge(CuttingProgramLine::DATA_FIELDS, ['line_key', 'sheet_row'])));
                $data['customer_id'] = $customers[mb_strtolower((string) $row['customer_name'])] ?? null;
                $data['article_id'] = $articles[mb_strtolower((string) $row['article'])] ?? null;
                $data['in_latest_sheet'] = true;
                $data['last_import_id'] = $import->id;
                CuttingProgramLine::updateOrCreate(['line_key' => $row['line_key']], $data);
            }
            if ($p['missing']->isNotEmpty()) {
                CuttingProgramLine::whereIn('id', $p['missing']->pluck('id'))->update(['in_latest_sheet' => false]);
            }
            return $import;
        });
    }

    // ── Upload holding area between preview and confirm ─────────────

    public function stash(array $parsed, string $fileName): string
    {
        $token = bin2hex(random_bytes(16));
        Storage::disk('local')->put("cutting-program-imports/{$token}.json", json_encode(['file' => $fileName, 'parsed' => $parsed]));
        return $token;
    }

    public function unstash(string $token): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || !Storage::disk('local')->exists("cutting-program-imports/{$token}.json")) {
            throw new \Exception('This upload has expired. Please upload the sheet again.');
        }
        return json_decode(Storage::disk('local')->get("cutting-program-imports/{$token}.json"), true);
    }

    public function forget(string $token): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token)) Storage::disk('local')->delete("cutting-program-imports/{$token}.json");
    }
}
