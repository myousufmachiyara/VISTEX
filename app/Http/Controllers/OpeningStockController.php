<?php

namespace App\Http\Controllers;

use App\Models\{Location, OpeningStock, Product, ProductCategory};
use App\Services\OpeningStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Opening stock at go-live: own warehouses and greige lying at the mills. */
class OpeningStockController extends Controller
{
    public function __construct(private OpeningStockService $service) {}

    public function index(Request $request)
    {
        $docs = OpeningStock::with('creator')->withCount('items')
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->orderByDesc('posting_date')->orderByDesc('id')->get();
        return view('opening_stock.index', compact('docs'));
    }

    private function formData(): array
    {
        $locations = Location::active()->with('vendor')->orderByRaw('vendor_id IS NOT NULL')->orderBy('name')->get();
        $greigeCats = ProductCategory::where('code', 'greige')->pluck('id')->all();
        $products = Product::active()->with('category', 'measurementUnit')->orderBy('name')->get()
            ->map(fn($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'unit' => $p->measurementUnit->shortcode ?? '',
                'category' => $p->category->name ?? '', 'greige' => in_array($p->category_id, $greigeCats)])->values();
        return compact('locations', 'products');
    }

    public function create()
    {
        return view('opening_stock.form', $this->formData() + ['doc' => null, 'lines' => []]);
    }

    public function edit($id)
    {
        $doc = OpeningStock::with('items')->findOrFail($id);
        if (!$doc->isDraft()) return redirect()->route('opening_stock.show', $id)->with('error', "{$doc->doc_no} is approved and locked.");
        $lines = $doc->items->map(fn($i) => $i->only(['location_id', 'product_id', 'lot_no', 'bags', 'quantity', 'rate', 'supplier_name', 'remarks']))->values()->all();
        return view('opening_stock.form', $this->formData() + compact('doc', 'lines'));
    }

    private function rules(): array
    {
        return [
            'posting_date'          => 'required|date',
            'remarks'               => 'nullable|string|max:1000',
            'items'                 => 'required|array|min:1',
            'items.*.location_id'   => 'required|exists:locations,id',
            'items.*.product_id'    => 'required|exists:products,id',
            'items.*.lot_no'        => 'nullable|string|max:100',
            'items.*.bags'          => 'nullable|numeric|min:0',
            'items.*.quantity'      => 'required|numeric|gt:0',
            'items.*.rate'          => 'nullable|numeric|min:0',
            'items.*.supplier_name' => 'nullable|string|max:191',
            'items.*.remarks'       => 'nullable|string|max:255',
        ];
    }

    private const MESSAGES = [
        'items.*.location_id.required' => 'Every line needs a location.',
        'items.*.product_id.required'  => 'Every line needs a product.',
        'items.*.quantity.gt'          => 'Every line needs a quantity more than 0.',
    ];

    public function store(Request $request)
    {
        $request->validate($this->rules(), self::MESSAGES);
        try {
            $doc = $this->service->create($request->only('posting_date', 'remarks'), $request->input('items', []), auth()->id());
            Log::info('[OpeningStock] Created', ['id' => $doc->id, 'by' => auth()->id()]);
            return redirect()->route('opening_stock.show', $doc->id)->with('success', "{$doc->doc_no} saved as Draft. Check the lines, then Approve to post the stock.");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $request->validate($this->rules(), self::MESSAGES);
        try {
            $doc = $this->service->update(OpeningStock::findOrFail($id), $request->only('posting_date', 'remarks'), $request->input('items', []));
            return redirect()->route('opening_stock.show', $doc->id)->with('success', "{$doc->doc_no} updated.");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show($id)
    {
        $doc = OpeningStock::with('items.location.vendor', 'items.product.measurementUnit', 'creator', 'approver')->findOrFail($id);
        $voucher = \App\Models\Voucher::with('entries.account')->where('reference_type', 'OpeningStock')->where('reference_id', $doc->id)->first();
        return view('opening_stock.show', compact('doc', 'voucher'));
    }

    public function approve($id)
    {
        try {
            $doc = $this->service->approve(OpeningStock::findOrFail($id), auth()->id());
            Log::info('[OpeningStock] Approved', ['id' => $doc->id, 'by' => auth()->id()]);
            return back()->with('success', "{$doc->doc_no} approved — the stock is now available. Greige at a mill can be issued against a Processing P.O from Issuance.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy($id)
    {
        try {
            $doc = OpeningStock::findOrFail($id);
            $this->service->delete($doc);
            return redirect()->route('opening_stock.index')->with('success', "{$doc->doc_no} deleted.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    // POST: read an Excel / CSV file and send its lines back to fill the form (nothing is saved here)
    public function importPreview(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240']);
        try {
            return response()->json($this->service->readImport($request->file('file')->getRealPath()));
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // CSV template with the headings the import understands, and one example row per kind of location
    public function template()
    {
        $mill = Location::active()->whereNotNull('vendor_id')->orderBy('name')->value('name') ?? 'Gul Ahmed Textile - Mill';
        $own = Location::active()->whereNull('vendor_id')->orderBy('name')->value('name') ?? 'Main Warehouse';
        $greige = Product::whereIn('category_id', ProductCategory::where('code', 'greige')->pluck('id'))->orderBy('name')->value('name') ?? 'CT 20x20/60x60-50" CMD';
        $rows = [
            OpeningStockService::TEMPLATE_HEADINGS,
            [$mill, $greige, '', '', '11029', '210', 'Weaver name', 'Lying at mill on go-live'],
            [$own, $greige, 'LOT-001', '40', '4000', '205', '', ''],
        ];
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            foreach ($rows as $r) fputcsv($out, $r);
            fclose($out);
        }, 'opening_stock_template.csv', ['Content-Type' => 'text/csv']);
    }
}
