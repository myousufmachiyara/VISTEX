<?php

namespace App\Support\Mobile\Modules;

use App\Models\{Forecast, Location, Product, ProductCategory, PurchaseOrder, TaxMaster, TermAndCondition};
use App\Services\CpoFormulaService;
use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Purchase Orders — Purchasing, Weaving (CPO) and Processing, exactly as the web create / edit / show pages. */
class PurchaseOrders extends Module
{
    public string $key = 'purchase_orders';
    public string $title = 'Purchase Orders';
    public string $icon = 'shopping_cart';
    public string $group = 'Purchase';
    public int $order = 10;
    public ?string $perm = 'purchase_orders.index';
    public ?string $indexRoute = 'purchase_orders.index';
    public ?string $showRoute = 'purchase_orders.show';
    public array $fileRoutes = ['purchase_orders.print'];
    public array $targetRoutes = ['purchase_orders.edit'];

    private const TYPES = ['purchase' => 'Purchasing', 'weaving' => 'Weaving', 'processing' => 'Processing'];

    public function items(array $data, Request $r): iterable { return $data['orders'] ?? []; }

    public function row($o): array
    {
        return ['id' => $o->id, 'title' => $o->order_no . ($o->revision_no ? ' R' . $o->revision_no : ''),
            'subtitle' => $o->vendor->name ?? '', 'meta' => (self::TYPES[$o->type] ?? $o->type) . ' · ' . ($o->category->name ?? ''),
            'status' => PurchaseOrder::STATUSES[$o->status] ?? $o->status, 'amount' => Ui::money($o->total_amount), 'date' => Ui::date($o->order_date)];
    }

    public function filters(array $data, Request $r): array
    {
        return [
            Ui::select('status', 'Status', Ui::pairs(PurchaseOrder::STATUSES)),
            Ui::select('type', 'Type', Ui::pairs(self::TYPES)),
        ];
    }

    public function createForms(): array { return [['form' => 'create', 'label' => 'New Purchase Order']]; }

    // ── record ──
    public function detail(array $data, int $id): array
    {
        $o = $data['order'];
        $s = [];
        $s[] = Ui::fields('Order', [
            'Type' => self::TYPES[$o->type] ?? $o->type, 'Category' => $o->category->name ?? null,
            'Supplier' => $o->vendor->name ?? null, 'From location' => $o->fromLocation->name ?? null,
            'Drop-off' => $o->dropOffLocation->name ?? null, 'Order date' => Ui::date($o->order_date),
            'Expected' => Ui::date($o->expected_date), 'Customer order' => $o->job->job_no ?? null,
            'Process' => $o->serviceType->name ?? null, 'Program' => $o->program,
            'Payment' => ucfirst((string) $o->payment_term_type) . ($o->payment_term_days ? ' · ' . $o->payment_term_days . ' days' : '') . ($o->payment_term_note ? ' · ' . $o->payment_term_note : ''),
            'GST' => $o->gst_applicable ? (($o->tax->name ?? 'GST') . ' (' . Ui::qty($o->gst_rate) . '%)') : 'Without GST',
            'Broker' => $o->broker ? $o->broker->name . ' · ' . Ui::money($o->broker_commission_amount) : null,
            'Created by' => $o->creator->name ?? null, 'Approved by' => $o->approver ? $o->approver->name . ' · ' . Ui::date($o->approved_at) : null,
            'Rejection reason' => $o->status === PurchaseOrder::STATUS_REJECTED ? $o->rejection_reason : null,
            'Note' => $o->status === PurchaseOrder::STATUS_DRAFT ? $o->rejection_reason : null,
            'Remarks' => $o->remarks,
        ]);

        if ($o->type === 'weaving') {
            $s[] = Ui::fields('Weaving (CPO)', [
                'Warp yarn' => $o->warpProduct->name ?? null, 'Weft yarn' => $o->weftProduct->name ?? null,
                'Greige' => $o->greigeProduct->name ?? null, 'Warp count' => Ui::qty($o->warp_count), 'Weft count' => Ui::qty($o->weft_count),
                'Reed' => Ui::qty($o->reed), 'Pick' => Ui::qty($o->pick), 'Width' => Ui::qty($o->width), 'Reed count' => Ui::qty($o->reed_count),
                'Reed space' => Ui::qty($o->reed_space, 3), 'Total meters' => Ui::qty($o->total_meters_required, 3),
                'Rate per pick' => Ui::qty($o->rate_per_pick, 4), 'GSM' => Ui::qty($o->gsm, 2),
                'Warp required (lbs)' => Ui::qty($o->warp_required_lbs, 2), 'Weft required (lbs)' => Ui::qty($o->weft_required_lbs, 2),
                'Total yarn required (lbs)' => Ui::qty($o->total_yarn_required, 2),
            ]);
        }
        if ($o->type === 'processing') {
            $spec = (array) ($o->fabric_specs ?? []);
            $s[] = Ui::fields('Fabric', ['Greige' => $o->greigeProduct->name ?? null, 'PO type' => $spec['po_kind'] ?? null,
                'Sample / Bulk' => isset($spec['is_sample']) ? (!empty($spec['is_sample']) ? 'Sample' : 'Bulk') : null,
                'Greige width' => $spec['greige_width'] ?? null, 'Finished width' => $spec['finished_width'] ?? null,
                'Finished GSM' => $spec['finished_gsm'] ?? null, 'Dyestuff' => $spec['dyestuff'] ?? null, 'Finish' => $spec['finish'] ?? null]);
            if (!empty($spec['lab_requirements'])) {
                $s[] = Ui::table('Lab requirements', ['Requirement', 'Value'], array_map(fn($l) => [$l['label'] ?? '', $l['value'] ?? ''], $spec['lab_requirements']));
            }
            if (!empty($spec['notes'])) $s[] = Ui::text('Notes', implode("\n", array_filter((array) $spec['notes'])));
        }

        if ($o->items->isNotEmpty()) {
            $rows = [];
            foreach ($o->items as $i) {
                $name = $o->type === 'processing'
                    ? trim(implode(' · ', array_filter([$i->collection, $i->pattern_code, $i->design, $i->color_scheme])))
                    : ($i->product->name ?? '');
                $rows[] = [$name ?: ($i->product->name ?? '—'), Ui::qty($i->quantity, 3) . ($i->packing_label ? ' (' . $i->packing_label . ')' : ''),
                    Ui::qty($i->quantity_received, 3), Ui::money($i->rate), Ui::money($i->amount)];
            }
            $s[] = Ui::table('Items', ['Item', ['label' => 'Qty', 'align' => 'right'], ['label' => 'Received', 'align' => 'right'],
                ['label' => 'Rate', 'align' => 'right'], ['label' => 'Amount', 'align' => 'right']], $rows);
        }
        $s[] = Ui::fields('Totals', ['Subtotal' => Ui::money($o->subtotal), 'GST' => Ui::money($o->gst_amount), 'Total' => Ui::money($o->total_amount)]);

        if ($o->openObjections->isNotEmpty()) {
            $s[] = Ui::table('Open objections', ['Type', 'Raised by', 'Details'], $o->openObjections->map(fn($x) => [
                $x->objection_type ?? $x->type ?? '', $x->raisedBy->name ?? '', $x->description ?? $x->details ?? ''])->all());
        }
        if ($o->terms->isNotEmpty()) $s[] = Ui::text('Terms & conditions', $o->terms->map(fn($t) => '• ' . $t->title . ($t->description ? ': ' . $t->description : ''))->implode("\n"));

        $links = [];
        foreach ($o->issuances as $iss) $links[] = Ui::link('issuances', $iss->id, $iss->issue_no, 'Issuance · ' . Ui::date($iss->issue_date ?? $iss->created_at));
        foreach ($o->challans as $c) $links[] = Ui::link('challans', $c->id, $c->challan_no, 'Challan · ' . ($c->status ?? ''));
        foreach ($o->receivings as $g) $links[] = Ui::link('purchase_receivings', $g->id, $g->receiving_no, 'GRN · ' . ($g->status ?? ''));
        if ($links) $s[] = Ui::links('Related documents', $links);

        if ($o->amendments->isNotEmpty()) {
            $s[] = Ui::table('Amendments', ['Requested', 'By', 'Status', 'Reason'], $o->amendments->map(fn($a) => [
                Ui::date($a->created_at), $a->requestedBy->name ?? '', $a->status, $a->reason ?? $a->rejection_reason ?? ''])->all());
        }

        return ['title' => $o->order_no, 'subtitle' => ($o->vendor->name ?? '') . ' · ' . (self::TYPES[$o->type] ?? ''),
            'status' => PurchaseOrder::STATUSES[$o->status] ?? $o->status, 'sections' => $s];
    }

    public function actions(array $data, int $id): array
    {
        $o = $data['order'];
        $u = auth()->user();
        $a = [];
        if ($o->canBeEditedBy($u)) $a[] = $this->formAct($o->status === PurchaseOrder::STATUS_REJECTED ? 'Revise & Resubmit' : 'Edit', 'edit', ['id' => $id]);
        if ($o->canBeSubmittedBy($u)) $a[] = $this->act('Submit for approval', 'purchase_orders.submit', ['id' => $id], ['confirm' => 'Submit ' . $o->order_no . ' for approval?']);
        if ($o->status === PurchaseOrder::STATUS_PENDING && $o->canBeRecalledBy($u) && !$o->canBeApprovedBy($u)) {
            $a[] = $this->act('Recall to Draft', 'purchase_orders.recall', ['id' => $id], ['confirm' => 'Recall this PO to Draft?']);
        }
        if ($o->status === PurchaseOrder::STATUS_PENDING && $o->canBeApprovedBy($u)) {
            $a[] = $this->act('Approve', 'purchase_orders.approve', ['id' => $id], ['confirm' => 'Approve ' . $o->order_no . '?', 'style' => 'primary']);
            $a[] = $this->act('Reject', 'purchase_orders.reject', ['id' => $id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Reason for rejection', 'required' => true]]);
        }
        if ($o->canBeRevertedBy($u) && !$o->revertBlocker()) {
            $a[] = $this->act('Revert approval', 'purchase_orders.revert', ['id' => $id], ['style' => 'danger',
                'prompt' => ['name' => 'reason', 'label' => 'Reason (PO goes back to Draft)', 'required' => true]]);
        }
        $a[] = ['label' => 'Print', 'print' => 'purchase_orders.print', 'params' => ['id' => $id]];
        if (in_array($o->status, [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_ISSUED, PurchaseOrder::STATUS_PARTIAL], true)) {
            $a[] = $this->formAct('Report objection', 'objection', ['id' => $id]);
            if ($this->can('purchase_orders.edit')) $a[] = $this->formAct('Request amendment', 'amend', ['id' => $id]);
            if ($o->type !== 'purchase') {
                $a[] = $this->formAct('New issuance', 'create', ['type' => $o->type === 'weaving' ? 'yarn_weaving' : 'greige_processing', 'purchase_order_id' => $id], ['module' => 'issuances']);
            }
        }
        foreach ($o->amendments->where('status', 'Pending') as $am) {
            if (!$u->hasRole('superadmin')) break;
            $a[] = $this->act('Approve amendment #' . $am->id, 'purchase_order_amendments.approve', ['id' => $am->id], ['confirm' => 'Approve this amendment? The PO will be revised.']);
            $a[] = $this->act('Reject amendment #' . $am->id, 'purchase_order_amendments.reject', ['id' => $am->id], ['style' => 'danger', 'prompt' => ['name' => 'reason', 'label' => 'Reason for rejecting', 'required' => true]]);
        }
        if ($o->canBeDeletedBy($u)) $a[] = $this->act('Delete', 'purchase_orders.destroy', ['id' => $id], ['style' => 'danger', 'confirm' => 'Delete ' . $o->order_no . '?']);
        return $a;
    }

    // ── forms ──
    public function forms(): array
    {
        return [
            'create' => [
                'title' => 'New Purchase Order', 'route' => 'purchase_orders.store', 'source' => 'purchase_orders.create',
                'fields' => fn($src, $ctx) => $this->fields($src, $ctx, null),
                'values' => fn($src, $ctx) => $this->createValues($src, $ctx),
                'transform' => fn($in, $ctx) => $this->transform($in),
                'preview' => fn($v, $ctx) => $this->preview($v, $ctx),
                'buttons' => [['label' => 'Save as Draft', 'values' => ['submit_action' => 'draft']],
                    ['label' => 'Save & Submit', 'values' => ['submit_action' => 'submit'], 'primary' => true]],
            ],
            'edit' => [
                'title' => fn($src, $ctx) => 'Edit ' . ($src['order']->order_no ?? 'PO'), 'route' => 'purchase_orders.update',
                'params' => fn($ctx) => ['id' => $ctx['id'] ?? 0], 'method' => 'PUT',
                'source' => 'purchase_orders.edit', 'source_params' => fn($ctx) => ['id' => $ctx['id'] ?? 0],
                'fields' => fn($src, $ctx) => $this->fields($src, $ctx, $src['order']),
                'values' => fn($src, $ctx) => $this->editValues($src, $ctx),
                'transform' => fn($in, $ctx) => $this->transform($in),
                'preview' => fn($v, $ctx) => $this->preview($v, $ctx),
            ],
            'objection' => [
                'title' => 'Report objection', 'route' => 'purchase_order_objections.store', 'params' => fn($ctx) => ['poId' => $ctx['id'] ?? 0],
                'notes' => 'The PO creator or category in-charge will review it.',
                'fields' => fn($src, $ctx) => [Ui::req(Ui::input('remarks', 'What is wrong?', 'textarea'))],
            ],
            'amend' => [
                'title' => 'Request amendment', 'route' => 'purchase_orders.amendments.store', 'params' => fn($ctx) => ['poId' => $ctx['id'] ?? 0],
                'notes' => 'Changes apply after superadmin approval.',
                'fields' => function ($src, $ctx) {
                    $po = PurchaseOrder::findOrFail($ctx['id'] ?? 0);
                    $f = [Ui::input('expected_date', 'Expected date', 'date')];
                    if ($po->type === 'weaving') { $f[] = Ui::input('total_meters_required', 'Total meters required', 'number'); $f[] = Ui::input('rate_per_pick', 'Rate per pick', 'number'); }
                    $f[] = Ui::select('payment_term_type', 'Payment term', Ui::pairs(['cash' => 'Cash', 'credit' => 'Credit', 'pdc' => 'PDC', 'advance' => 'Advance (already paid — no PDC)', 'other' => 'Other']));
                    $f[] = Ui::input('payment_term_days', 'Payment days', 'number');
                    $f[] = Ui::input('remarks', 'Remarks (replaces existing)', 'textarea');
                    $f[] = Ui::req(Ui::input('reason', 'Reason for amendment', 'textarea'));
                    return $f;
                },
                'values' => function ($src, $ctx) {
                    $po = PurchaseOrder::findOrFail($ctx['id'] ?? 0);
                    return ['expected_date' => Ui::ymd($po->expected_date), 'total_meters_required' => $po->total_meters_required, 'rate_per_pick' => $po->rate_per_pick,
                        'payment_term_type' => $po->payment_term_type, 'payment_term_days' => $po->payment_term_days, 'remarks' => $po->remarks];
                },
            ],
        ];
    }

    private function categoryCode($id): ?string { return $id ? ProductCategory::whereKey($id)->value('code') : null; }

    /** The PO type that the chosen category / type select resolves to (greige asks; everything else is Purchasing). */
    private function typeOf(array $ctx, ?PurchaseOrder $o): ?string
    {
        if ($o) return $o->type;
        $cat = $ctx['product_category_id'] ?? null;
        if (!$cat) return null;
        if ($this->categoryCode($cat) !== 'greige') return 'purchase';
        return in_array($ctx['type'] ?? '', array_keys(self::TYPES), true) ? $ctx['type'] : null;
    }

    private function fields(array $src, array $ctx, ?PurchaseOrder $o): array
    {
        $catId = $o ? $o->product_category_id : ($ctx['product_category_id'] ?? null);
        $code = $this->categoryCode($catId);
        $type = $this->typeOf($ctx, $o);
        $vendorId = $ctx['vendor_id'] ?? ($o?->vendor_id);
        $f = [];

        if ($o) {
            $f[] = Ui::input('_info', 'Order', 'info', ['value' => $o->order_no . ' · ' . (self::TYPES[$o->type] ?? '') . ' · ' . ($o->category->name ?? '')]);
            $f[] = Ui::input('product_category_id', 'Category', 'hidden');
        } else {
            $f[] = Ui::req(Ui::select('product_category_id', 'Product category', Ui::options($src['categories'] ?? []), ['reload' => true]));
            if ($code === 'greige') $f[] = Ui::req(Ui::select('type', 'Type', Ui::pairs(self::TYPES), ['reload' => true]));
            if (!$type) {
                $f[] = Ui::input('_hint', '', 'info', ['value' => $catId ? 'Select a Type to continue.' : 'Select a Category to continue.']);
                return $f;
            }
            if ($code !== 'greige') $f[] = Ui::input('type', 'Type', 'hidden');
        }

        $vendorLocs = $vendorId ? Location::where('vendor_id', $vendorId)->active()->orderBy('name')->get(['id', 'name']) : collect();
        $f[] = Ui::req(Ui::select('vendor_id', 'Supplier', Ui::options($src['vendors'] ?? []), ['reload' => true]));
        $f[] = Ui::select('from_location_id', 'From location', Ui::options($vendorLocs), ['help' => $vendorId ? null : 'Select supplier first']);
        $f[] = Ui::req(Ui::select('drop_off_location_id', 'Drop-off location', Ui::options($src['dropOffLocations'] ?? [])));
        $f[] = Ui::req(Ui::input('order_date', 'Order date', 'date'));
        $f[] = Ui::input('expected_date', 'Expected date', 'date');

        if ($type === 'weaving' || ($type === 'purchase' && in_array($code, ['yarn', 'greige'], true))) {
            $f[] = Ui::select('broker_id', 'Broker (optional)', Ui::options($src['brokers'] ?? []));
            $f[] = Ui::input('broker_commission_amount', 'Broker commission amount', 'number', ['show_if' => ['field' => 'broker_id', 'filled' => true]]);
        }
        $f[] = Ui::req(Ui::select('payment_term_type', 'Payment term', Ui::pairs(['cash' => 'Cash', 'credit' => 'Credit', 'pdc' => 'PDC', 'advance' => 'Advance (already paid — no PDC)', 'other' => 'Other'])));
        $f[] = Ui::input('payment_term_days', 'Days', 'number', ['show_if' => ['field' => 'payment_term_type', 'in' => ['credit', 'pdc']], 'required' => true]);
        $f[] = Ui::input('payment_term_note', 'Payment note', 'text', ['show_if' => ['field' => 'payment_term_type', 'in' => ['other', 'advance']]]);
        $f[] = Ui::req(Ui::select('gst_applicable', 'GST terms', Ui::pairs(['1' => 'With GST', '0' => 'Without GST'])));
        $f[] = Ui::select('tax_id', 'Tax', Ui::options($src['taxes'] ?? [], 'id', fn($t) => $t->name . ' (' . Ui::qty($t->rate) . '%)'), ['show_if' => ['field' => 'gst_applicable', 'in' => ['1']], 'required' => true]);

        $units = Ui::options($src['units'] ?? [], 'id', fn($u) => $u->name . ($u->shortcode ? ' (' . $u->shortcode . ')' : ''));
        if ($type === 'purchase') {
            $products = $catId ? Product::where('category_id', $catId)->active()->orderBy('name')->get(['id', 'name', 'sku']) : collect();
            $f[] = ['type' => 'lines', 'name' => 'items', 'label' => 'Items', 'min' => 1, 'title_field' => '_title', 'fields' => [
                Ui::req(Ui::select('product_id', 'Item', Ui::options($products, 'id', fn($p) => $p->name . ($p->sku ? ' (' . $p->sku . ')' : '')))),
                Ui::select('measurement_unit', 'Unit', $units),
                Ui::input('pack_qty', 'Qty (bags / packs)', 'number'),
                Ui::input('qty_per_pack', 'Qty per pack (item unit)', 'number', ['help' => 'Leave blank to enter total quantity directly']),
                Ui::input('quantity', 'Total qty', 'number', ['help' => 'Filled from packs × qty per pack when both are given']),
                Ui::req(Ui::input('rate', 'Rate per unit', 'number')),
            ]];
        } elseif ($type === 'weaving') {
            $yarn = Ui::options($src['yarnProducts'] ?? [], 'id', fn($p) => $p->name . ' (' . $p->sku . ')');
            $f[] = ['type' => 'heading', 'name' => '_h_w', 'label' => 'Weaving / CPO details'];
            $f[] = Ui::req(Ui::select('warp_product_id', 'Warp yarn', $yarn));
            $f[] = Ui::req(Ui::select('weft_product_id', 'Weft yarn', $yarn));
            $f[] = Ui::req(Ui::select('greige_product_id', 'Output greige product', Ui::options($src['greigeProducts'] ?? [], 'id', fn($p) => $p->name . ' (' . $p->sku . ')')));
            foreach (['warp_count' => 'Warp count', 'weft_count' => 'Weft count', 'reed_input' => 'Reed', 'pick' => 'Pick', 'width' => 'Width',
                         'reed_count' => 'Reed count', 'total_meters_required' => 'Total meters', 'rate_per_pick' => 'Rate per pick'] as $n => $l) {
                $f[] = Ui::req(Ui::input($n, $l, 'number'));
            }
            $f[] = Ui::input('reed_space', 'Reed space', 'number', ['help' => 'Leave blank to calculate']);
            foreach (['sizing_lbs' => 'Sizing (lbs)', 'warping' => 'Warping', 'warp_conversion_pct' => 'Warp shrinkage %', 'weft_conversion_pct' => 'Weft shrinkage %',
                         'warp_yarn_cost_price' => 'Warp yarn cost price', 'weft_yarn_cost_price' => 'Weft yarn cost price'] as $n => $l) {
                $f[] = Ui::input($n, $l, 'number');
            }
        } elseif ($type === 'processing') {
            $jobs = Ui::options($src['approvedJobs'] ?? [], 'id', fn($j) => $j->job_no . ' · ' . ($j->customer->name ?? '') . ($j->customer_po_number ? ' · ' . $j->customer_po_number : ''));
            $f[] = ['type' => 'heading', 'name' => '_h_p', 'label' => 'Processing details'];
            $f[] = Ui::select('job_id', 'Customer order (optional)', $jobs, ['reload' => true, 'help' => 'Pick an approved customer order to load its lines, or enter the patterns yourself.']);
            $f[] = Ui::select('fabric_specs.po_kind', 'PO type', Ui::pairs(['Outsource Processing' => 'Outsource Processing', 'In-house Processing' => 'In-house Processing']));
            $f[] = Ui::select('fabric_specs.is_sample', 'Sample / Bulk', Ui::pairs(['0' => 'Bulk', '1' => 'Sample']));
            $f[] = Ui::input('program', 'Program', 'text', ['help' => 'e.g. 100% Cotton']);
            $f[] = Ui::req(Ui::select('greige_product_id', 'Fabric quality (greige)', Ui::options($src['greigeProducts'] ?? [], 'id', fn($p) => $p->name . ' (' . $p->sku . ')')));
            $f[] = Ui::req(Ui::select('service_type_id', 'Process type', Ui::options($src['serviceTypes'] ?? [])));
            foreach (['greige_width' => 'Greige width', 'finished_width' => 'Finished width', 'finished_gsm' => 'Finished GSM', 'dyestuff' => 'Dyestuff', 'finish' => 'Finish'] as $n => $l) {
                $f[] = Ui::input('fabric_specs.' . $n, $l);
            }
            $packs = Ui::options($src['packagings'] ?? []);
            $f[] = ['type' => 'lines', 'name' => 'items', 'label' => 'Patterns / lines', 'min' => 1, 'title_field' => 'pattern_code', 'fields' => [
                Ui::input('job_item_id', 'Job line', 'hidden'),
                Ui::input('_ordered', 'Ordered / planned', 'info'),
                Ui::input('collection', 'Collection'), Ui::input('pattern_code', 'Pattern code'),
                Ui::input('design', 'Design'), Ui::input('color_scheme', 'Colour scheme'),
                Ui::select('product_id', 'Packaging (SKU)', $packs),
                Ui::req(Ui::input('quantity', 'Quantity (m)', 'number')), Ui::req(Ui::input('rate', 'Rate', 'number')),
            ]];
            $f[] = ['type' => 'lines', 'name' => 'fabric_specs.lab_requirements', 'label' => 'Lab requirements', 'title_field' => 'label', 'fields' => [
                Ui::input('label', 'Requirement'), Ui::input('value', 'Value')]];
            $f[] = ['type' => 'lines', 'name' => 'fabric_specs.notes', 'label' => 'Notes', 'fields' => [Ui::input('text', 'Note', 'textarea')]];
        }

        $f[] = Ui::input('remarks', 'Remarks', 'textarea');
        $f[] = Ui::input('attachments', 'Attachments', 'file', ['multiple' => true]);

        $terms = $o ? ($src['terms'] ?? collect()) : TermAndCondition::active()->forType($type)->orderBy('sort_order')->orderBy('title')->get();
        if (count($terms)) {
            $f[] = Ui::input('term_ids', 'Terms & conditions', 'multiselect', ['options' => Ui::options($terms, 'id', 'title')]);
            $f[] = Ui::input('terms_submitted', '', 'hidden');
        }
        return $f;
    }

    private function createValues(array $src, array $ctx): array
    {
        $type = $this->typeOf($ctx, null);
        $v = ['order_date' => now()->toDateString(), 'payment_term_type' => 'cash', 'gst_applicable' => '1', 'terms_submitted' => '1',
            'tax_id' => (string) (collect($src['taxes'] ?? [])->firstWhere('is_default', true)->id ?? ''),
            'fabric_specs.po_kind' => 'Outsource Processing', 'fabric_specs.is_sample' => '0', 'sizing_lbs' => '0', 'warping' => '0',
            'warp_conversion_pct' => '0', 'weft_conversion_pct' => '0', 'warp_yarn_cost_price' => '0', 'weft_yarn_cost_price' => '0'];
        if ($type) {
            $v['type'] = $type;
            $v['term_ids'] = TermAndCondition::active()->forType($type)->where('is_default_checked', true)->pluck('id')->map(fn($i) => (string) $i)->all();
        }
        if ($type === 'processing' && ($ctx['_changed'] ?? '') === 'type') {
            $v['fabric_specs.lab_requirements'] = array_map(fn($l) => ['label' => $l, 'value' => ''], ['Strike-Off', 'Lab Dips', 'Shrinkage', 'Colour Fastness (Wash)', 'Colour Fastness (Rubbing)', 'Finish']);
        }
        if ($type === 'processing' && ($ctx['_changed'] ?? '') === 'job_id') $v['items'] = $this->jobLines((int) ($ctx['job_id'] ?? 0), 0);
        return $v;
    }

    private function jobLines(int $jobId, int $excludePo): array
    {
        if (!$jobId) return [];
        $res = \App\Support\Mobile\WebBridge::call('purchase_orders.job_items', ['jobId' => $jobId], ['exclude_po' => $excludePo]);
        $data = $res['response'] instanceof \Illuminate\Http\JsonResponse ? $res['response']->getData(true) : [];
        $out = [];
        foreach ($data['items'] ?? [] as $it) {
            $remaining = max(0, round($it['ordered'] - $it['planned'], 3));
            $out[] = ['job_item_id' => $it['id'], 'collection' => $it['collection'], 'pattern_code' => $it['pattern_code'], 'design' => $it['design'],
                'color_scheme' => $it['color_scheme'], 'product_id' => (string) ($it['product_id'] ?? ''), 'quantity' => $remaining, 'rate' => 0,
                '_ordered' => Ui::qty($it['ordered'], 3) . ' ordered · ' . Ui::qty($it['planned'], 3) . ' on other POs'];
        }
        return $out;
    }

    private function editValues(array $src, array $ctx): array
    {
        /** @var PurchaseOrder $o */
        $o = $src['order'];
        $v = [];
        if (!empty($ctx['_changed'])) {
            if ($ctx['_changed'] === 'job_id' && $o->type === 'processing') $v['items'] = $this->jobLines((int) ($ctx['job_id'] ?? 0), $o->id);
            return $v;
        }
        foreach (['vendor_id', 'from_location_id', 'drop_off_location_id', 'broker_id', 'broker_commission_amount', 'payment_term_type', 'payment_term_days',
                     'payment_term_note', 'tax_id', 'remarks', 'warp_product_id', 'weft_product_id', 'greige_product_id', 'warp_count', 'weft_count', 'pick', 'width',
                     'reed_count', 'reed_space', 'total_meters_required', 'rate_per_pick', 'sizing_lbs', 'warping', 'warp_conversion_pct', 'weft_conversion_pct',
                     'warp_yarn_cost_price', 'weft_yarn_cost_price', 'job_id', 'program', 'service_type_id'] as $k) {
            $v[$k] = $o->$k === null ? '' : (string) (is_numeric($o->$k) ? (float) $o->$k : $o->$k);
        }
        $v['reed_input'] = (string) (float) $o->reed;
        $v['product_category_id'] = (string) $o->product_category_id;
        $v['order_date'] = Ui::ymd($o->order_date);
        $v['expected_date'] = Ui::ymd($o->expected_date);
        $v['gst_applicable'] = $o->gst_applicable ? '1' : '0';
        $v['terms_submitted'] = '1';
        $v['term_ids'] = $o->terms->pluck('term_id')->filter()->map(fn($i) => (string) $i)->values()->all();
        $spec = (array) ($o->fabric_specs ?? []);
        foreach (['po_kind', 'greige_width', 'finished_width', 'finished_gsm', 'dyestuff', 'finish'] as $k) $v['fabric_specs.' . $k] = (string) ($spec[$k] ?? '');
        $v['fabric_specs.is_sample'] = !empty($spec['is_sample']) ? '1' : '0';
        $v['fabric_specs.lab_requirements'] = array_values((array) ($spec['lab_requirements'] ?? []));
        $v['fabric_specs.notes'] = array_map(fn($n) => ['text' => $n], array_values(array_filter((array) ($spec['notes'] ?? []))));
        if ($o->type === 'processing') {
            $v['items'] = array_map(fn($l) => array_merge($l, ['product_id' => (string) ($l['product_id'] ?? ''),
                '_ordered' => $l['ordered'] !== null ? Ui::qty($l['ordered'], 3) . ' ordered' : '']), $src['procSeed'] ?? []);
        } else {
            $v['items'] = $o->items->map(fn($i) => ['product_id' => (string) $i->product_id, 'measurement_unit' => (string) ($i->measurement_unit ?? ''),
                'pack_qty' => $i->pack_qty !== null ? (float) $i->pack_qty : '', 'qty_per_pack' => $i->qty_per_pack !== null ? (float) $i->qty_per_pack : '',
                'quantity' => (float) $i->quantity, 'rate' => (float) $i->rate, 'forecast_id' => $i->forecast_id, '_title' => $i->product->name ?? ''])->all();
        }
        return $v;
    }

    /** App payload → the web form's request shape. */
    private function transform(array $in): array
    {
        if (isset($in['fabric_specs']['notes']) && is_array($in['fabric_specs']['notes'])) {
            $in['fabric_specs']['notes'] = array_values(array_filter(array_map(fn($n) => is_array($n) ? ($n['text'] ?? '') : $n, $in['fabric_specs']['notes'])));
        }
        foreach ($in['items'] ?? [] as $i => $line) {
            $pack = (float) ($line['pack_qty'] ?? 0); $per = (float) ($line['qty_per_pack'] ?? 0);
            if ($pack > 0 && $per > 0 && ($line['quantity'] ?? '') === '') $in['items'][$i]['quantity'] = round($pack * $per, 3);
            foreach ($line as $k => $val) if ($val === '') $in['items'][$i][$k] = null;
        }
        foreach (['from_location_id', 'expected_date', 'broker_id', 'tax_id', 'job_id', 'reed_space'] as $k) if (($in[$k] ?? null) === '') $in[$k] = null;
        if (($in['gst_applicable'] ?? '1') === '0') $in['tax_id'] = null;
        return $in;
    }

    // ── preview (web's live totals / Calculated Preview) ──
    private function preview(array $v, array $ctx = []): array
    {
        $gst = ($v['gst_applicable'] ?? '1') === '1';
        $rate = $gst && !empty($v['tax_id']) ? (float) TaxMaster::whereKey($v['tax_id'])->value('rate') : 0;
        $type = $v['type'] ?? null;
        if (!empty($ctx['id'])) $type = PurchaseOrder::whereKey($ctx['id'])->value('type');

        if (!empty($v['warp_count']) || $type === 'weaving') {
            $need = ['reed_input', 'reed_count', 'warp_count', 'weft_count', 'pick', 'width', 'total_meters_required', 'rate_per_pick'];
            foreach ($need as $k) if ((float) ($v[$k] ?? 0) <= 0) return ['title' => 'Calculated preview', 'sections' => [Ui::text(null, 'Enter warp/weft count, reed, pick, width, reed count, total meters and rate per pick to see the calculation.')]];
            $data = $v; $data['reed'] = $v['reed_input'];
            $svc = app(CpoFormulaService::class);
            $c = $svc->withGst($svc->calculate($data), $gst, $rate);
            $labels = ['item_name' => 'Item name', 'warp_gsm' => 'Warp GSM', 'weft_gsm' => 'Weft GSM', 'gsm' => 'Total GSM', 'gsm_kg' => 'Per meter kg',
                'reed_space' => 'Reed space', 'warp_consumption' => 'Warp consumption (lbs/m)', 'weft_consumption' => 'Weft consumption (lbs/m)',
                'total_yarn_weight_consumed' => 'Total yarn consumption (lbs)', 'warp_required_lbs' => 'Warp required (lbs)', 'weft_required_lbs' => 'Weft required (lbs)',
                'total_yarn_required' => 'Total yarn required (lbs)', 'warp_yarn_rate' => 'Warp yarn cost (per m)', 'weft_yarn_rate' => 'Weft yarn cost (per m)',
                'total_yarn_cost_per_meter' => 'Total yarn cost per meter', 'weaving_cost_per_meter' => 'Weaving rate per meter', 'sizing_rate_per_meter' => 'Sizing rate per meter',
                'weaving_per_meter' => 'Total weaving per meter', 'fabric_cost' => 'Fabric cost (per meter)', 'weaving_cost' => 'Weaving amount', 'gst_amount' => 'GST amount', 'net_amount' => 'Net amount'];
            $pairs = [];
            foreach ($labels as $k => $l) if (array_key_exists($k, $c)) $pairs[$l] = is_numeric($c[$k]) ? Ui::qty($c[$k], 4) : $c[$k];
            return ['title' => 'Calculated preview', 'sections' => [Ui::fields(null, $pairs)]];
        }

        $rows = []; $sub = 0;
        foreach ($v['items'] ?? [] as $l) {
            $q = (float) ($l['quantity'] ?? 0);
            if ($q <= 0 && (float) ($l['pack_qty'] ?? 0) > 0 && (float) ($l['qty_per_pack'] ?? 0) > 0) $q = (float) $l['pack_qty'] * (float) $l['qty_per_pack'];
            $amt = round($q * (float) ($l['rate'] ?? 0), 2); $sub += $amt;
            $name = !empty($l['product_id']) ? Product::whereKey($l['product_id'])->value('name') : trim(($l['pattern_code'] ?? '') . ' ' . ($l['design'] ?? ''));
            $rows[] = [$name ?: '—', Ui::qty($q, 3), Ui::money($l['rate'] ?? 0), Ui::money($amt)];
        }
        $gstAmt = round($sub * $rate / 100, 2);
        $broker = !empty($v['broker_id']) ? (float) ($v['broker_commission_amount'] ?? 0) : 0;
        return ['title' => 'Order totals', 'sections' => [
            Ui::table('Items', ['Item', ['label' => 'Qty', 'align' => 'right'], ['label' => 'Rate', 'align' => 'right'], ['label' => 'Amount', 'align' => 'right']], $rows),
            Ui::fields(null, ['Subtotal' => Ui::money($sub), 'GST (' . Ui::qty($rate) . '%)' => Ui::money($gstAmt), 'Broker commission' => $broker ? Ui::money($broker) : null,
                'Total' => Ui::money($sub + $gstAmt)]),
        ]];
    }
}
