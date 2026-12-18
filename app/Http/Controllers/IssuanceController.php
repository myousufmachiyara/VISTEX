<?php

namespace App\Http\Controllers;

use App\Models\{Customer, Issuance, Job, Location, LocationStockLedger, Product, ProductCategory, PurchaseOrder};
use App\Services\IssuanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class IssuanceController extends Controller
{
    public function __construct(private IssuanceService $service) {}

    private const MESSAGES = [
        'items.required' => 'No lines were sent. Select the job / PO and wait for its lines to load, then enter the quantities.',
        'job_id.required' => 'Select the customer job.',
        'customer_id.required' => 'Select the customer.',
    ];

    public function index(Request $request)
    {
        $issuances = Issuance::with('purchaseOrder.vendor', 'job.customer', 'sourceLocation', 'destinationLocation', 'items.product')
            ->when($request->filled('type'), fn($q) => $q->where('issue_type', $request->type))
            ->orderByDesc('issue_date')->orderByDesc('id')->get();

        return view('issuances.index', compact('issuances'));
    }

    public function create(Request $request)
    {
        $type = $request->get('type');
        if ($type && !isset(Issuance::TYPES[$type])) $type = null;
        if ($type && !Issuance::TYPES[$type]['active']) {
            $t = Issuance::TYPES[$type];
            return redirect()->route('issuances.create')->with('error', $t['label'] . (!empty($t['retired']) ? ' is retired. ' . $t['help'] : ' is locked pending client discussion.'));
        }

        return view('issuances.create', array_merge($this->formData($type), [
            'issuance' => null,
            'preselectPo' => $request->integer('purchase_order_id') ?: null,
        ]));
    }

    public function edit($id)
    {
        $issuance = Issuance::with('items.product', 'purchaseOrder', 'job')->findOrFail($id);
        if ($issuance->isWarehouseToMill()) {
            return redirect()->route('issuances.show', $id)->with('error', 'This issuance sent greige straight from the warehouse (older method). Delete it and issue again at the mill.');
        }
        return view('issuances.create', array_merge($this->formData($issuance->issue_type, $issuance->job_id), [
            'issuance' => $issuance, 'preselectPo' => $issuance->purchase_order_id,
        ]));
    }

    /** Approved customer jobs with something still to deliver (+ the one being edited). */
    private function openJobs(?int $includeJobId = null)
    {
        return Job::with('customer:id,name')
            ->where(fn($q) => $q->where(fn($o) => $o->approved()->whereHas('items', fn($i) => $i->where(fn($w) => $w->whereColumn('quantity_fulfilled', '<', 'quantity')->orWhereNull('quantity_fulfilled'))))
                ->when($includeJobId, fn($q2) => $q2->orWhere('id', $includeJobId)))
            ->orderByDesc('id')->get(['id', 'job_no', 'customer_id', 'customer_po_number', 'status']);
    }

    private function formData(?string $type, ?int $jobId = null): array
    {
        $jobs = $type === 'fabric_cutting' ? $this->openJobs($jobId) : collect();

        $poType = $type ? Issuance::TYPES[$type]['po_type'] : null;
        $orders = $poType
            ? PurchaseOrder::where('type', $poType)->whereNull('reprocess_of_po_id')
                ->whereIn('status', [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_ISSUED, PurchaseOrder::STATUS_PARTIAL])
                ->with('vendor')->orderByDesc('order_date')->get()
            : collect();

        return [
            'type'       => $type,
            'types'      => Issuance::TYPES,
            'orders'     => $orders,
            'jobs'       => $jobs,
            'customers'  => $jobs->pluck('customer')->filter()->unique('id')->sortBy('name')->values(),
            'warehouses' => Location::own()->active()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']),
        ];
    }

    // AJAX: job lines (required / issued in yards) + QC-passed processed fabric in this warehouse
    public function jobDetails(Request $request, $jobId)
    {
        try {
            // The cutting issuance needs the 2026_11_18 migration (issuance_items.job_item_id / grade)
            if (!\Illuminate\Support\Facades\Schema::hasColumn('issuance_items', 'job_item_id')) {
                return response()->json(['message' => 'Database is not updated — run "php artisan migrate" on the server.'], 500);
            }

            $job = Job::with('items', 'customer')->findOrFail($jobId);
            $sourceId = $request->integer('source_location_id') ?: Location::defaultId();
            $req = $this->service->jobRequirement($job, $request->integer('exclude') ?: null);
            $production = app(\App\Services\ProductionService::class);

            // Processed fabric in this warehouse by product / lot / grade (grouped on plain columns only)
            $productIds = Product::where('category_id', ProductCategory::where('code', 'processed')->value('id'))->pluck('id');
            $stock = $sourceId && $productIds->isNotEmpty()
                ? LocationStockLedger::where('location_id', $sourceId)->where('status', 'fresh')->whereIn('product_id', $productIds)
                    ->groupBy('product_id', 'lot_no', 'grade')
                    ->selectRaw('product_id, lot_no, grade, SUM(quantity) AS qty')
                    ->havingRaw('SUM(quantity) > 0.0005')->get()
                : collect();
            $products = Product::whereIn('id', $stock->pluck('product_id')->unique())->get()->keyBy('id');

            $rows = $stock->map(function ($r) use ($production, $products, $sourceId) {
                $p = $products[$r->product_id] ?? null;
                $attrs = $p?->getAttribute('attributes');
                if (is_string($attrs)) $attrs = json_decode($attrs, true);
                $attrs = is_array($attrs) ? $attrs : [];
                // Only meters from GRNs still in QC are held back
                $held = $production->qcHeldQty($sourceId, (int) $r->product_id, $r->lot_no, $r->grade);
                $free = max(0, (float) $r->qty - $held);
                return [
                    'product_id' => (int) $r->product_id, 'product' => $p->name ?? '', 'lot_no' => $r->lot_no, 'grade' => $r->grade,
                    'pattern' => $attrs['design_code'] ?? null, 'color' => $attrs['color'] ?? null,
                    'qty_m' => round($free, 3), 'qty_yd' => Issuance::toYards($free), 'held_m' => round($held, 3),
                    'qc_pending' => $free <= 0.0005,
                ];
            })->sortBy(fn($r) => [$r['product'], (string) $r['lot_no'], (string) $r['grade']])->values();

            // Why nothing can be issued (shown on the form)
            $hint = null;
            if ($rows->where('qc_pending', false)->isEmpty()) {
                $loc = Location::find($sourceId);
                if ($rows->isNotEmpty()) {
                    $grns = $rows->pluck('lot_no')->unique()->filter()
                        ->flatMap(fn($lot) => $production->qcOpenReceivings($lot)->map(fn($g) => "{$g->receiving_no} (lot {$lot}, QC {$g->qc_status})"))->unique();
                    $hint = 'Processed fabric at ' . ($loc->name ?? 'this warehouse') . ' is still waiting for QC: ' . $grns->implode(', ') . '. Close QC on those GRNs first.';
                } else {
                    $elsewhere = LocationStockLedger::where('status', 'fresh')->whereIn('product_id', $productIds)
                        ->groupBy('location_id')->havingRaw('SUM(quantity) > 0.0005')->pluck('location_id');
                    $names = Location::whereIn('id', $elsewhere)->pluck('name');
                    $hint = 'No processed fabric in stock at ' . ($loc->name ?? 'this warehouse') . '.'
                        . ($names->isNotEmpty() ? ' Processed fabric is at: ' . $names->implode(', ') . ' — choose that warehouse or move it here.' : ' None is in stock at any warehouse — check that the fabric product is in the "Processed Fabric" category.');
                }
            }

            return response()->json([
                'customer' => $job->customer->name ?? '',
                'customer_id' => $job->customer_id,
                'lines' => $job->items->map(fn($i) => [
                    'id' => $i->id, 'collection' => $i->collection, 'design' => $i->design, 'color' => $i->color_scheme,
                    'pattern_code' => $i->pattern_code,
                    'required_yd' => $req[$i->id]['required_yd'] ?? 0, 'issued_yd' => $req[$i->id]['issued_yd'] ?? 0,
                ])->values(),
                'stock' => $rows,
                'hint' => $hint,
            ]);
        } catch (\Throwable $e) {
            Log::error('[Issuance] job-details failed', ['job' => $jobId, 'message' => $e->getMessage(), 'at' => $e->getFile() . ':' . $e->getLine()]);
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    // AJAX: what may be issued against this PO from this warehouse
    public function poDetails(Request $request, $poId)
    {
        $po = PurchaseOrder::with('vendor', 'items.product', 'warpProduct', 'weftProduct')->findOrFail($poId);
        $sourceId = $request->integer('source_location_id') ?: Location::defaultId();
        $excludeId = $request->integer('exclude') ?: null;

        if ($po->type === 'weaving') {
            $req = $this->service->yarnRequirement($po, $excludeId);
            $lines = [];
            foreach ($req as $productId => $r) {
                $product = Product::find($productId);
                $lines[] = array_merge($r, [
                    'product_id' => $productId, 'product_name' => $product->name ?? '',
                    'role' => $productId == $po->warp_product_id && $productId == $po->weft_product_id ? 'Warp + Weft'
                        : ($productId == $po->warp_product_id ? 'Warp' : 'Weft'),
                    'available' => $sourceId ? round(LocationStockLedger::balance($sourceId, $productId), 3) : 0,
                    'lots' => $sourceId ? LocationStockLedger::availableLots($sourceId, $productId) : [],
                ]);
            }
            return response()->json(['type' => 'weaving', 'vendor' => $po->vendor->name ?? '', 'lines' => $lines]);
        }

        // processing: greige already at this mill (by mill lot #), issued from the mill's own location
        $mills = Location::where('vendor_id', $po->vendor_id)->active()->orderBy('name')->get(['id', 'name', 'in_charge_user_id']);
        $millId = $request->integer('source_location_id');
        if (!$mills->contains('id', $millId)) $millId = $mills->first()->id ?? null;

        $greigeCategoryIds = ProductCategory::where('code', 'greige')->pluck('id');
        $stock = $millId ? LocationStockLedger::where('location_id', $millId)->where('status', 'fresh')
            ->whereHas('product', fn($q) => $q->whereIn('category_id', $greigeCategoryIds))
            ->groupBy('product_id')->selectRaw('product_id, SUM(quantity) as qty')->having('qty', '>', 0.001)
            ->with('product')->get() : collect();

        $issued = \App\Models\IssuanceItem::whereHas('issuance', fn($q) => $q->where('purchase_order_id', $po->id)
                ->when($excludeId, fn($q2) => $q2->where('id', '!=', $excludeId)))->sum('quantity');

        return response()->json([
            'type' => 'processing',
            'vendor' => $po->vendor->name ?? '',
            'sources' => $mills->map(fn($l) => ['id' => $l->id, 'name' => $l->name,
                'can_issue' => Issuance::canIssueAt($l, auth()->user())])->values(),
            'source_id' => $millId,
            'po_total' => round((float) $po->items->sum('quantity'), 3),
            'issued' => round((float) $issued, 3),
            'po_items' => $po->items->map(fn($i) => [
                'id' => $i->id, 'label' => trim(($i->pattern_code ?? '') . ' ' . ($i->description ?? $i->product->name ?? '')),
                'quantity' => (float) $i->quantity,
            ]),
            'stock' => $stock->map(fn($r) => [
                'product_id' => $r->product_id, 'product_name' => $r->product->name ?? '', 'available' => round((float) $r->qty, 3),
                'lots' => LocationStockLedger::availableLots($millId, $r->product_id),
            ])->values(),
        ]);
    }

    private function rules(?string $type = null): array
    {
        if ($type === 'fabric_cutting') {
            return [
                'customer_id'             => 'required|exists:customers,id',
                'job_id'                  => 'required|exists:job_orders,id',
                'source_location_id'      => 'required|exists:locations,id',
                'issue_date'              => 'required|date',
                'remarks'                 => 'nullable|string',
                'items'                   => 'required|array|min:1',
                'items.*.job_item_id'     => 'required|exists:job_order_items,id',
                'items.*.product_id'      => 'required|exists:products,id',
                'items.*.lot_no'          => 'nullable|string|max:100',
                'items.*.grade'           => 'nullable|string|max:5',
                'items.*.quantity_yd'     => 'nullable|numeric|min:0',
                'items.*.bags'            => 'nullable|numeric|min:0',
                'attachments.*'           => 'nullable|file|max:5120',
                'prepared_by_name'        => 'nullable|string|max:100',
                'received_by_name'        => 'nullable|string|max:100',
            ] + ChallanController::TRANSPORT_RULES;
        }
        return [
            'purchase_order_id'       => 'required|exists:purchase_orders,id',
            'source_location_id'      => 'required|exists:locations,id',
            'destination_location_id' => 'nullable|exists:locations,id',
            'issue_date'              => 'required|date',
            'remarks'                 => 'nullable|string',
            'items'                   => 'required|array|min:1',
            'items.*.product_id'      => 'required|exists:products,id',
            'items.*.quantity'        => 'nullable|numeric|min:0',
            'items.*.lot_no'          => 'nullable|string|max:100',
            'items.*.bags'            => 'nullable|numeric|min:0',
            'items.*.purchase_order_item_id' => 'nullable|exists:purchase_order_items,id',
            'attachments.*'           => 'nullable|file|max:5120',
            'prepared_by_name'        => 'nullable|string|max:100',
            'received_by_name'        => 'nullable|string|max:100',
        ] + ChallanController::TRANSPORT_RULES;
    }

    // Greige for processing: only the mill location's in-charge (or a superadmin) issues
    private function assertMillInCharge(Request $request, string $type): void
    {
        if ($type !== 'greige_processing') return;
        $loc = Location::find($request->integer('source_location_id'));
        if (!Issuance::canIssueAt($loc, auth()->user())) {
            throw new \Exception('Only the in-charge of ' . ($loc->name ?? 'the mill location') . ' (or a superadmin) can issue greige there.');
        }
    }

    private function storeAttachments(Request $request, array $existing = []): ?array
    {
        foreach ($request->file('attachments', []) as $file) $existing[] = $file->store('issuance_attachments', 'public');
        return $existing ?: null;
    }

    public function store(Request $request)
    {
        $request->validate(array_merge($this->rules($request->issue_type), ['issue_type' => 'required|in:' . implode(',', array_keys(Issuance::TYPES))]), self::MESSAGES);
        try {
            $this->assertMillInCharge($request, $request->issue_type);
            $issuance = $this->service->create(
                array_merge($request->except('attachments'), ['attachments' => $this->storeAttachments($request)]),
                $request->items, auth()->id()
            );
            Log::info('[Issuance] Created', ['id' => $issuance->id, 'type' => $issuance->issue_type, 'by' => auth()->id()]);
            return redirect()->route('issuances.show', $issuance->id)->with('success', $issuance->issue_no . ' posted.');
        } catch (\Exception $e) {
            Log::error('[Issuance] Store failed', ['message' => $e->getMessage()]);
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $issuance = Issuance::with('items.product', 'purchaseOrder', 'job')->findOrFail($id);
        $request->validate($this->rules($issuance->issue_type), self::MESSAGES);
        try {
            $this->assertMillInCharge($request, $issuance->issue_type);
            $this->service->update($issuance,
                array_merge($request->except('attachments'), ['attachments' => $this->storeAttachments($request, $issuance->attachments ?? [])]),
                $request->items, auth()->id());
            return redirect()->route('issuances.show', $issuance->id)->with('success', 'Issuance updated.');
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show($id)
    {
        $issuance = Issuance::with('items.product.measurementUnit', 'items.jobItem', 'purchaseOrder.vendor', 'job.customer', 'sourceLocation', 'destinationLocation', 'creator', 'gateOutUser')->findOrFail($id);
        $requirement = $issuance->isForCutting() && $issuance->job ? $this->service->jobRequirement($issuance->job->load('items')) : [];
        return view('issuances.show', compact('issuance', 'requirement'));
    }

    /** Gatekeeper checks the yarn against the issuance and lets it out of the warehouse. */
    public function gateOut(Request $request, $id)
    {
        $issuance = Issuance::findOrFail($id);
        if (!$issuance->awaitsGate()) return back()->with('error', $issuance->needsGatePass() ? 'This yarn has already left the gate.' : 'Greige issued at the mill does not go through the gate.');
        $data = $request->validate(['vehicle_no' => 'nullable|string|max:50', 'driver_name' => 'nullable|string|max:100',
            'driver_contact' => 'nullable|string|max:50', 'gate_remarks' => 'nullable|string|max:500']);
        $issuance->update([
            'vehicle_no' => $data['vehicle_no'] ?: $issuance->vehicle_no, 'driver_name' => $data['driver_name'] ?: $issuance->driver_name,
            'driver_contact' => $data['driver_contact'] ?: $issuance->driver_contact, 'gate_remarks' => $data['gate_remarks'] ?? null,
            'gate_out_at' => now(), 'gate_out_by' => auth()->id(), 'updated_by' => auth()->id(),
        ]);
        return back()->with('success', $issuance->issue_no . ' — yarn let out through the gate.');
    }

    public function destroy($id)
    {
        try {
            $issuance = Issuance::with('items.product', 'purchaseOrder', 'sourceLocation')->findOrFail($id);
            if ($issuance->issue_type === 'greige_processing' && !$issuance->isWarehouseToMill()
                && !Issuance::canIssueAt($issuance->sourceLocation, auth()->user())) {
                throw new \Exception('Only the mill location in-charge (or a superadmin) can reverse this issuance.');
            }
            $this->service->delete($issuance);
            return redirect()->route('issuances.index')->with('success', "{$issuance->issue_no} reversed and deleted.");
        } catch (\Exception $e) {
            Log::error('[Issuance] Destroy failed', ['id' => $id, 'message' => $e->getMessage()]);
            return back()->with('error', $e->getMessage());
        }
    }

    public function print($id)
    {
        $issuance = Issuance::with('items.product.measurementUnit', 'items.jobItem', 'purchaseOrder.vendor', 'job.customer', 'sourceLocation', 'destinationLocation', 'gateOutUser')->findOrFail($id);
        $cutting = $issuance->isForCutting();

        $pdf = new \App\Services\myPDF();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAuthor('VISTEX (Private) Limited');
        $pdf->SetTitle($issuance->issue_no);
        $pdf->AddPage();

        $logoPath = public_path('assets/img/vistex-logo.png');
        if (file_exists($logoPath)) $pdf->Image($logoPath, 12, 8, 60);

        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetXY(110, 10);
        $pdf->Cell(90, 8, $issuance->needsGatePass() ? 'YARN ISSUANCE — GATE PASS' : strtoupper($issuance->type_label), 0, 1, 'R');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetXY(110, 18);
        $pdf->Cell(90, 6, $issuance->issue_no . '  ·  ' . $issuance->issue_date->format('d-M-Y'), 0, 1, 'R');
        $pdf->Ln(15);

        $info = '<table border="1" cellpadding="4" style="font-size:10px;">
            <tr><td width="20%"><b>' . ($cutting ? 'Customer' : 'Issued To') . '</b></td><td width="30%">' . e($cutting ? ($issuance->job->customer->name ?? '-') : ($issuance->purchaseOrder->vendor->name ?? '-')) . '</td>
                <td width="20%"><b>Against</b></td><td width="30%">' . e($issuance->against_no ?? '-') . '</td></tr>
            <tr><td><b>From</b></td><td>' . e($issuance->sourceLocation->name ?? '-') . '</td>
                <td><b>To</b></td><td>' . e($issuance->destinationLocation->name ?? ($cutting ? 'Cutting department' : ($issuance->purchaseOrder->vendor->name ?? '-'))) . '</td></tr>
' . ($cutting ? '' : '
            <tr><td><b>Vehicle No.</b></td><td>' . e($issuance->vehicle_no ?: '-') . '</td>
                <td><b>Total Bags</b></td><td>' . ($issuance->no_of_bags !== null ? rtrim(rtrim(number_format((float) $issuance->no_of_bags, 2), '0'), '.') : '-') . '</td></tr>
            <tr><td><b>Driver</b></td><td>' . e($issuance->driver_name ?: '-') . '</td>
                <td><b>Driver Contact</b></td><td>' . e($issuance->driver_contact ?: '-') . '</td></tr>') . ($issuance->needsGatePass() ? '
            <tr><td><b>Gate Out</b></td><td colspan="3">' . ($issuance->gate_out_at ? e($issuance->gate_out_at->format('d-M-Y H:i') . ' · ' . ($issuance->gateOutUser->name ?? '') . ($issuance->gate_remarks ? ' · ' . $issuance->gate_remarks : '')) : 'Not yet — to be checked and let out at the gate') . '</td></tr>' : '') . '
        </table>';
        $pdf->SetFont('helvetica', '', 10);
        $pdf->writeHTML($info, true, false, false, false, '');
        $pdf->Ln(3);

        $html = '<table border="1" cellpadding="4" style="font-size:10px;">
            <tr style="font-weight:bold;background-color:#f5f5f5;"><th width="6%">#</th><th width="38%">Item</th><th width="18%">Lot</th><th width="16%" align="right">Quantity</th><th width="10%">Unit</th><th width="12%" align="right">Bags</th></tr>';
        $bagFmt = fn($v) => $v === null ? '-' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
        if ($cutting) {
            // Fabric for cutting: job line, fabric, lot/grade, yards (meters), required and %
            $req = $issuance->job ? $this->service->jobRequirement($issuance->job->load('items')) : [];
            $html = '<table border="1" cellpadding="4" style="font-size:9px;">
                <tr style="font-weight:bold;background-color:#f5f5f5;"><th width="4%">#</th><th width="22%">Collection / Design / Color</th><th width="22%">Fabric</th><th width="14%">Lot / Grade</th><th width="10%" align="right">Issued yd</th><th width="9%" align="right">Meters</th><th width="10%" align="right">Required yd</th><th width="9%" align="right">%</th></tr>';
            foreach ($issuance->items as $i => $item) {
                $ji = $item->jobItem; $r = $req[$item->job_item_id] ?? ['required_yd' => 0, 'issued_yd' => 0];
                $pct = IssuanceService::cuttingPercent($r['required_yd'], $r['issued_yd']);
                $html .= '<tr><td>' . ($i + 1) . '</td><td>' . e(trim(implode(' / ', array_filter([$ji->collection ?? null, $ji->design ?? null, $ji->color_scheme ?? null])))) . '</td>
                    <td>' . e($item->product->name ?? '') . '</td><td>' . e(($item->lot_no ?? '-') . ' / ' . ($item->grade ?? '-')) . '</td>
                    <td align="right">' . number_format($item->quantity_yd, 2) . '</td><td align="right">' . number_format($item->quantity, 2) . '</td>
                    <td align="right">' . number_format($r['required_yd'], 2) . '</td><td align="right">' . ($pct !== null ? number_format($pct, 1) . '%' : '-') . '</td></tr>';
            }
            $html .= '<tr><td colspan="4" align="right"><b>Total</b></td><td align="right"><b>' . number_format(Issuance::toYards((float) $issuance->total_quantity), 2) . '</b></td><td align="right"><b>' . number_format($issuance->total_quantity, 2) . '</b></td><td colspan="2" align="right">% = required ÷ issued × 100</td></tr></table>';
            $pdf->writeHTML($html, true, false, false, false, '');
        } else {
        foreach ($issuance->items as $i => $item) {
            $html .= '<tr><td>' . ($i + 1) . '</td><td>' . e($item->product->name ?? '') . '</td><td>' . e($item->lot_no ?? '') . '</td>
                <td align="right">' . number_format($item->quantity, 3) . '</td><td>' . e($item->product->measurementUnit->shortcode ?? '') . '</td>
                <td align="right">' . $bagFmt($item->bags) . '</td></tr>';
        }
        $html .= '<tr><td colspan="3" align="right"><b>Total</b></td><td align="right"><b>' . number_format($issuance->total_quantity, 3) . '</b></td><td></td><td align="right"><b>' . $bagFmt($issuance->no_of_bags) . '</b></td></tr></table>';
        $pdf->writeHTML($html, true, false, false, false, '');
        }

        if ($issuance->remarks) { $pdf->Ln(2); $pdf->MultiCell(0, 5, 'Remarks: ' . $issuance->remarks, 0, 'L'); }

        // Signature places: one box each for Prepared By and Received By (name, signature, date)
        $pdf->Ln(10);
        $sigBox = fn(string $title, ?string $name) => '<td width="47%" style="border:1px solid #333;">'
            . '<b>' . $title . '</b><br><br>'
            . 'Name: ' . ($name ? '<b>' . e($name) . '</b>' : '______________________________') . '<br><br><br>'
            . 'Signature: ______________________________<br><br>'
            . 'Date: ____________________</td>';
        $pdf->writeHTML('<table cellpadding="6" width="100%" style="font-size:10px;"><tr>'
            . $sigBox($cutting ? 'ISSUED BY (WAREHOUSE)' : 'PREPARED BY', $issuance->prepared_by_name)
            . '<td width="6%"></td>'
            . $sigBox($cutting ? 'RECEIVED BY (CUTTING)' : 'RECEIVED BY (MILL)', $issuance->received_by_name)
            . '</tr></table>', true, false, false, false, '');

        return $pdf->Output($issuance->issue_no . '.pdf', 'I');
    }
}