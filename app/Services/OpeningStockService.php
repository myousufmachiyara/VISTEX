<?php

namespace App\Services;

use App\Models\{Location, LocationStockLedger, OpeningStock, OpeningStockItem, Product, ProductCategory};
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Opening stock at go-live.
 *
 *  Draft    lines can be typed in or imported from Excel, edited, deleted.
 *  Approve  every line goes into the stock ledger as "fresh" stock at its location / lot, and one voucher is posted:
 *           Dr stock account of each product category / Cr Opening Balance Equity. The document is then locked.
 *
 * Greige posted at a processing mill's location is free greige at that mill: it is issued against a
 * Processing (Mill) P.O through the normal Issuance screen, exactly like greige that arrived by gate pass.
 * At a vendor (mill) location only greige fabric is allowed; our own warehouses take any product.
 */
class OpeningStockService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private VoucherService $vouchers,
        private AccountMappingService $mapping,
    ) {}

    // ── Save draft ───────────────────────────────────────────────

    public function create(array $data, array $items, ?int $userId): OpeningStock
    {
        return DB::transaction(function () use ($data, $items, $userId) {
            $doc = OpeningStock::create([
                'doc_no' => $this->numbers->next('opening_stock', 'opening_stocks', 'doc_no', 'OS'),
                'posting_date' => $data['posting_date'], 'status' => OpeningStock::STATUS_DRAFT,
                'remarks' => $data['remarks'] ?? null, 'created_by' => $userId,
            ]);
            $this->saveItems($doc, $items);
            return $doc;
        });
    }

    public function update(OpeningStock $doc, array $data, array $items): OpeningStock
    {
        if (!$doc->isDraft()) throw new \Exception("{$doc->doc_no} is approved and locked — enter a new opening stock for corrections.");
        return DB::transaction(function () use ($doc, $data, $items) {
            $doc->update(['posting_date' => $data['posting_date'], 'remarks' => $data['remarks'] ?? null]);
            $doc->items()->delete();
            $this->saveItems($doc, $items);
            return $doc->fresh('items');
        });
    }

    public function delete(OpeningStock $doc): void
    {
        if (!$doc->isDraft()) throw new \Exception("{$doc->doc_no} is approved — its stock is already in use and cannot be deleted.");
        DB::transaction(function () use ($doc) { $doc->items()->delete(); $doc->delete(); });
    }

    private function saveItems(OpeningStock $doc, array $items): void
    {
        $items = array_values(array_filter($items, fn($i) => (float) ($i['quantity'] ?? 0) != 0 || !empty($i['product_id'])));
        if (!$items) throw new \Exception('Add at least one stock line.');

        $locations = Location::whereIn('id', array_column($items, 'location_id'))->get()->keyBy('id');
        $products = Product::with('category')->whereIn('id', array_column($items, 'product_id'))->get()->keyBy('id');
        $greigeCats = ProductCategory::where('code', 'greige')->pluck('id')->all();

        $n = 0; $qty = 0; $amount = 0; $seen = [];
        foreach ($items as $i => $row) {
            $line = $i + 1;
            $loc = $locations[$row['location_id'] ?? 0] ?? null;
            $p = $products[$row['product_id'] ?? 0] ?? null;
            if (!$loc) throw new \Exception("Line {$line}: choose the location.");
            if (!$p) throw new \Exception("Line {$line}: choose the product.");
            $q = round((float) ($row['quantity'] ?? 0), 3);
            if ($q <= 0) throw new \Exception("Line {$line} ({$p->name}): quantity must be more than 0.");
            if (!$loc->isOwnWarehouse() && !in_array($p->category_id, $greigeCats)) {
                throw new \Exception("Line {$line}: only greige fabric can be put at a mill location ({$loc->name}) — {$p->name} is {$p->category->name}.");
            }
            $rate = round(max(0, (float) ($row['rate'] ?? 0)), 4);
            $lot = trim((string) ($row['lot_no'] ?? '')) ?: null;
            $n++;
            $lot ??= $doc->doc_no . '-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT);   // every opening line gets its own lot
            $key = $loc->id . '|' . $p->id . '|' . $lot;
            if (isset($seen[$key])) throw new \Exception("Line {$line}: {$p->name} lot {$lot} at {$loc->name} is entered twice — merge the two lines.");
            $seen[$key] = true;

            $amt = round($q * $rate, 2);
            OpeningStockItem::create([
                'opening_stock_id' => $doc->id, 'location_id' => $loc->id, 'product_id' => $p->id, 'lot_no' => $lot,
                'bags' => ($row['bags'] ?? '') !== '' ? (float) $row['bags'] : null, 'quantity' => $q, 'rate' => $rate, 'amount' => $amt,
                'supplier_name' => trim((string) ($row['supplier_name'] ?? '')) ?: null, 'remarks' => trim((string) ($row['remarks'] ?? '')) ?: null,
            ]);
            $qty += $q; $amount += $amt;
        }
        $doc->update(['total_quantity' => round($qty, 3), 'total_amount' => round($amount, 2)]);
    }

    // ── Approve: stock + voucher ─────────────────────────────────

    public function approve(OpeningStock $doc, ?int $userId): OpeningStock
    {
        if (!$doc->isDraft()) throw new \Exception("{$doc->doc_no} is already approved.");
        $doc->load('items.product.category');
        if ($doc->items->isEmpty()) throw new \Exception('There are no lines to post.');

        return DB::transaction(function () use ($doc, $userId) {
            // the same lot must not already exist there from another document
            foreach ($doc->items as $it) {
                $clash = LocationStockLedger::where('location_id', $it->location_id)->where('product_id', $it->product_id)
                    ->where('lot_no', $it->lot_no)->where(fn($q) => $q->where('reference_type', '!=', 'OpeningStock')->orWhere('reference_id', '!=', $doc->id))->exists();
                if ($clash) throw new \Exception("Lot {$it->lot_no} of {$it->product->name} already exists at that location — give this line a different lot no.");
            }

            $debits = [];
            foreach ($doc->items as $it) {
                LocationStockLedger::create([
                    'doc_no' => $doc->doc_no, 'location_id' => $it->location_id, 'product_id' => $it->product_id, 'status' => 'fresh',
                    'lot_no' => $it->lot_no, 'quantity' => $it->quantity, 'amount' => $it->amount,
                    'reference_type' => 'OpeningStock', 'reference_id' => $doc->id, 'entry_date' => $doc->posting_date->toDateString(),
                    'remarks' => 'Opening stock' . ($it->supplier_name ? " — from {$it->supplier_name}" : ''),
                ]);
                if ((float) $it->amount > 0) {
                    $acc = $it->product->category->stock_account_id ?? $this->mapping->accountId('stock_in_hand');
                    if (!$acc) throw new \Exception('Account mapping "stock_in_hand" is missing.');
                    $debits[$acc] = ($debits[$acc] ?? 0) + (float) $it->amount;
                }
            }

            if ($debits) {
                $equity = $this->mapping->accountId('opening_balance_equity');
                if (!$equity) throw new \Exception('Account mapping "opening_balance_equity" is missing — set it under Accounts → Account Mapping.');
                $lines = [];
                foreach ($debits as $acc => $amt) $lines[] = ['account_id' => $acc, 'debit' => round($amt, 2), 'credit' => 0];
                $lines[] = ['account_id' => $equity, 'debit' => 0, 'credit' => round(array_sum($debits), 2)];
                $this->vouchers->post('system', $doc->posting_date->toDateString(), $lines, "Opening stock {$doc->doc_no}", 'OpeningStock', $doc->id, $userId);
            }

            $doc->update(['status' => OpeningStock::STATUS_APPROVED, 'approved_by' => $userId, 'approved_at' => now()]);
            return $doc->fresh('items');
        });
    }

    // ── Excel import (fills the form; nothing is saved) ─────────

    // heading (lower-case, spaces collapsed) => field
    private const HEADINGS = [
        'location' => 'location', 'mill' => 'location', 'mill name' => 'location', 'warehouse' => 'location',
        'product' => 'product', 'quality' => 'product', 'fabric quality' => 'product', 'item' => 'product', 'sku' => 'product', 'product sku' => 'product',
        'lot' => 'lot_no', 'lot no' => 'lot_no', 'lot #' => 'lot_no', 'lot no.' => 'lot_no',
        'bags' => 'bags', 'rolls' => 'bags', 'thans' => 'bags', 'bags / rolls' => 'bags',
        'quantity' => 'quantity', 'qty' => 'quantity', 'mtr' => 'quantity', 'meters' => 'quantity', 'balance' => 'quantity', 'balance mtr' => 'quantity',
        'rate' => 'rate', 'rate p/mtr' => 'rate', 'rate per mtr' => 'rate', 'rate per meter' => 'rate',
        'supplier' => 'supplier_name', 'supplier/vendor' => 'supplier_name', 'weaver' => 'supplier_name',
        'remarks' => 'remarks', 'remark' => 'remarks',
    ];

    public const TEMPLATE_HEADINGS = ['Location', 'Product', 'Lot No', 'Bags / Rolls', 'Quantity', 'Rate', 'Supplier', 'Remarks'];

    /** @return array{rows: array, errors: int, warnings: int} each row: fields + ids + 'problems' / 'warnings' */
    public function readImport(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        if (method_exists($reader, 'setReadDataOnly')) $reader->setReadDataOnly(true);
        $sheet = $reader->load($path)->getActiveSheet();

        // heading row: the first of the top 10 rows naming at least Location, Product and Quantity
        $map = null; $headRow = null;
        for ($r = 1; $r <= min(10, $sheet->getHighestDataRow()); $r++) {
            $m = [];
            foreach ($sheet->getRowIterator($r, $r)->current()->getCellIterator() as $cell) {
                $h = strtolower(preg_replace('/\s+/', ' ', trim((string) $cell->getValue())));
                if (isset(self::HEADINGS[$h]) && !in_array(self::HEADINGS[$h], $m)) $m[$cell->getColumn()] = self::HEADINGS[$h];
            }
            if (!array_diff(['location', 'product', 'quantity'], $m)) { $map = $m; $headRow = $r; break; }
        }
        if (!$map) throw new \Exception('The sheet needs a heading row with at least: Location, Product, Quantity. Download the template to see the layout.');

        $locations = Location::active()->with('vendor')->get();
        $products = Product::with('category', 'measurementUnit')->get();
        $greigeCats = ProductCategory::where('code', 'greige')->pluck('id')->all();
        $norm = fn($s) => strtolower(preg_replace('/[^a-z0-9]+/i', '', (string) $s));
        $locIndex = [];
        foreach ($locations as $l) { $locIndex[$norm($l->name)] = $l; if ($l->vendor) $locIndex[$norm($l->vendor->name)] ??= $l; }
        $prodIndex = [];
        foreach ($products as $p) { $prodIndex[$norm($p->sku)] = $p; $prodIndex[$norm($p->name)] ??= $p; }

        $rows = []; $errors = 0; $warnings = 0; $seen = [];
        for ($r = $headRow + 1; $r <= $sheet->getHighestDataRow(); $r++) {
            $v = [];
            foreach ($map as $col => $field) $v[$field] = trim((string) $sheet->getCell($col . $r)->getCalculatedValue());
            if (!array_filter($v, fn($x) => $x !== '')) continue;
            if (preg_match('/\btotal\b/i', $v['location'] . ' ' . $v['product'])) continue; // subtotal / grand total rows

            $problems = []; $warn = [];
            $loc = $locIndex[$norm($v['location'])] ?? null;
            $p = $prodIndex[$norm($v['product'])] ?? null;
            $qty = (float) str_replace(',', '', $v['quantity']);
            $rate = (float) str_replace(',', '', $v['rate'] ?? '');
            if (!$loc) $problems[] = $v['location'] === '' ? 'Location missing' : "Location \"{$v['location']}\" not found — add the mill's location first";
            if (!$p) $problems[] = $v['product'] === '' ? 'Product missing' : "Product \"{$v['product']}\" not found — use the exact product name or SKU";
            if ($qty <= 0) $problems[] = $qty < 0 ? 'Negative balance — opening stock must be more than 0' : 'Quantity missing';
            if ($loc && $p && !$loc->isOwnWarehouse() && !in_array($p->category_id, $greigeCats)) $problems[] = 'Only greige fabric can be put at a mill location';
            if (!$problems && $rate <= 0) $warn[] = 'No rate — stock value will be 0';
            if ($loc && $p) {
                $k = $loc->id . '|' . $p->id . '|' . strtolower($v['lot_no'] ?? '');
                if (($v['lot_no'] ?? '') !== '' && isset($seen[$k])) $problems[] = "Same lot already on sheet row {$seen[$k]}";
                $seen[$k] ??= $r;
            }
            $problems ? $errors++ : ($warn ? $warnings++ : null);

            $rows[] = [
                'sheet_row' => $r, 'location_text' => $v['location'], 'product_text' => $v['product'],
                'location_id' => $loc->id ?? null, 'location_name' => $loc->name ?? null,
                'product_id' => $p->id ?? null, 'product_name' => $p->name ?? null, 'unit' => $p?->measurementUnit->shortcode ?? null,
                'lot_no' => $v['lot_no'] ?? '', 'bags' => $v['bags'] ?? '', 'quantity' => round($qty, 3), 'rate' => round($rate, 4),
                'supplier_name' => $v['supplier_name'] ?? '', 'remarks' => $v['remarks'] ?? '',
                'problems' => $problems, 'warnings' => $warn,
            ];
        }
        if (!$rows) throw new \Exception('No stock rows found under the heading row.');
        return ['rows' => $rows, 'errors' => $errors, 'warnings' => $warnings];
    }
}
