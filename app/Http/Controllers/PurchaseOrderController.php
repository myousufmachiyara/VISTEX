<?php
namespace App\Http\Controllers;

use App\Models\{PurchaseOrder, PurchaseOrderItem, Vendor, ProductCategory, Product, Location, TaxMaster, Broker, ServiceType, Forecast, MeasurementUnit, Job};
use App\Services\{PurchaseOrderService, CpoFormulaService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $service) {}

    public function index(Request $request)
    {
        $orders = PurchaseOrder::with('vendor', 'category', 'dropOffLocation')
            ->visibleTo(auth()->user())
            ->when($request->filled('status'), fn($q) => $q->where('status', $request->status))
            ->when($request->filled('type'), fn($q) => $q->where('type', $request->type))
            ->orderByDesc('order_date')->get();
        return view('purchase_orders.index', compact('orders'));
    }

    private function formData()
    {
        $user = auth()->user();
        $categories = $user->hasRole('superadmin')
            ? ProductCategory::orderBy('name')->get()
            : ProductCategory::whereHas('incharges', fn($q) => $q->where('user_id', $user->id))->orderBy('name')->get();

        $vendors = Vendor::active()->orderBy('name')->get();
        $products = Product::active()->orderBy('name')->get();
        $taxes = TaxMaster::active()->orderBy('rate', 'desc')->get();
        $brokers = Broker::active()->orderBy('name')->get();
        $serviceTypes = ServiceType::active()->orderBy('name')->get();
        $units = MeasurementUnit::orderBy('name')->get();
        $terms = \App\Models\TermAndCondition::active()->orderBy('sort_order')->orderBy('title')->get();
        $dropOffLocations = Location::whereNull('vendor_id')->where('is_active', true)->orderBy('name')->get();
        $approvedJobs = Job::approved()->with('customer')->orderByDesc('order_date')->get();

        $yarnCategory = ProductCategory::where('code', 'yarn')->first();
        $yarnProducts = $yarnCategory ? Product::active()->where('category_id', $yarnCategory->id)->orderBy('name')->get() : collect();
        $greigeCategory = ProductCategory::where('code', 'greige')->first();
        $greigeProducts = $greigeCategory ? Product::active()->where('category_id', $greigeCategory->id)->orderBy('name')->get() : collect();

        $skuCategory = ProductCategory::where('code', 'sku')->value('id');
        $packagings = $skuCategory ? Product::active()->where('category_id', $skuCategory)->orderBy('name')->get(['id', 'name']) : collect();

        return compact('categories', 'vendors', 'products', 'taxes', 'brokers', 'serviceTypes', 'units', 'dropOffLocations', 'approvedJobs', 'yarnProducts', 'greigeProducts', 'terms', 'packagings');
    }

    public function create() { return view('purchase_orders.create', $this->formData()); }

    public function edit($id)
    {
        $order = PurchaseOrder::with('items.product.measurementUnit', 'terms')->findOrFail($id);
        if (!$order->canBeEditedBy(auth()->user())) abort(403, 'Only the creator or a superadmin can edit a Draft, Pending or Rejected PO.');

        $selected = $order->terms->pluck('term_id')->filter()->all();
        $terms = \App\Models\TermAndCondition::forType($order->type)
            ->where(fn($q) => $q->where('is_active', true)->orWhereIn('id', $selected))
            ->orderBy('sort_order')->orderBy('title')->get();

        return view('purchase_orders.edit', array_merge($this->formData(), [
            'order' => $order, 'terms' => $terms, 'procSeed' => $this->processingSeed($order),
        ]));
    }

    // Saved processing lines in the shape the form's grid expects
    private function processingSeed(PurchaseOrder $order): array
    {
        if ($order->type !== 'processing') return [];
        return $order->items->map(fn($i) => [
            'job_item_id' => $i->job_item_id, 'collection' => $i->collection, 'pattern_code' => $i->pattern_code,
            'design' => $i->design, 'color_scheme' => $i->color_scheme, 'product_id' => $i->product_id,
            'quantity' => (float) $i->quantity, 'rate' => (float) $i->rate,
            'ordered' => $i->job_item_id ? (float) optional($i->jobItem)->quantity : null,
        ])->values()->all();
    }

    public function vendorLocations($vendorId) { return response()->json($this->service->vendorLocations($vendorId)); }
    public function categoryProducts($categoryId) { return response()->json($this->service->categoryProducts($categoryId)); }

    public function forecastsForProduct($productId)
    {
        $forecasts = Forecast::approved()->where('product_id', $productId)->with('customer')->get();
        return response()->json($forecasts->map(fn($f) => [
            'id' => $f->id, 'forecast_no' => $f->forecast_no,
            'customer_name' => $f->customer->name ?? 'General', 'shortfall_qty' => (float) $f->shortfall_qty,
        ]));
    }

    // Lines of an approved customer order for a Processing PO, with what other processing POs already planned
    public function jobItems(Request $request, $jobId)
    {
        $job = Job::with('items.product', 'customer')->findOrFail($jobId);
        $exclude = $request->integer('exclude_po') ?: 0;

        $planned = PurchaseOrderItem::whereIn('job_item_id', $job->items->pluck('id'))
            ->whereHas('purchaseOrder', fn($q) => $q->where('type', 'processing')->where('id', '!=', $exclude)
                ->whereNotIn('status', [PurchaseOrder::STATUS_REJECTED]))
            ->selectRaw('job_item_id, SUM(quantity) AS qty')->groupBy('job_item_id')->pluck('qty', 'job_item_id');

        return response()->json([
            'job_no' => $job->job_no, 'customer' => $job->customer->name ?? '',
            'reference' => $job->customer_reference, 'customer_po' => $job->customer_po_number,
            'delivery_date' => $job->expected_date?->format('Y-m-d'),
            'items' => $job->items->map(fn($i) => [
                'id' => $i->id, 'collection' => $i->collection, 'pattern_code' => $i->pattern_code,
                'design' => $i->design, 'color_scheme' => $i->color_scheme,
                'product_id' => $i->product_id, 'packaging' => $i->product->name ?? null,
                'ordered' => (float) $i->quantity, 'planned' => round((float) ($planned[$i->id] ?? 0), 3),
                'unit' => $i->measurement_unit,
            ])->values(),
        ]);
    }

    // Preview endpoint used by both create.blade.php and edit.blade.php's
    // live "Calculated Preview" table. The Blade's JS payload already sends
    // the key as "reed" directly, so no remapping is needed here.
    public function calculate(Request $request)
    {
        $data = $request->all();

        $formulaService = app(CpoFormulaService::class);
        $calc = $formulaService->calculate($data);
        $calc = $formulaService->withGst($calc, $request->boolean('gst_applicable'), (float) $request->input('gst_rate', 0));

        return response()->json($calc);
    }

    private function rules(string $type): array
    {
        $base = [
            'type' => 'required|in:purchase,weaving,processing',
            'vendor_id' => 'required|exists:vendors,id',
            'product_category_id' => 'required|exists:product_categories,id',
            'drop_off_location_id' => 'required|exists:locations,id',
            'from_location_id' => 'nullable|exists:locations,id',
            'order_date' => 'required|date', 'expected_date' => 'nullable|date|after_or_equal:order_date',
            'broker_id' => 'nullable|exists:brokers,id',
            'broker_commission_amount' => 'required_with:broker_id|nullable|numeric|min:0',
            'payment_term_type' => 'required|in:cash,credit,pdc,advance,other',
            'payment_term_days' => 'required_if:payment_term_type,credit,pdc|nullable|integer|min:1',
            'payment_term_note' => 'required_if:payment_term_type,other|nullable|string|max:255',
            'gst_applicable' => 'required|boolean', 'tax_id' => 'required_if:gst_applicable,1|nullable|exists:tax_masters,id',
            'remarks' => 'nullable|string',
            'submit_action' => 'nullable|in:draft,submit',
            'terms_submitted' => 'nullable|boolean',
            'term_ids' => 'nullable|array', 'term_ids.*' => 'integer|exists:terms_and_conditions,id',
            'keep_snapshot_ids' => 'nullable|array', 'keep_snapshot_ids.*' => 'integer',
        ];

        if ($type === 'purchase') {
            return array_merge($base, [
                'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id',
                'items.*.quantity' => 'required_without:items.*.pack_qty|nullable|numeric|min:0', 'items.*.rate' => 'required|numeric|min:0',
                'items.*.pack_qty' => 'nullable|numeric|min:0', 'items.*.qty_per_pack' => 'nullable|numeric|gt:0',
                'items.*.measurement_unit' => 'nullable|exists:measurement_units,id', 'items.*.forecast_id' => 'nullable|exists:forecasts,id',
            ]);
        }

        if ($type === 'weaving') {
            return array_merge($base, [
                'warp_product_id' => 'required|exists:products,id',
                'weft_product_id' => 'required|exists:products,id',
                'greige_product_id' => 'required|exists:products,id',
                'warp_count' => 'required|numeric|min:0.01',
                'weft_count' => 'required|numeric|min:0.01',
                'reed_input' => 'required|numeric|min:0.01',
                'reed_count' => 'required|numeric|min:0.01',
                'pick' => 'required|numeric|min:0.01',
                'width' => 'required|numeric|min:0.01',
                'reed_space' => 'nullable|numeric|min:0.01',
                'total_meters_required' => 'required|numeric|min:0.001',
                'rate_per_pick' => 'required|numeric|min:0',
                'sizing_lbs' => 'nullable|numeric|min:0',
                'warping' => 'nullable|numeric|min:0',
                'warp_conversion_pct' => 'nullable|numeric|min:0|max:100',
                'weft_conversion_pct' => 'nullable|numeric|min:0|max:100',
                'warp_yarn_cost_price' => 'nullable|numeric|min:0',
                'weft_yarn_cost_price' => 'nullable|numeric|min:0',
            ]);
        }

        return array_merge($base, [
            'job_id' => 'nullable|exists:job_orders,id', 'program' => 'nullable|string|max:255',
            'service_type_id' => 'required|exists:service_types,id',
            'greige_product_id' => 'required|exists:products,id',
            'fabric_specs' => 'nullable|array',
            'fabric_specs.po_kind' => 'nullable|string|max:60', 'fabric_specs.is_sample' => 'nullable|boolean',
            'fabric_specs.greige_width' => 'nullable|string|max:30', 'fabric_specs.finished_width' => 'nullable|string|max:30',
            'fabric_specs.finished_gsm' => 'nullable|string|max:30', 'fabric_specs.dyestuff' => 'nullable|string|max:60',
            'fabric_specs.finish' => 'nullable|string|max:60',
            'fabric_specs.lab_requirements' => 'nullable|array', 'fabric_specs.lab_requirements.*.label' => 'nullable|string|max:100',
            'fabric_specs.lab_requirements.*.value' => 'nullable|string|max:191',
            'fabric_specs.notes' => 'nullable|array', 'fabric_specs.notes.*' => 'nullable|string|max:500',
            'items' => 'required|array|min:1', 'items.*.collection' => 'nullable|string|max:255',
            'items.*.pattern_code' => 'nullable|string|max:255', 'items.*.design' => 'nullable|string|max:191',
            'items.*.color_scheme' => 'nullable|string|max:191', 'items.*.description' => 'nullable|string|max:255',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.job_item_id' => 'nullable|exists:job_order_items,id', 'items.*.quantity' => 'required|numeric|min:0',
            'items.*.rate' => 'required|numeric|min:0', 'items.*.measurement_unit' => 'nullable|exists:measurement_units,id',
        ]);
    }

    // The Blade's form field is named "reed_input" (to avoid clashing with
    // reed_count / reed_space naming in the same section), but the column
    // and CpoFormulaService both expect "reed". This bridges that gap
    // before the data reaches the service layer.
    private function normalizeWeavingData(array $data): array
    {
        if (isset($data['reed_input'])) {
            $data['reed'] = $data['reed_input'];
        }
        return $data;
    }

    public function store(Request $request)
    {
        $request->validate($this->rules($request->type));
        try {
            $attachments = [];
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) $attachments[] = $file->store('purchase_order_attachments', 'public');
            }

            $data = $request->all();
            if ($request->type === 'weaving') {
                $data = $this->normalizeWeavingData($data);
            }

            $order = $this->service->create(array_merge($data, ['attachments' => $attachments ?: null]), $request->input('items', []), auth()->id());
            Log::info('[PurchaseOrder] Created', ['id' => $order->id, 'type' => $order->type, 'status' => $order->status, 'by' => auth()->id()]);
            $msg = $order->status === PurchaseOrder::STATUS_DRAFT
                ? $order->order_no . ' saved as Draft. Submit it when it is ready for approval.'
                : $order->order_no . ' submitted — pending superadmin approval.';
            return redirect()->route('purchase_orders.show', $order->id)->with('success', $msg);
        } catch (\Exception $e) {
            Log::error('[PurchaseOrder] Store failed', ['message' => $e->getMessage()]);
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function update(Request $request, $id)
    {
        $order = PurchaseOrder::findOrFail($id);
        if (!$order->canBeEditedBy(auth()->user())) abort(403, 'Only the creator or a superadmin can edit a Draft, Pending or Rejected PO.');

        $rules = $this->rules($order->type); unset($rules['type']);
        $request->validate($rules);

        try {
            $attachments = $order->attachments ?? [];
            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $file) {
                    $attachments[] = $file->store('purchase_order_attachments', 'public');
                }
            }

            $data = $request->all();
            if ($order->type === 'weaving') {
                $data = $this->normalizeWeavingData($data);
            }

            $order = $this->service->update(
                $order,
                array_merge($data, ['attachments' => $attachments ?: null]),
                $request->input('items', []),
                auth()->id()
            );

            $msg = $order->status === PurchaseOrder::STATUS_PENDING
                ? 'Purchase Order updated and submitted for approval.'
                : 'Purchase Order updated.';
            return redirect()->route('purchase_orders.show', $order->id)->with('success', $msg);

        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show($id)
    {
        $order = PurchaseOrder::with([
            'vendor', 'category', 'serviceType', 'fromLocation', 'dropOffLocation', 'broker', 'tax', 'forecast',
            'approver', 'creator', 'submitter', 'job', 'items.product.measurementUnit', 'items.forecast', 'items.jobItem',
            'warpProduct', 'weftProduct', 'greigeProduct', 'openObjections.raisedBy',
            'issuances.items.product', 'processingIssues.items.product',
            'receivings.items.product', 'receivings.challan', 'challans',
            'amendments.requestedBy', 'terms',
        ])->findOrFail($id);
        return view('purchase_orders.show', compact('order'));
    }

    public function destroy($id)
    {
        try {
            $order = PurchaseOrder::findOrFail($id);
            if (!$order->canBeDeletedBy(auth()->user())) abort(403, 'Only the creator or a superadmin can delete a Draft, Pending or Rejected PO.');
            $this->service->delete($order);
            return redirect()->route('purchase_orders.index')->with('success', 'Purchase Order deleted successfully.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function submit($id)
    {
        $order = PurchaseOrder::findOrFail($id);
        if (!$order->canBeSubmittedBy(auth()->user())) abort(403, 'Only the creator can submit this Draft.');
        try {
            $this->service->submit($order, auth()->id());
            return back()->with('success', $order->order_no . ' submitted for approval.');
        } catch (\Exception $e) { return back()->with('error', $e->getMessage()); }
    }

    public function recall($id)
    {
        $order = PurchaseOrder::findOrFail($id);
        if (!$order->canBeRecalledBy(auth()->user())) abort(403, 'Only the creator can recall this PO.');
        try {
            $this->service->recall($order, auth()->id());
            return back()->with('success', $order->order_no . ' moved back to Draft.');
        } catch (\Exception $e) { return back()->with('error', $e->getMessage()); }
    }

    public function approve($id)
    {
        $order = PurchaseOrder::findOrFail($id);
        if (!$order->canBeApprovedBy(auth()->user())) abort(403, 'Only a superadmin can approve a Purchase Order.');
        try {
            $this->service->approve($order, auth()->id());
            return back()->with('success', $order->order_no . ' approved.');
        } catch (\Exception $e) { return back()->with('error', $e->getMessage()); }
    }

    public function revertApproval(Request $request, $id)
    {
        $order = PurchaseOrder::findOrFail($id);
        if (!$order->canBeApprovedBy(auth()->user())) abort(403, 'Only a superadmin can revert an approved Purchase Order.');
        $request->validate(['reason' => 'required|string|max:500']);
        try {
            $this->service->revertApproval($order, auth()->id(), $request->reason);
            return back()->with('success', $order->order_no . ' approval reverted — it is back in Draft.');
        } catch (\Exception $e) { return back()->with('error', $e->getMessage()); }
    }

    public function reject(Request $request, $id)
    {
        $order = PurchaseOrder::findOrFail($id);
        if (!$order->canBeApprovedBy(auth()->user())) abort(403, 'Only a superadmin can reject a Purchase Order.');
        $request->validate(['reason' => 'required|string|max:500']);
        try {
            $this->service->reject($order, auth()->id(), $request->reason);
            return back()->with('success', $order->order_no . ' rejected.');
        } catch (\Exception $e) { return back()->with('error', $e->getMessage()); }
    }

    public function print($id)
    {
        $order = PurchaseOrder::with([
            'vendor', 'category', 'serviceType', 'fromLocation', 'dropOffLocation',
            'broker', 'tax', 'items.product.measurementUnit', 'terms',
        ])->findOrFail($id);

        if ($order->type === 'weaving') {
            return $this->printWeaving($order);
        }

        if ($order->type === 'processing') {
            $order->load('job.customer', 'greigeProduct', 'approver', 'items.product');
            return view('purchase_orders.print_processing', compact('order'));
        }

        if ($order->type === 'purchase' && ($order->category->code ?? null) === 'greige') {
            return $this->printGreigePurchase($order);
        }

        $pdf = new \App\Services\myPDF();

        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAuthor('VISTEX (Private) Limited');
        $pdf->SetTitle($order->order_no);
        $pdf->SetSubject('Purchase Order');

        $pdf->AddPage();
        $pdf->SetFont('helvetica', '', 10);

        $logoPath = public_path('assets/img/vistex-logo.png');
        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, 6, 8, 60);
        }

        $pdf->SetFont('helvetica', 'B', 18);
        $pdf->SetXY(120, 10);
        $pdf->Cell(80, 8, 'PURCHASE ORDER', 0, 1, 'R');

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY(120, 20);
        $pdf->Cell(80, 6, $order->order_no, 0, 1, 'R');

        $pdf->Ln(10);

        $vendorBox = '
        <table cellpadding="6" cellspacing="0" width="100%">
        <tr>
            <td width="50%" style="border:1px solid #333; vertical-align:top;">
            <b style="font-size:11px;">SUPPLIER</b><br><br>
            <b>' . e($order->vendor->name ?? '-') . '</b><br>
            NTN: ' . e($order->vendor->ntn_number ?? '-') . '<br>
            STRN: ' . e($order->vendor->tax_id_number ?? '-') . '<br>
            ' . nl2br(e($order->vendor->address ?? '-')) . '
            </td>
            <td width="4%"></td>
            <td width="46%" style="border:1px solid #333; vertical-align:top;">
            <b style="font-size:11px;">BUYER</b><br><br>
            <b>VISTEX (Private) Limited</b><br>
            NTN: 1234567-8<br>
            STRN: 12-34-5678-901-23<br>
            F-128, Hub River Road, SITE Area, Karachi 75600, Pakistan
            </td>
        </tr>
        </table>';

        $pdf->writeHTML($vendorBox, true, false, false, false, '');
        $pdf->Ln(4);

        $detailsHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:1px solid #333; font-size:10px;">
        <tr>
            <td width="25%"><b>PO Date</b><br>' . \Carbon\Carbon::parse($order->order_date)->format('d-M-Y') . '</td>
            <td width="25%"><b>Expected Date</b><br>' . ($order->expected_date ? \Carbon\Carbon::parse($order->expected_date)->format('d-M-Y') : '-') . '</td>
            <td width="25%"><b>Broker</b><br>' . e($order->broker->name ?? '-') . '</td>
            <td width="25%"><b>Payment Terms</b><br>' . e(ucfirst($order->payment_term_type)) . ($order->payment_term_days ? ' (' . $order->payment_term_days . ' days)' : '') . '</td>
        </tr>
        </table>';

        $pdf->writeHTML($detailsHtml, true, false, false, false, '');
        $pdf->Ln(4);

        $itemsHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:1px solid #333; font-size:10px;">
        <tr style="font-weight:bold; background-color:#f0f0f0;">
            <th width="6%" style="border:1px solid #333; text-align:center;">#</th>
            <th width="28%" style="border:1px solid #333;">Item</th>
            <th width="14%" style="border:1px solid #333; text-align:center;">Total Bags</th>
            <th width="18%" style="border:1px solid #333; text-align:center;">Total Unit</th>
            <th width="14%" style="border:1px solid #333; text-align:right;">Rate/Unit</th>
            <th width="20%" style="border:1px solid #333; text-align:right;">Amount</th>
        </tr>';

        $count = 0;
        foreach ($order->items as $item) {
            $count++;
            $amount = (float) $item->quantity * (float) $item->rate;
            // Total Bags = the bags / packs entered on the PO (not the total quantity)
            $bags = (float) $item->pack_qty > 0 ? (float) $item->pack_qty
                : ((float) $item->qty_per_pack > 0 ? (float) $item->quantity / (float) $item->qty_per_pack : (float) $item->quantity);
            $itemsHtml .= '
        <tr>
            <td style="border:1px solid #333; text-align:center;">' . $count . '</td>
            <td style="border:1px solid #333;">' . e($item->product->name ?? '') . '</td>
            <td style="border:1px solid #333; text-align:center;">' . number_format($bags, 0) . '</td>
            <td style="border:1px solid #333; text-align:center;">' . number_format($item->quantity, 2) . ' ' . e($item->product->measurementUnit->shortcode ?? '') . '</td>
            <td style="border:1px solid #333; text-align:right;">' . number_format($item->rate, 2) . '</td>
            <td style="border:1px solid #333; text-align:right;">' . number_format($amount, 2) . '</td>
        </tr>';
        }
        $itemsHtml .= '</table>';

        $pdf->writeHTML($itemsHtml, true, false, false, false, '');
        $pdf->Ln(3);

        $summaryHtml = '
        <table cellpadding="4" cellspacing="0" width="100%">
        <tr>
            <td width="60%"></td>
            <td width="40%">
            <table cellpadding="4" cellspacing="0" width="100%" style="border:1px solid #333; font-size:10px;">
                <tr><td width="50%">Amount</td><td width="50%" style="text-align:right;">' . number_format($order->subtotal, 2) . '</td></tr>';

        if ($order->gst_applicable && $order->gst_amount > 0) {
            $summaryHtml .= '<tr><td>GST (' . number_format($order->gst_rate, 2) . '%)</td><td style="text-align:right;">' . number_format($order->gst_amount, 2) . '</td></tr>';
        }
        if ($order->broker_commission_amount > 0) {
            $summaryHtml .= '<tr><td>Broker Commission</td><td style="text-align:right;">' . number_format($order->broker_commission_amount, 2) . '</td></tr>';
        }

        $summaryHtml .= '
                <tr style="font-weight:bold; background-color:#f0f0f0;">
                <td>Net Total</td><td style="text-align:right;">' . number_format($order->total_amount, 2) . '</td>
                </tr>
            </table>
            </td>
        </tr>
        </table>';

        $pdf->writeHTML($summaryHtml, true, false, false, false, '');
        $pdf->Ln(4);

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->MultiCell(0, 6, 'Amount in Words: ' . $pdf->convertCurrencyToWords(round($order->total_amount)), 0, 'L');
        $pdf->SetFont('helvetica', '', 10);

        if ($order->terms->isNotEmpty()) {
            $pdf->Ln(3);
            $pdf->writeHTML($this->termsHtml($order), true, false, false, false, '');
        }

        if ($order->remarks) {
            $pdf->Ln(2);
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->Cell(0, 6, 'Remarks:', 0, 1, 'L');
            $pdf->SetFont('helvetica', '', 9);
            $pdf->MultiCell(0, 5, $order->remarks, 0, 'L');
        }

        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Ln(15);
        $lineWidth = 60;
        $yPosition = $pdf->GetY();
        $pdf->Line(28, $yPosition, 20 + $lineWidth, $yPosition);
        $pdf->Line(130, $yPosition, 120 + $lineWidth, $yPosition);
        $pdf->Ln(5);
        $pdf->SetXY(23, $yPosition);
        $pdf->Cell($lineWidth, 10, 'Prepared By', 0, 0, 'C');
        $pdf->SetXY(125, $yPosition);
        $pdf->Cell($lineWidth, 10, 'Approved By', 0, 0, 'C');

        return $pdf->Output($order->order_no . '.pdf', 'I');
    }

    // Greige Fabric > Purchasing PO — same as print() but without the Total Bags column
    private function printGreigePurchase(PurchaseOrder $order)
    {
        $pdf = new \App\Services\myPDF();

        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAuthor('VISTEX (Private) Limited');
        $pdf->SetTitle($order->order_no);
        $pdf->SetSubject('Purchase Order');

        $pdf->AddPage();
        $pdf->SetFont('helvetica', '', 10);

        $logoPath = public_path('assets/img/vistex-logo.png');
        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, 6, 8, 60);
        }

        $pdf->SetFont('helvetica', 'B', 18);
        $pdf->SetXY(120, 10);
        $pdf->Cell(80, 8, 'PURCHASE ORDER', 0, 1, 'R');

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY(120, 20);
        $pdf->Cell(80, 6, $order->order_no, 0, 1, 'R');

        $pdf->Ln(10);

        $vendorBox = '
        <table cellpadding="6" cellspacing="0" width="100%">
        <tr>
            <td width="50%" style="border:1px solid #333; vertical-align:top;">
            <b style="font-size:11px;">SUPPLIER</b><br><br>
            <b>' . e($order->vendor->name ?? '-') . '</b><br>
            NTN: ' . e($order->vendor->ntn_number ?? '-') . '<br>
            STRN: ' . e($order->vendor->tax_id_number ?? '-') . '<br>
            ' . nl2br(e($order->vendor->address ?? '-')) . '
            </td>
            <td width="4%"></td>
            <td width="46%" style="border:1px solid #333; vertical-align:top;">
            <b style="font-size:11px;">BUYER</b><br><br>
            <b>VISTEX (Private) Limited</b><br>
            NTN: 1234567-8<br>
            STRN: 12-34-5678-901-23<br>
            F-128, Hub River Road, SITE Area, Karachi 75600, Pakistan
            </td>
        </tr>
        </table>';

        $pdf->writeHTML($vendorBox, true, false, false, false, '');
        $pdf->Ln(4);

        $detailsHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:1px solid #333; font-size:10px;">
        <tr>
            <td width="25%"><b>PO Date</b><br>' . \Carbon\Carbon::parse($order->order_date)->format('d-M-Y') . '</td>
            <td width="25%"><b>Expected Date</b><br>' . ($order->expected_date ? \Carbon\Carbon::parse($order->expected_date)->format('d-M-Y') : '-') . '</td>
            <td width="25%"><b>Broker</b><br>' . e($order->broker->name ?? '-') . '</td>
            <td width="25%"><b>Payment Terms</b><br>' . e(ucfirst($order->payment_term_type)) . ($order->payment_term_days ? ' (' . $order->payment_term_days . ' days)' : '') . '</td>
        </tr>
        </table>';

        $pdf->writeHTML($detailsHtml, true, false, false, false, '');
        $pdf->Ln(4);

        // Total Bags column removed; its 14% width moved to Item (28% -> 42%)
        $itemsHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:1px solid #333; font-size:10px;">
        <tr style="font-weight:bold; background-color:#f0f0f0;">
            <th width="6%" style="border:1px solid #333; text-align:center;">#</th>
            <th width="42%" style="border:1px solid #333;">Item</th>
            <th width="18%" style="border:1px solid #333; text-align:center;">Total Unit</th>
            <th width="14%" style="border:1px solid #333; text-align:right;">Rate/Unit</th>
            <th width="20%" style="border:1px solid #333; text-align:right;">Amount</th>
        </tr>';

        $count = 0;
        foreach ($order->items as $item) {
            $count++;
            $amount = (float) $item->quantity * (float) $item->rate;
            $itemsHtml .= '
        <tr>
            <td style="border:1px solid #333; text-align:center;">' . $count . '</td>
            <td style="border:1px solid #333;">' . e($item->product->name ?? '') . '</td>
            <td style="border:1px solid #333; text-align:center;">' . number_format($item->quantity, 2) . ' ' . e($item->product->measurementUnit->shortcode ?? '') . '</td>
            <td style="border:1px solid #333; text-align:right;">' . number_format($item->rate, 2) . '</td>
            <td style="border:1px solid #333; text-align:right;">' . number_format($amount, 2) . '</td>
        </tr>';
        }
        $itemsHtml .= '</table>';

        $pdf->writeHTML($itemsHtml, true, false, false, false, '');
        $pdf->Ln(3);

        $summaryHtml = '
        <table cellpadding="4" cellspacing="0" width="100%">
        <tr>
            <td width="60%"></td>
            <td width="40%">
            <table cellpadding="4" cellspacing="0" width="100%" style="border:1px solid #333; font-size:10px;">
                <tr><td width="50%">Amount</td><td width="50%" style="text-align:right;">' . number_format($order->subtotal, 2) . '</td></tr>';

        if ($order->gst_applicable && $order->gst_amount > 0) {
            $summaryHtml .= '<tr><td>GST (' . number_format($order->gst_rate, 2) . '%)</td><td style="text-align:right;">' . number_format($order->gst_amount, 2) . '</td></tr>';
        }
        if ($order->broker_commission_amount > 0) {
            $summaryHtml .= '<tr><td>Broker Commission</td><td style="text-align:right;">' . number_format($order->broker_commission_amount, 2) . '</td></tr>';
        }

        $summaryHtml .= '
                <tr style="font-weight:bold; background-color:#f0f0f0;">
                <td>Net Total</td><td style="text-align:right;">' . number_format($order->total_amount, 2) . '</td>
                </tr>
            </table>
            </td>
        </tr>
        </table>';

        $pdf->writeHTML($summaryHtml, true, false, false, false, '');
        $pdf->Ln(4);

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->MultiCell(0, 6, 'Amount in Words: ' . $pdf->convertCurrencyToWords(round($order->total_amount)), 0, 'L');
        $pdf->SetFont('helvetica', '', 10);

        if ($order->terms->isNotEmpty()) {
            $pdf->Ln(3);
            $pdf->writeHTML($this->termsHtml($order), true, false, false, false, '');
        }

        if ($order->remarks) {
            $pdf->Ln(2);
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->Cell(0, 6, 'Remarks:', 0, 1, 'L');
            $pdf->SetFont('helvetica', '', 9);
            $pdf->MultiCell(0, 5, $order->remarks, 0, 'L');
        }

        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Ln(15);
        $lineWidth = 60;
        $yPosition = $pdf->GetY();
        $pdf->Line(28, $yPosition, 20 + $lineWidth, $yPosition);
        $pdf->Line(130, $yPosition, 120 + $lineWidth, $yPosition);
        $pdf->Ln(5);
        $pdf->SetXY(23, $yPosition);
        $pdf->Cell($lineWidth, 10, 'Prepared By', 0, 0, 'C');
        $pdf->SetXY(125, $yPosition);
        $pdf->Cell($lineWidth, 10, 'Approved By', 0, 0, 'C');

        return $pdf->Output($order->order_no . '.pdf', 'I');
    }

    // Numbered "Terms & Conditions" block: bold title, then the full text
    private function termsHtml(PurchaseOrder $order): string
    {
        $html = '<table cellpadding="3" cellspacing="0" width="100%" style="border:0.75px solid #333; font-size:8.5px;">
            <tr style="background-color:#f0f0f0;"><td style="border-bottom:0.75px solid #333;"><b>Terms &amp; Conditions</b></td></tr><tr><td>';
        foreach ($order->terms as $i => $term) {
            $html .= '<b>' . ($i + 1) . '. ' . e($term->title) . '</b><br>' . nl2br(e($term->description)) . '<br>';
        }
        return $html . '</td></tr></table>';
    }

    private function printWeaving(PurchaseOrder $order)
    {
        $pdf = new \App\Services\myPDF();
 
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAuthor('VISTEX (Private) Limited');
        $pdf->SetTitle($order->order_no);
        $pdf->SetSubject('Weaving Purchase Order');
 
        $logoPath = public_path('assets/img/vistex-logo.png');
 
        $quality = $this->qualityString($order);
 
        // FIX (yarn weight mismatch between blade and print): the blade's
        // live "Calculated Preview" always POSTs the order's current inputs
        // to CpoFormulaService::calculate() fresh, so it always reflects the
        // warp/weft shrinkage% multiplier. The PDF, on the other hand, was
        // reading the *stored* warp_consumption / weft_consumption /
        // total_yarn_weight_consumed (and the new warp/weft/total yarn
        // *required*) columns directly — and those don't reliably carry the
        // shrinkage-adjusted value through to print. Recomputing here from
        // the order's own saved inputs guarantees the PDF always matches the
        // formula exactly, the same way the blade does.
        //
        // Note the key rename: the order's shrinkage % columns are named
        // warp_conversion_pct / weft_conversion_pct (see rules() above), but
        // CpoFormulaService expects warp_shrinkage_pct / weft_shrinkage_pct —
        // the same kind of field-name bridge normalizeWeavingData() already
        // does for reed_input -> reed.
        $formulaService = app(CpoFormulaService::class);
        $calc = $formulaService->calculate([
            'reed'                  => $order->reed,
            'reed_count'            => $order->reed_count,
            'warp_count'            => $order->warp_count,
            'weft_count'            => $order->weft_count,
            'pick'                  => $order->pick,
            'width'                 => $order->width,
            'total_meters_required' => $order->total_meters_required,
            'rate_per_pick'         => $order->rate_per_pick,
            'sizing_lbs'            => $order->sizing_lbs,
            'warping'               => $order->warping,
            'warp_shrinkage_pct'    => $order->warp_conversion_pct,
            'weft_shrinkage_pct'    => $order->weft_conversion_pct,
            'warp_yarn_cost_price'  => $order->warp_yarn_cost_price,
            'weft_yarn_cost_price'  => $order->weft_yarn_cost_price,
            'reed_space'            => $order->reed_space,
        ]);
 
        $paymentTerm = match ($order->payment_term_type) {
            'cash' => 'Cash',
            'credit' => ($order->payment_term_days ? $order->payment_term_days . ' days after invoice' : 'Credit'),
            'pdc' => ($order->payment_term_days ? 'PDC — ' . $order->payment_term_days . ' days after invoice' : 'PDC'),
            'other' => e($order->payment_term_note ?: 'As agreed'),
            'advance' => 'Advance (paid before delivery)' . ($order->payment_term_note ? ' — ' . e($order->payment_term_note) : ''),
            default => '-',
        };
 
        // Conversion Rate box: Pick Rate shown as the per-meter amount (rate per pick x no. of picks)
        $pickAmount = (float) $order->rate_per_pick * (float) $order->pick;
        $conversionRate = 'Rs.' . number_format($order->weaving_per_meter, 2) . ' /- Per Mtr'
            . ($order->gst_applicable ? ' + Gst' : '')
            . ' ( Pick Rate ' . number_format($pickAmount, 2)
            . ' + Sizing Rs ' . number_format($order->sizing_rate_per_meter, 2) . ')';
 
        // ═════════════════════════════════════════════════════════════════
        // PAGE 1 — Purchase Order
        // ═════════════════════════════════════════════════════════════════
        $pdf->AddPage();
        $pdf->SetFont('helvetica', '', 9);
 
        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, 5, 10, 55);
        }
 
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->SetXY(130, 10);
        $pdf->Cell(70, 5, $order->order_no, 0, 1, 'R');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetXY(130, 15);
        $pdf->Cell(70, 5, 'P.O Date: ' . \Carbon\Carbon::parse($order->order_date)->format('d-M-Y'), 0, 1, 'R');
        $pdf->SetXY(130, 20);
        $pdf->Cell(70, 5, 'PO Expiry Date: ' . ($order->expected_date ? \Carbon\Carbon::parse($order->expected_date)->format('d-M-Y') : '-'), 0, 1, 'R');
        $pdf->SetXY(130, 25);
        $pdf->Cell(70, 5, 'Payment Terms: ' . $paymentTerm, 0, 1, 'R');
 
        $pdf->SetY(38);
 
        $partiesHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:0.75px solid #000; font-size:9px;">
        <tr>
            <td width="50%" style="border:0.75px solid #000;">
                <b style="font-size:12px">Supplier: ' . e($order->vendor->name ?? '-') . '</b><br>
                ' . nl2br(e($order->vendor->address ?? '-')) . '
            </td>
            <td width="50%" style="border:0.75px solid #000;">
                <b style="font-size:12px">Vistex (Pvt.) Ltd.</b><br>
                NTN: 1234567-8 &nbsp; STRN: 12-34-5678-901-23<br>
                F-128, Hub River Road, SITE Area, Karachi 75600, Pakistan
            </td>
        </tr>
        </table>';
        $pdf->writeHTML($partiesHtml, true, false, false, false, '');
        $pdf->Ln(2);
 
        $gridHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:0.75px solid #000; font-size:9px;">
 
        <tr>
            <td width="17%" style="border:0.75px solid #000;background-color:#f0f0f0;"><b>Fabric Quality</b></td>
            <td width="83%" style="border:0.75px solid #000;">' . $order->greigeProduct->name . '</td>
        </tr>
 
        <tr style="background-color:#f0f0f0;">
            <td width="17%" style="border:0.75px solid #000;"><b>P.O Quantity</b></td>
            <td width="17%" style="border:0.75px solid #000;"><b>Rate Per Pick</b></td>
            <td width="20%" style="border:0.75px solid #000;"><b>Sizing Rate (per Lbs)</b></td>
            <td width="15%" style="border:0.75px solid #000;"><b>Warp Wt.</b></td>
            <td width="15%" style="border:0.75px solid #000;"><b>Weft Wt.</b></td>
            <td width="16%" style="border:0.75px solid #000;"><b>Total Wt.</b></td>
        </tr>
        <tr>
            <td style="border:0.75px solid #000;">' . number_format($order->total_meters_required, 2) . ' Mtr</td>
            <td style="border:0.75px solid #000;">' . number_format($order->rate_per_pick, 2) . '</td>
            <td style="border:0.75px solid #000;">' . number_format($order->sizing_lbs, 2) . '</td>
            <td style="border:0.75px solid #000;">' . number_format($calc['warp_consumption'], 4) . '</td>
            <td style="border:0.75px solid #000;">' . number_format($calc['weft_consumption'], 4) . '</td>
            <td style="border:0.75px solid #000;">' . number_format($calc['total_yarn_weight_consumed'], 4) . '</td>
        </tr>
 
        <tr>
            <td width="17%" style="border:0.75px solid #000;"><b>Conversion Rate</b></td>
            <td width="83%" style="border:0.75px solid #000;">' . $conversionRate . '</td>
        </tr>
 
        </table>';
 
        $pdf->writeHTML($gridHtml, true, false, false, false, '');
 
        // Warp/Weft/Total Yarn Wt. Required — same fix applied: sourced from
        // the freshly-recalculated $calc rather than the order's stored
        // warp_required_lbs / weft_required_lbs / total_yarn_required.
        $yarnRequiredHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:0.75px solid #000; font-size:9px;">
 
        <tr style="background-color:#f0f0f0;">
            <td width="34%" style="border:0.75px solid #000;"><b>Warp Yarn Required Lbs</b></td>
            <td width="33%" style="border:0.75px solid #000;"><b>Weft Yarn Required Lbs</b></td>
            <td width="33%" style="border:0.75px solid #000;"><b>Total Yarn Required Lbs</b></td>
        </tr>
        <tr>
            <td style="border:0.75px solid #000;">' . number_format($calc['warp_required_lbs'], 2) . '</td>
            <td style="border:0.75px solid #000;">' . number_format($calc['weft_required_lbs'], 2) . '</td>
            <td style="border:0.75px solid #000;">' . number_format($calc['total_yarn_required'], 2) . '</td>
        </tr>
 
        </table>';
 
        $pdf->writeHTML($yarnRequiredHtml, true, false, false, false, '');
 
 
        $summaryHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:0.75px solid #000; font-size:9px;">
 
 
        <tr style="background-color:#f0f0f0;">
            <td width="33%" style="border:0.75px solid #000;"><b>Amount</b></td>
            <td width="33%" style="border:0.75px solid #000;"><b>GST (' . number_format($order->gst_rate, 2) . '%)</b></td>
            <td width="33%" style="border:0.75px solid #000;"><b>Net Amount</b></td>
        </tr>
        <tr>
            <td width="33%" style="border:0.75px solid #000;">' . number_format($order->subtotal, 2) . '</td>
            <td width="33%" style="border:0.75px solid #000;">' . number_format($order->gst_amount, 2) . '</td>
            <td width="33%" style="border:0.75px solid #000;">' . number_format($order->total_amount, 2) . '</td>
        </tr>
 
        </table>';
 
        $pdf->writeHTML($summaryHtml, true, false, false, false, '');
 
 
        $gridHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:0.75px solid #000; font-size:9px;">
 
        <tr style="background-color:#d9d9d9;">
            <td style="border:0.75px solid #000; text-align:center;"><b>Other Terms</b></td>
        </tr>
        <tr>
            <td style="border:0.75px solid #000; height:28px; vertical-align:top;">';
 
        foreach ($order->terms as $i => $term) {
            $gridHtml .= nl2br(e($term->description)) . '<br>';
        }
        if ($order->terms->isEmpty()) $gridHtml .= '-';
 
        $gridHtml .= '</td>
        </tr>
 
        <tr>
            <td style="border:0.75px solid #000;"><b>Remarks:</b> ' . e($order->remarks ?: '-') . '</td>
        </tr>
 
        </table>';
 
        $pdf->writeHTML($gridHtml, true, false, false, false, '');
 
 
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Ln(12);
        $yPosition = $pdf->GetY();
        $pdf->Line(15, $yPosition, 55, $yPosition);
        $pdf->Line(85, $yPosition, 125, $yPosition);
        $pdf->Line(155, $yPosition, 195, $yPosition);
        $pdf->Ln(2);
        $pdf->SetXY(15, $yPosition + 2);
        $pdf->Cell(40, 6, 'Prepared By', 0, 0, 'C');
        $pdf->SetXY(85, $yPosition + 2);
        $pdf->Cell(40, 6, 'Received By', 0, 0, 'C');
        $pdf->SetXY(155, $yPosition + 2);
        $pdf->Cell(40, 6, 'Approved By', 0, 0, 'C');
 
        // ═════════════════════════════════════════════════════════════════
        // PAGE 2 — Cost Sheet
        // ═════════════════════════════════════════════════════════════════
        $pdf->AddPage();
        $pdf->SetFont('helvetica', '', 9);
 
        if (file_exists($logoPath)) {
            $pdf->Image($logoPath, 5, 10, 55);
        }
 
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetXY(130, 10);
        $pdf->Cell(70, 5, $order->order_no, 0, 1, 'R');
        $pdf->SetXY(130, 15);
        $pdf->Cell(70, 5, 'P.O Date: ' . \Carbon\Carbon::parse($order->order_date)->format('d-M-Y'), 0, 1, 'R');
 
        $pdf->SetY(28);
 
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 10, 'Cost Sheet', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 9);
 
        $topHtml = '
        <table cellpadding="4" cellspacing="0" width="100%" style="border:0.75px solid #000; font-size:9px;">
        <tr>
            <td width="20%" style="border:0.75px solid #000;"><b>Fabric Quality</b></td>
            <td width="80%" style="border:0.75px solid #000;">' . $order->greigeProduct->name . '</td>
        </tr>
        <tr>
            <td style="border:0.75px solid #000;"><b>P.O Quantity</b></td>
            <td style="border:0.75px solid #000;">' . number_format($order->total_meters_required, 3) . '</td>
        </tr>
        </table>';
        $pdf->writeHTML($topHtml, true, false, false, false, '');
        $pdf->Ln(3);
 
        $temp = $order->warp_yarn_cost_price * $calc['warp_consumption'];

        $warpAmount = $temp * $order->total_meters_required;

        $weftAmount = $order->weft_yarn_cost_price * $calc['weft_consumption'] * $order->total_meters_required;
        $sizingAmount = $order->sizing_rate_per_meter * $order->total_meters_required;
        $warpingAmount = (float) $order->warping * $order->total_meters_required;
        $conversionAmount = $order->weaving_cost_per_meter * $order->total_meters_required;
        $totalCost = ($order->warp_yarn_cost_price * $calc['warp_consumption']) + ($order->weft_yarn_cost_price * $calc['weft_consumption']) + ( $order->sizing_lbs * $calc['warp_consumption']) + ( $order->rate_per_pick* $order->pick);
        $totalAmount = $warpAmount + $weftAmount + ($order->sizing_lbs* $calc['warp_consumption']* $order->total_meters_required) + $warpingAmount + $conversionAmount;
 
        $costHtml = '
        <table cellpadding="0" cellspacing="0" width="100%">
        <tr>
            <td width="35%" style="vertical-align:top;">
                <table cellpadding="4" cellspacing="0" width="100%" style="border:0.75px solid #000; font-size:9px;">
                    <tr><td width="60%" style="border:0.75px solid #000;">Warp Yarn Count</td><td width="40%" style="border:0.75px solid #000;">' . $this->fmtNum($order->warp_count) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Weft Yarn Count</td><td style="border:0.75px solid #000;">' . $this->fmtNum($order->weft_count) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Reed</td><td style="border:0.75px solid #000;">' . $this->fmtNum($order->reed) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Pick</td><td style="border:0.75px solid #000;">' . $this->fmtNum($order->pick) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Width</td><td style="border:0.75px solid #000;">' . $this->fmtNum($order->width) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Reed Count</td><td style="border:0.75px solid #000;">' . $this->fmtNum($order->reed_count) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Reed Space</td><td style="border:0.75px solid #000;">' . number_format($order->reed_space, 2) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Warp Shrinkage%</td><td style="border:0.75px solid #000;">' . number_format($order->warp_conversion_pct, 2) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Weft Shrinkage%</td><td style="border:0.75px solid #000;">' . number_format($order->weft_conversion_pct, 2) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Warp Weight</td><td style="border:0.75px solid #000;">' . number_format($calc['warp_consumption'], 4) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;">Weft Weight</td><td style="border:0.75px solid #000;">' . number_format($calc['weft_consumption'], 4) . '</td></tr>
                    <tr><td style="border:0.75px solid #000;"><b>Total Weight</b></td><td style="border:0.75px solid #000;"><b>' . number_format($calc['total_yarn_weight_consumed'], 4) . '</b></td></tr>
                </table>
            </td>
            <td width="5%"></td>
            <td width="60%" style="vertical-align:top;">
                <table cellpadding="4" cellspacing="0" width="100%" style="border:0.75px solid #000; font-size:9px;">
                    <tr style="background-color:#f0f0f0;">
                        <td width="30%" style="border:0.75px solid #000;">&nbsp;</td>
                        <td width="20%" style="border:0.75px solid #000;"><b>Rate</b></td>
                        <td width="20%" style="border:0.75px solid #000;"><b>Cost</b></td>
                        <td width="30%" style="border:0.75px solid #000;"><b>Amount</b></td>
                    </tr>
                    <tr>
                        <td style="border:0.75px solid #000;">Warp Yarn</td>
                        <td style="border:0.75px solid #000;">' . number_format($order->warp_yarn_cost_price, 2) . '</td>
                        <td style="border:0.75px solid #000;">'.  number_format($order->warp_yarn_cost_price * $calc['warp_consumption'], 2). '</td>
                        <td style="border:0.75px solid #000;">' . number_format($warpAmount, 2) . '</td>
                    </tr>
                    <tr>
                        <td style="border:0.75px solid #000;">Weft Yarn</td>
                        <td style="border:0.75px solid #000;">' . number_format($order->weft_yarn_cost_price, 2) . '</td>
                        <td style="border:0.75px solid #000;">'.  number_format($order->weft_yarn_cost_price * $calc['weft_consumption'], 3). '</td>
                        <td style="border:0.75px solid #000;">' . number_format($weftAmount, 2) . '</td>
                    </tr>
                    <tr>
                        <td style="border:0.75px solid #000;">Sizing</td>
                        <td style="border:0.75px solid #000;">' . number_format($order->sizing_lbs, 2) . '</td>
                        <td style="border:0.75px solid #000;">'.  number_format($order->sizing_lbs* $calc['warp_consumption'], 2). '</td>
                        <td style="border:0.75px solid #000;">'.  number_format($order->sizing_lbs* $calc['warp_consumption']*$order->total_meters_required, 2). '</td>
                    </tr>
                    <tr>
                        <td style="border:0.75px solid #000;">Warping</td>
                        <td style="border:0.75px solid #000;">' . number_format($order->warping, 2) . '</td>
                        <td style="border:0.75px solid #000;">' . number_format($order->warping, 2) . '</td>
                        <td style="border:0.75px solid #000;">' . number_format($warpingAmount, 2) . '</td>
                    </tr>
                    <tr>
                        <td style="border:0.75px solid #000;">Conversion</td>
                        <td style="border:0.75px solid #000;">' . number_format($order->rate_per_pick, 2) . '</td>
                        <td style="border:0.75px solid #000;">' . number_format($order->weaving_cost_per_meter, 2) . '</td>
                        <td style="border:0.75px solid #000;">' . number_format($conversionAmount, 2) . '</td>
                    </tr>
                    <tr style="background-color:#f0f0f0;">
                        <td colspan="2" style="border:0.75px solid #000;"><b>Total Cost</b></td>
                        <td style="border:0.75px solid #000;"><b>Rs.' . number_format($totalCost, 2) . '</b></td>
                        <td style="border:0.75px solid #000;"><b>Rs.' . number_format($totalAmount, 2) . '</b></td>
                    </tr>
                </table>
            </td>
        </tr>
        </table>';
 
        $pdf->writeHTML($costHtml, true, false, false, false, '');
 
        return $pdf->Output($order->order_no . '.pdf', 'I');
    }
 
    private function qualityString(PurchaseOrder $order): string
    {
        $parts = [];
 
        if ($order->warp_count && $order->weft_count) {
            $parts[] = $this->fmtNum($order->warp_count) . '*' . $this->fmtNum($order->weft_count);
        }
 
        if ($order->reed && $order->pick) {
            $parts[] = $this->fmtNum($order->reed) . '*' . $this->fmtNum($order->pick);
        }
 
        $construction = implode('/', $parts);
 
        $widthPart = $order->width ? $this->fmtNum($order->width) . '"' : null;
        $namePart = $order->greigeProduct->name ?? $order->item_name ?? null;
 
        return trim(implode(' - ', array_filter([$construction, trim(($widthPart ?? '') . ' ' . ($namePart ?? ''))])));
    }
 
    private function fmtNum($value): string
    {
        $value = (float) $value;
        $formatted = number_format($value, 4, '.', '');
        $formatted = rtrim(rtrim($formatted, '0'), '.');
 
        return $formatted === '' ? '0' : $formatted;
    }

}