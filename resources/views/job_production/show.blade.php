@extends('layouts.app')
@section('title', 'Production ' . $p->production_no)
@section('content')
@php
  $job = $p->job;
  $m = fn($v) => rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
  $cell = fn($v) => $v > 0.0005 ? number_format($v, 2) : '—';
  $yd = fn($v) => number_format((float) $v / 0.9144, 2);
  $open = $p->isOpen();
  $canCreate = $open && auth()->user()->can('production_orders.create');
  $canDelete = $open && auth()->user()->can('production_orders.delete');
  $canEdit = $open && auth()->user()->can('production_orders.edit');
  $reprocessHold = collect($summary)->sum('reprocess');
@endphp
<div class="row"><div class="col">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

  {{-- Header --}}
  <section class="card mb-3">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title mb-0">Production {{ $p->production_no }} <span class="badge bg-{{ $open ? 'primary' : 'secondary' }} ms-2">{{ $p->status }}</span></h2>
      <div class="d-flex gap-1">
        <a href="{{ route('job_production.closing', $p->id) }}" class="btn btn-sm btn-outline-primary">Closing report{{ $open ? '' : ' (closed)' }}</a>
        <a href="{{ route('job_production.index') }}" class="btn btn-default btn-sm">Back</a>
      </div>
    </header>
    <div class="card-body">
      <div class="row small mb-3">
        <div class="col-md-3"><strong>Job:</strong> <a href="{{ route('jobs.show', $job->id) }}">{{ $job->job_no }}</a></div>
        <div class="col-md-3"><strong>Customer:</strong> {{ $job->customer->name ?? '' }}</div>
        <div class="col-md-3"><strong>Customer PO:</strong> {{ $job->customer_po_number ?: '—' }}</div>
        <div class="col-md-3"><strong>Started:</strong> {{ $p->start_date?->format('d-M-Y') }}</div>
      </div>
      <div class="row">
        <div class="col-lg-7">
          <h6 class="text-uppercase small text-muted">Job lines</h6>
          <table class="table table-sm table-bordered small">
            <thead><tr><th>Collection</th><th>Design</th><th>Color</th><th class="text-end">Ordered (m)</th><th class="text-end">Ordered (yd)</th></tr></thead>
            <tbody>
            @foreach($job->items as $i)
              <tr><td>{{ $i->collection ?: '—' }}</td><td>{{ $i->design ?: '—' }}</td><td>{{ $i->color_scheme ?: '—' }}</td>
                <td class="text-end">{{ number_format($i->quantity, 2) }}</td><td class="text-end">{{ $yd($i->quantity) }}</td></tr>
            @endforeach
            </tbody>
          </table>
        </div>
        <div class="col-lg-5">
          <h6 class="text-uppercase small text-muted">Processing POs (lots)</h6>
          <table class="table table-sm table-bordered small">
            <thead><tr><th>PPO / Lot</th><th>Mill</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($orders as $o)
              <tr><td><a href="{{ route('purchase_orders.show', $o->id) }}">{{ $o->order_no }}</a></td><td>{{ $o->vendor->name ?? '' }}</td><td>{{ $o->status }}</td></tr>
            @empty
              <tr><td colspan="3" class="text-danger">No processing PO is linked to {{ $job->job_no }}. Choose this job on the processing PO so its fabric shows here.</td></tr>
            @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>

  {{-- Stage summary --}}
  <section class="card mb-3" id="stages">
    <header class="card-header"><h2 class="card-title">Where the fabric is (meters)</h2></header>
    <div class="card-body">
      <div class="table-responsive">
      <table class="table table-sm table-bordered">
        <thead><tr><th>Fabric</th><th>Lot</th><th class="text-end">Unopened</th><th class="text-end">Opened, awaiting QC</th>
          <th class="text-end">QC passed A</th><th class="text-end">QC passed B</th><th class="text-end">QC passed C</th>
          <th class="text-end">In remedy</th><th class="text-end">Reprocess hold</th><th class="text-end">At mill (reprocess)</th>
          <th class="text-end">Cut pieces</th><th class="text-end">Leftover</th><th class="text-end">1-up / 2-up</th><th class="text-end">Wastage</th><th class="text-end">Packed</th></tr></thead>
        <tbody>
        @forelse($summary as $s)
          <tr><td>{{ $s['product'] }}</td><td>{{ $s['lot_no'] }}</td>
            <td class="text-end">{{ $cell($s['fresh']) }}</td><td class="text-end">{{ $cell($s['opened']) }}</td>
            <td class="text-end">{{ $cell($s['qc_A']) }}</td><td class="text-end">{{ $cell($s['qc_B']) }}</td><td class="text-end">{{ $cell($s['qc_C']) }}</td>
            <td class="text-end">{{ $cell($s['remedy']) }}</td><td class="text-end">{{ $cell($s['reprocess']) }}</td><td class="text-end">{{ $cell($s['at_mill']) }}</td>
            <td class="text-end">{{ $cell($s['cut']) }}</td><td class="text-end">{{ $cell($s['leftover']) }}</td><td class="text-end">{{ $cell($s['remnant']) }}</td><td class="text-end">{{ $cell($s['wastage']) }}</td><td class="text-end">{{ $cell($s['packed']) }}</td></tr>
        @empty
          <tr><td colspan="15" class="text-muted">No fabric received for this job yet.</td></tr>
        @endforelse
        </tbody>
        @if(count($summary) > 1)
        <tfoot class="fw-bold"><tr><td colspan="2" class="text-end">Total</td>
          @foreach(['fresh', 'opened', 'qc_A', 'qc_B', 'qc_C', 'remedy', 'reprocess', 'at_mill', 'cut', 'leftover', 'remnant', 'wastage', 'packed'] as $c)<td class="text-end">{{ $cell(collect($summary)->sum($c)) }}</td>@endforeach
        </tr></tfoot>
        @endif
      </table>
      </div>
      @if($reprocessHold > 0.0005)
        <div class="alert alert-warning py-2 small mb-0">{{ number_format($reprocessHold, 2) }} m is on reprocess hold.
          @can('purchase_orders.create')Send it back to the mill (free of charge or billed) from
            <a href="{{ route('reprocess.create', ['lot_no' => collect($summary)->firstWhere('reprocess', '>', 0)['lot_no'] ?? null]) }}">Purchase → Reprocess</a>.@endcan
          When it comes back it is received again and appears here as unopened, for kanta and QC.</div>
      @endif
    </div>
  </section>

  {{-- Cutting program (plan) with progress --}}
  <section class="card mb-3" id="program">
    <header class="card-header d-flex justify-content-between align-items-center">
      <h2 class="card-title mb-0">Cutting program — PO {{ $job->customer_po_number ?: '—' }}</h2>
      @can('cutting_programs.index')<a href="{{ route('cutting_programs.index', ['po' => $job->customer_po_number]) }}" class="btn btn-sm btn-outline-secondary">Open in Cutting Program</a>@endcan
    </header>
    <div class="card-body">
      @if($progress->isEmpty())
        <div class="small text-muted">No cutting program lines for {{ $job->customer_po_number ? 'PO ' . $job->customer_po_number : 'this job (it has no customer PO number)' }} yet. Import the cutting program sheet.</div>
      @else
      <div class="table-responsive">
      <table class="table table-sm table-bordered small mb-0 text-nowrap">
        <thead><tr><th>Ship date</th><th>SKU</th><th>Design</th><th>Article</th><th class="text-end">Put-up</th><th class="text-end">Planned yd</th><th class="text-end">Planned units</th>
          <th class="text-end">± Allow.</th><th class="text-end">Cut units</th><th class="text-end">Cut yd</th><th class="text-end">Remaining yd</th><th class="text-end">%</th><th class="text-end">Packed yd</th><th>Consignee</th></tr></thead>
        <tbody>
        @foreach($progress as $g)
          @php $l = $g['line']; $done = $g['cut_yards'] >= $l->total_yards - 0.001; @endphp
          <tr class="{{ $done ? 'table-success' : '' }}"><td>{{ $l->planned_ship_date?->format('d-M-Y') }}</td><td>{{ $l->sku }}</td><td style="white-space:normal;min-width:160px">{{ $l->design }}</td><td>{{ $l->article }}</td>
            <td class="text-end">{{ $l->put_up_label }}</td><td class="text-end">{{ number_format($l->total_yards, 2) }}</td><td class="text-end">{{ $l->total_units !== null ? number_format($l->total_units) : '—' }}</td>
            <td class="text-end">{{ $l->allowance_pct !== null ? $m($l->allowance_pct) . '%' : '—' }}</td>
            <td class="text-end">{{ $g['cut_units'] ? $m($g['cut_units']) : '—' }}</td><td class="text-end">{{ $cell($g['cut_yards']) }}</td><td class="text-end">{{ $cell($g['remaining_yards']) }}</td>
            <td class="text-end">{{ $g['pct'] !== null ? number_format($g['pct'], 1) . '%' : '—' }}</td><td class="text-end">{{ $cell($packed[$l->id] ?? 0) }}</td><td>{{ $l->consignee ?: '—' }}</td></tr>
        @endforeach
        </tbody>
        <tfoot class="fw-bold"><tr><td colspan="5" class="text-end">Total</td><td class="text-end">{{ number_format($progress->sum(fn($g) => $g['line']->total_yards), 2) }}</td>
          <td class="text-end">{{ number_format($progress->sum(fn($g) => $g['line']->total_units)) }}</td><td></td><td class="text-end">{{ $m($progress->sum('cut_units')) }}</td>
          <td class="text-end">{{ number_format($progress->sum('cut_yards'), 2) }}</td><td class="text-end">{{ number_format($progress->sum('remaining_yards'), 2) }}</td><td></td>
          <td class="text-end">{{ number_format($packed->sum(), 2) }}</td><td></td></tr></tfoot>
      </table>
      </div>
      @endif
    </div>
  </section>

  {{-- Kanta --}}
  <section class="card mb-3" id="kanta">
    <header class="card-header"><h2 class="card-title">1. Kanta — open packs and measure</h2></header>
    <div class="card-body">
      @if($canCreate)
      <form method="POST" action="{{ route('job_production.kanta.store', $p->id) }}" class="row g-2 align-items-end mb-3">
        @csrf
        <div class="col-md-4"><label class="small">Unopened fabric <span class="text-danger">*</span></label>
          <select name="fabric" class="form-control form-control-sm" required>
            <option value="">Select lot</option>
            @foreach($unopened as $u)
              @php $key = "{$u['location_id']}|{$u['product_id']}|{$u['lot_no']}"; @endphp
              <option value="{{ $key }}" @selected(old('fabric') === $key)>{{ $u['product'] }} · lot {{ $u['lot_no'] }} · {{ $u['location'] }} — {{ number_format($u['qty'], 2) }} m</option>
            @endforeach
          </select></div>
        <div class="col-md-1"><label class="small">Quality <span class="text-danger">*</span></label>
          <select name="quality" class="form-control form-control-sm" required>
            @foreach(\App\Models\ProductionKanta::QUALITIES as $q)<option @selected(old('quality', 'A') === $q)>{{ $q }}</option>@endforeach
          </select></div>
        <div class="col-md-1"><label class="small">Packs</label><input type="number" min="0" name="packs" class="form-control form-control-sm" value="{{ old('packs') }}"></div>
        <div class="col-md-1"><label class="small">Rolls</label><input type="number" min="0" name="rolls" class="form-control form-control-sm" value="{{ old('rolls') }}"></div>
        <div class="col-md-2"><label class="small">Measured meters <span class="text-danger">*</span></label><input type="number" step="any" min="0" name="meters" class="form-control form-control-sm" value="{{ old('meters') }}" required></div>
        <div class="col-md-2"><label class="small">Date</label><input type="date" name="kanta_date" class="form-control form-control-sm" value="{{ old('kanta_date', date('Y-m-d')) }}" required></div>
        <div class="col-md-1"><button class="btn btn-primary btn-sm w-100">Save</button></div>
        <div class="col-12"><input name="remarks" class="form-control form-control-sm" placeholder="Remarks (optional)" value="{{ old('remarks') }}"></div>
        <div class="col-12 small text-muted">Open A first. Open B or C packs only when A falls short for the job. Unopened packs stay as they are.</div>
      </form>
      @endif
      <table class="table table-sm table-bordered small mb-0">
        <thead><tr><th>Kanta #</th><th>Date</th><th>Fabric</th><th>Lot</th><th>Warehouse</th><th>Quality</th><th class="text-end">Packs</th><th class="text-end">Rolls</th><th class="text-end">Meters</th><th>By</th><th></th></tr></thead>
        <tbody>
        @forelse($p->kantas as $k)
          <tr><td>{{ $k->kanta_no }}</td><td>{{ $k->kanta_date->format('d-M-Y') }}</td><td>{{ $k->product->name ?? '' }}</td><td>{{ $k->lot_no }}</td><td>{{ $k->location->name ?? '' }}</td>
            <td><span class="badge bg-dark">{{ $k->quality }}</span></td><td class="text-end">{{ $k->packs ?? '—' }}</td><td class="text-end">{{ $k->rolls ?? '—' }}</td>
            <td class="text-end">{{ number_format($k->meters, 2) }}</td><td>{{ $k->creator->name ?? '' }}</td>
            <td>@if($canDelete)<form method="POST" action="{{ route('job_production.kanta.destroy', [$p->id, $k->id]) }}" onsubmit="return confirm('Delete {{ $k->kanta_no }}? The fabric goes back to unopened.')">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0 text-danger">Delete</button></form>@endif</td></tr>
          @if($k->remarks)<tr><td></td><td colspan="10" class="text-muted">{{ $k->remarks }}</td></tr>@endif
        @empty
          <tr><td colspan="11" class="text-muted">No packs opened yet.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </section>

  {{-- QC --}}
  <section class="card mb-3" id="qc">
    <header class="card-header"><h2 class="card-title">2. QC — check opened fabric</h2></header>
    <div class="card-body">
      @if($canCreate)
      @php $req = '<span class="text-danger">*</span>'; @endphp
      <form method="POST" action="{{ route('job_production.qc.store', $p->id) }}" id="qcForm" class="mb-3">
        @csrf
        <div class="row g-2 align-items-end">
          <div class="col-md-5"><label class="small">Opened fabric {!! $req !!}</label>
            <select name="fabric" id="qcFabric" class="form-control form-control-sm" required>
              <option value="">Select</option>
              @foreach($opened as $o)
                @php $key = "{$o['location_id']}|{$o['product_id']}|{$o['lot_no']}|{$o['grade']}"; @endphp
                <option value="{{ $key }}" data-qty="{{ $o['qty'] }}" @selected(old('fabric') === $key)>{{ $o['product'] }} · lot {{ $o['lot_no'] }} · {{ $o['grade'] }} · {{ $o['location'] }} — {{ number_format($o['qty'], 2) }} m</option>
              @endforeach
            </select>
            @if($opened->isEmpty())<small class="text-muted">Nothing is waiting for QC. Open packs on the kanta first.</small>@endif</div>
          <div class="col-md-2"><label class="small">Meters checked {!! $req !!}</label><input type="number" step="any" min="0" name="qty_checked" id="qcChecked" class="form-control form-control-sm" value="{{ old('qty_checked') }}" required></div>
          <div class="col-md-2"><label class="small">Date</label><input type="date" name="qc_date" class="form-control form-control-sm" value="{{ old('qc_date', date('Y-m-d')) }}" required></div>
        </div>
        <div class="row g-2 mt-1">
          <div class="col-6 col-md-2"><label class="small">Rolls {!! $req !!}</label><input type="number" min="1" name="rolls" class="form-control form-control-sm" value="{{ old('rolls') }}" required></div>
          <div class="col-6 col-md-2"><label class="small">Width (inch) {!! $req !!}</label><input type="number" step="any" min="0" name="width_inch" class="form-control form-control-sm" value="{{ old('width_inch') }}" required></div>
          <div class="col-6 col-md-2"><label class="small">GSM</label><input type="number" step="any" min="0" name="gsm" class="form-control form-control-sm" value="{{ old('gsm') }}"></div>
          <div class="col-6 col-md-2"><label class="small">Gross kg</label><input type="number" step="any" min="0" name="gross_kg" class="form-control form-control-sm" value="{{ old('gross_kg') }}"></div>
        </div>
        <h6 class="mt-3 mb-1 text-uppercase small text-muted">Result (meters)</h6>
        <div class="row g-2 align-items-end">
          <div class="col-4 col-md-2"><label class="small">Passed A</label><input type="number" step="any" min="0" name="pass_a" class="form-control form-control-sm qc-out" value="{{ old('pass_a') }}"></div>
          <div class="col-4 col-md-2"><label class="small">Passed B</label><input type="number" step="any" min="0" name="pass_b" class="form-control form-control-sm qc-out" value="{{ old('pass_b') }}"></div>
          <div class="col-4 col-md-1"><label class="small">Passed C</label><input type="number" step="any" min="0" name="pass_c" class="form-control form-control-sm qc-out" value="{{ old('pass_c') }}"></div>
          <div class="col-6 col-md-2"><label class="small">Reprocess at mill</label><input type="number" step="any" min="0" name="reprocess_qty" class="form-control form-control-sm qc-out" value="{{ old('reprocess_qty') }}"></div>
          <div class="col-6 col-md-2"><label class="small">Remedy in-house</label><input type="number" step="any" min="0" name="remedy_qty" id="qcRemedy" class="form-control form-control-sm qc-out" value="{{ old('remedy_qty') }}"></div>
          <div class="col-md-3"><label class="small">Remedy type</label>
            <select name="remedy_type_id" id="qcRemedyType" class="form-control form-control-sm">
              <option value="">—</option>
              @foreach($remedyTypes as $id => $name)<option value="{{ $id }}" @selected(old('remedy_type_id') == $id)>{{ $name }}</option>@endforeach
            </select></div>
        </div>
        <div class="small fw-bold mt-1" id="qcSum"></div>
        <h6 class="mt-3 mb-1 text-uppercase small text-muted">Defects &amp; remarks</h6>
        <div class="d-flex flex-wrap gap-3 mb-2">
          @foreach($defects as $id => $name)
            <label class="small"><input type="checkbox" name="defects[]" value="{{ $id }}" @checked(in_array($id, (array) old('defects', [])))> {{ $name }}</label>
          @endforeach
        </div>
        <div class="row g-2"><div class="col-md-10"><input name="remarks" class="form-control form-control-sm" placeholder="Remarks (optional)" value="{{ old('remarks') }}"></div>
          <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">Save QC</button></div></div>
      </form>
      @endif
      <div class="table-responsive">
      <table class="table table-sm table-bordered small mb-0 text-nowrap">
        <thead><tr><th>QC #</th><th>Date</th><th>Fabric</th><th>Lot</th><th>Opened</th><th class="text-end">Checked</th><th class="text-end">Rolls</th><th class="text-end">Width"</th><th class="text-end">GSM</th>
          <th class="text-end">Pass A</th><th class="text-end">Pass B</th><th class="text-end">Pass C</th><th class="text-end">Reprocess</th><th class="text-end">Remedy</th><th>Defects</th><th></th></tr></thead>
        <tbody>
        @forelse($p->qcs as $q)
          <tr><td>{{ $q->qc_no }}</td><td>{{ $q->qc_date->format('d-M-Y') }}</td><td>{{ $q->product->name ?? '' }}</td><td>{{ $q->lot_no }}</td><td>{{ $q->quality }}</td>
            <td class="text-end">{{ number_format($q->qty_checked, 2) }}</td><td class="text-end">{{ $q->rolls ?? '—' }}</td><td class="text-end">{{ $q->width_inch !== null ? $m($q->width_inch) : '—' }}</td><td class="text-end">{{ $q->gsm !== null ? $m($q->gsm) : '—' }}</td>
            <td class="text-end">{{ $cell($q->pass_a) }}</td><td class="text-end">{{ $cell($q->pass_b) }}</td><td class="text-end">{{ $cell($q->pass_c) }}</td>
            <td class="text-end">{{ $cell($q->reprocess_qty) }}</td><td class="text-end">{{ $cell($q->remedy_qty) }}{{ $q->remedyType ? ' (' . $q->remedyType->name . ')' : '' }}</td>
            <td style="white-space:normal;min-width:180px">{{ $q->defect_names ?: '—' }}{{ $q->remarks ? ' — ' . $q->remarks : '' }}</td>
            <td>@if($canDelete)<form method="POST" action="{{ route('job_production.qc.destroy', [$p->id, $q->id]) }}" onsubmit="return confirm('Delete {{ $q->qc_no }}? The fabric goes back to awaiting QC.')">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0 text-danger">Delete</button></form>@endif</td></tr>
        @empty
          <tr><td colspan="16" class="text-muted">No QC yet.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </div>
  </section>

  {{-- Remedy --}}
  <section class="card mb-3" id="remedy">
    <header class="card-header"><h2 class="card-title">3. Remedy in-house</h2></header>
    <div class="card-body">
      <p class="small text-muted">Fabric QC sent for washing, touching, polishing… Move it On hold → In process → Done. When done, it goes back to QC.</p>
      <div class="table-responsive">
      <table class="table table-sm table-bordered small mb-0">
        <thead><tr><th>Remedy #</th><th>Remedy</th><th>Fabric</th><th>Lot</th><th>Quality</th><th class="text-end">Meters</th><th>Status</th><th>History</th><th style="min-width:280px"></th></tr></thead>
        <tbody>
        @forelse($p->remedies as $r)
          <tr>
            <td>{{ $r->remedy_no }}</td><td>{{ $r->remedyType->name ?? '' }}</td><td>{{ $r->product->name ?? '' }}</td><td>{{ $r->lot_no }}</td><td>{{ $r->quality }}</td>
            <td class="text-end">{{ number_format($r->quantity, 2) }}</td>
            <td><span class="badge bg-{{ $r->status_badge }}">{{ $r->status }}</span></td>
            <td class="small">@foreach($r->logs as $g)<div>{{ $g->created_at->format('d-M H:i') }} · {{ $g->to_status }}{{ $g->remarks ? ' — ' . $g->remarks : '' }} <span class="text-muted">({{ $g->user->name ?? '' }})</span></div>@endforeach</td>
            <td>
              @if($canEdit && !$r->isDone())
              <form method="POST" action="{{ route('job_production.remedy.status', [$p->id, $r->id]) }}" class="d-flex gap-1"
                    onsubmit="return this.status.value !== 'Done' || confirm('Mark {{ $r->remedy_no }} done? The fabric goes back to QC.')">
                @csrf
                <select name="status" class="form-control form-control-sm" style="max-width:120px">
                  @foreach(array_keys(\App\Models\ProductionRemedy::STATUSES) as $st)@if($st !== $r->status)<option>{{ $st }}</option>@endif @endforeach
                </select>
                <input name="remarks" class="form-control form-control-sm" placeholder="Remarks">
                <button class="btn btn-sm btn-outline-primary">Update</button>
              </form>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="9" class="text-muted">Nothing sent for remedy.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </div>
  </section>

  {{-- Cutting --}}
  <section class="card mb-3" id="cutting">
    <header class="card-header"><h2 class="card-title">4. Cutting <small class="text-muted">(yards)</small></h2></header>
    <div class="card-body">
      @if($canCreate)
        @if($progress->isEmpty())
          <div class="small text-muted mb-3">Import the cutting program for PO {{ $job->customer_po_number ?: '—' }} first — cutting is entered against its lines.</div>
        @else
        <form method="POST" action="{{ route('job_production.cutting.store', $p->id) }}" id="cutForm" class="mb-3">
          @csrf
          <div class="row g-2 align-items-end">
            <div class="col-md-5"><label class="small">Cutting program line <span class="text-danger">*</span></label>
              <select name="cutting_program_line_id" id="cutLine" class="form-control form-control-sm" required>
                <option value="">Select</option>
                @foreach($progress as $g)
                  @php $l = $g['line']; @endphp
                  <option value="{{ $l->id }}" data-ypu="{{ $l->put_up_yards }}" data-max="{{ $g['max_more_yards'] }}" @selected(old('cutting_program_line_id') == $l->id)>
                    {{ $l->sku }} · {{ $l->article }} {{ $l->put_up_label }}{{ $l->consignee ? ' · ' . $l->consignee : '' }} — {{ $m($g['cut_yards']) }} / {{ $m($l->total_yards) }} yd cut</option>
                @endforeach
              </select></div>
            <div class="col-md-4"><label class="small">QC-passed fabric <span class="text-danger">*</span></label>
              <select name="fabric" id="cutFabric" class="form-control form-control-sm" required>
                <option value="">Select</option>
                @foreach($cuttable as $c)
                  @php $key = "{$c['location_id']}|{$c['product_id']}|{$c['lot_no']}|{$c['grade']}"; @endphp
                  <option value="{{ $key }}" data-yd="{{ round($c['qty'] / 0.9144, 3) }}" @selected(old('fabric') === $key)>{{ $c['product'] }} · lot {{ $c['lot_no'] }} · {{ $c['grade'] }} — {{ $yd($c['qty']) }} yd</option>
                @endforeach
              </select>
              @if($cuttable->isEmpty())<small class="text-muted">No QC-passed fabric yet.</small>@endif</div>
            <div class="col-md-2"><label class="small">Date</label><input type="date" name="cutting_date" class="form-control form-control-sm" value="{{ old('cutting_date', date('Y-m-d')) }}" required></div>
          </div>
          <div class="row g-2 mt-1 align-items-end">
            <div class="col-6 col-md-2" id="unitsBox"><label class="small">Units cut <span class="text-danger">*</span></label><input type="number" step="any" min="0" name="units" id="cutUnits" class="form-control form-control-sm cut-in" value="{{ old('units') }}"></div>
            <div class="col-6 col-md-2 d-none" id="yardsBox"><label class="small">Yards cut <span class="text-danger">*</span></label><input type="number" step="any" min="0" name="cut_yards" id="cutYards" class="form-control form-control-sm cut-in" value="{{ old('cut_yards') }}"></div>
            @foreach($wastageCats as $w)
              <div class="col-6 col-md-1"><label class="small" title="{{ $w->range_label }}">{{ $w->name }}</label><input type="number" step="any" min="0" name="wastage[{{ $w->id }}]" class="form-control form-control-sm cut-in" value="{{ old('wastage.' . $w->id) }}"></div>
            @endforeach
            <div class="col-6 col-md-2"><label class="small">Leftover (yd)</label><input type="number" step="any" min="0" name="leftover_yards" class="form-control form-control-sm cut-in" value="{{ old('leftover_yards') }}"></div>
          </div>
          <div class="small fw-bold mt-2" id="cutSum"></div>
          <div class="row g-2 mt-1"><div class="col-md-10"><input name="remarks" class="form-control form-control-sm" placeholder="Remarks (optional)" value="{{ old('remarks') }}"></div>
            <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">Save Cutting</button></div></div>
          <div class="small text-muted mt-1">Fabric used = cut + wastage + leftover. Leftover stays in stock under the same design; usable pieces (1-up / 2-up) are kept as remnants.</div>
        </form>
        @endif
      @endif
      <div class="table-responsive">
      <table class="table table-sm table-bordered small mb-0 text-nowrap">
        <thead><tr><th>Cutting #</th><th>Date</th><th>SKU</th><th>Put-up</th><th>Fabric</th><th>Lot</th><th>Grade</th><th class="text-end">Units</th><th class="text-end">Cut yd</th>
          <th>Wastage (yd)</th><th class="text-end">Leftover yd</th><th class="text-end">Fabric used yd</th><th>By</th><th></th></tr></thead>
        <tbody>
        @forelse($p->cuttings as $c)
          <tr><td>{{ $c->cutting_no }}</td><td>{{ $c->cutting_date->format('d-M-Y') }}</td><td>{{ $c->programLine->sku ?? '—' }}</td><td>{{ $c->programLine?->put_up_label ?? '—' }}</td>
            <td>{{ $c->product->name ?? '' }}</td><td>{{ $c->lot_no }}</td><td>{{ $c->grade }}</td>
            <td class="text-end">{{ $c->units !== null ? $m($c->units) : '—' }}</td><td class="text-end">{{ number_format($c->cut_yards, 2) }}</td>
            <td style="white-space:normal">{{ $c->wastages->map(fn($w) => $w->category_name . ' ' . $m($w->yards))->implode(', ') ?: '—' }}</td>
            <td class="text-end">{{ $cell($c->leftover_yards) }}</td><td class="text-end">{{ number_format($c->taken_yards, 2) }} <span class="text-muted">({{ number_format($c->taken_meters, 2) }} m)</span></td>
            <td>{{ $c->creator->name ?? '' }}</td>
            <td>@if($canDelete)<form method="POST" action="{{ route('job_production.cutting.destroy', [$p->id, $c->id]) }}" onsubmit="return confirm('Delete {{ $c->cutting_no }}? The fabric goes back to QC passed.')">@csrf @method('DELETE')<button class="btn btn-link btn-sm p-0 text-danger">Delete</button></form>@endif</td></tr>
        @empty
          <tr><td colspan="14" class="text-muted">No cutting yet.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
    </div>
  </section>

  {{-- Packing lists --}}
  <section class="card mb-3" id="packing">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title mb-0">5. Packing list &amp; dispatch sheet</h2>
      @if($canCreate && $progress->isNotEmpty())
      <div class="d-flex gap-1">
        <a href="{{ route('job_production.packing.create', [$p->id, 'layout' => 'bolting']) }}" class="btn btn-sm btn-primary">New Bolting list</a>
        <a href="{{ route('job_production.packing.create', [$p->id, 'layout' => 'rolling']) }}" class="btn btn-sm btn-outline-primary">New Rolling list</a>
      </div>
      @endif
    </header>
    <div class="card-body">
      <table class="table table-sm table-bordered small mb-0 text-nowrap">
        <thead><tr><th>Packing list #</th><th>Date</th><th>Layout</th><th>Ship to</th><th class="text-end">Cartons / rolls</th><th class="text-end">Bolts</th><th class="text-end">Yards</th><th>Status</th><th>Dispatch</th><th>Invoice</th><th></th></tr></thead>
        <tbody>
        @forelse($p->packingLists as $pk)
          <tr><td><a href="{{ route('job_production.packing.show', [$p->id, $pk->id]) }}">{{ $pk->packing_no }}</a></td><td>{{ $pk->packing_date->format('d-M-Y') }}</td>
            <td>{{ \App\Models\PackingList::LAYOUTS[$pk->layout] }}</td><td>{{ $pk->ship_to ?: '—' }}</td><td class="text-end">{{ $pk->total_packages }}</td>
            <td class="text-end">{{ $pk->isBolting() ? $m($pk->total_bolts) : '—' }}</td><td class="text-end">{{ number_format($pk->total_yards, 2) }}</td>
            <td><span class="badge bg-{{ $pk->isDraft() ? 'warning text-dark' : 'success' }}">{{ $pk->status }}</span></td>
            @php $gp = $pk->isDraft() ? null : $pk->dispatches->firstWhere('status', '!=', \App\Models\StockMovement::REJECTED); @endphp
            <td>@if($gp)<a href="{{ route('stock_movements.show', $gp->id) }}">{{ $gp->movement_no }}</a>
                <span class="badge bg-{{ $gp->status === \App\Models\StockMovement::RECEIVED ? 'success' : 'warning text-dark' }}">{{ $gp->status_label }}</span>@else — @endif</td>
            <td>@if($pk->invoice)<a href="{{ route('customer_invoices.show', $pk->invoice->id) }}">{{ $pk->invoice->invoice_no }}</a>@else — @endif</td>
            <td><a href="{{ route('job_production.packing.print', [$p->id, $pk->id]) }}" target="_blank">Print</a></td></tr>
        @empty
          <tr><td colspan="11" class="text-muted">No packing lists yet.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </section>

  {{-- Dispatch & commercial invoice --}}
  @php
    $toInvoice = app(\App\Services\CommercialInvoiceService::class)->invoiceable($p);
    $invoices = $p->packingLists->pluck('invoice')->filter()->unique('id');
  @endphp
  <section class="card mb-3" id="invoice">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title mb-0">6. Dispatch &amp; commercial invoice</h2>
      @can('company_settings.edit')<a href="{{ route('customer_invoices.settings') }}" class="btn btn-sm btn-outline-secondary">Invoice settings</a>@endcan
    </header>
    <div class="card-body small">
      <p class="text-muted mb-2">Dispatch each final packing list from its page (gate pass → approval → gate). Once delivered, bill one or more lists on a commercial invoice.</p>
      @if($toInvoice->isNotEmpty())
        @can('customer_invoices.create')
        <form method="GET" action="{{ route('job_production.invoice.create', $p->id) }}" class="mb-3">
          <div class="fw-bold mb-1">Delivered, not invoiced</div>
          @foreach($toInvoice as $pk)
            <label class="me-3"><input type="checkbox" name="lists[]" value="{{ $pk->id }}" checked> {{ $pk->packing_no }}
              <span class="text-muted">({{ $pk->total_packages }} {{ strtolower($pk->package_label) }}, {{ number_format($pk->total_yards, 2) }} yd)</span></label>
          @endforeach
          <button class="btn btn-sm btn-primary ms-2">Make commercial invoice</button>
        </form>
        @endcan
      @endif
      <table class="table table-sm table-bordered mb-0 text-nowrap">
        <thead><tr><th>Invoice #</th><th>Date</th><th>Packing lists</th><th class="text-end">Packages</th><th class="text-end">Amount</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse($invoices as $inv)
          <tr><td><a href="{{ route('customer_invoices.show', $inv->id) }}">{{ $inv->invoice_no }}</a></td><td>{{ $inv->invoice_date->format('d-M-Y') }}</td>
            <td>{{ $p->packingLists->where('customer_invoice_id', $inv->id)->pluck('packing_no')->implode(', ') }}</td>
            <td class="text-end">{{ $inv->total_packages }}</td><td class="text-end">{{ $inv->currency }} {{ number_format($inv->total, 2) }}</td>
            <td><span class="badge bg-{{ $inv->status_badge }}">{{ $inv->status_label }}</span></td>
            <td><a href="{{ route('customer_invoices.print', $inv->id) }}" target="_blank">Print</a></td></tr>
        @empty
          <tr><td colspan="7" class="text-muted">No commercial invoices yet.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </section>

  @include('production_expenses._section', ['p' => $p, 'expenses' => $expenses, 'opt' => $expenseOptions])

  <div class="small text-muted mb-4">Next: commercial invoice and the job closing report.</div>
</div></div>
@endsection

@push('scripts')
<script>
(function () {
  const n = v => parseFloat(v) || 0, f = document.getElementById('qcForm');
  if (!f) return;
  const fab = document.getElementById('qcFabric'), chk = document.getElementById('qcChecked'), sum = document.getElementById('qcSum');
  function refresh() {
    let s = 0; f.querySelectorAll('.qc-out').forEach(i => s += n(i.value));
    const c = n(chk.value), ok = c > 0 && Math.abs(s - c) < 0.001;
    sum.textContent = c ? `Result ${s.toFixed(2)} / ${c.toFixed(2)} m checked` + (ok ? ' ✓' : ' — must match') : '';
    sum.className = 'small fw-bold mt-1 ' + (ok ? 'text-success' : 'text-danger');
    document.getElementById('qcRemedyType').required = n(document.getElementById('qcRemedy').value) > 0;
  }
  fab.addEventListener('change', () => { const o = fab.selectedOptions[0]; if (o && o.dataset.qty && !chk.value) chk.value = o.dataset.qty; refresh(); });
  f.addEventListener('input', refresh);
  f.addEventListener('submit', e => {
    let s = 0; f.querySelectorAll('.qc-out').forEach(i => s += n(i.value));
    if (Math.abs(s - n(chk.value)) > 0.001) { e.preventDefault(); refresh(); sum.scrollIntoView({ block: 'center' }); }
  });
  refresh();
})();
(function () {
  const f = document.getElementById('cutForm');
  if (!f) return;
  const n = v => parseFloat(v) || 0, line = document.getElementById('cutLine'), fab = document.getElementById('cutFabric'), sum = document.getElementById('cutSum');
  function refresh() {
    const o = line.selectedOptions[0], ypu = n(o && o.dataset.ypu), max = n(o && o.dataset.max);
    document.getElementById('unitsBox').classList.toggle('d-none', !!o && !!o.value && !ypu);
    document.getElementById('yardsBox').classList.toggle('d-none', !(o && o.value && !ypu));
    document.getElementById('cutUnits').required = !!ypu; document.getElementById('cutYards').required = !!(o && o.value && !ypu);
    const cut = ypu ? n(document.getElementById('cutUnits').value) * ypu : n(document.getElementById('cutYards').value);
    let other = 0; f.querySelectorAll('.cut-in').forEach(i => { if (i.id !== 'cutUnits' && i.id !== 'cutYards') other += n(i.value); });
    const used = cut + other, fo = fab.selectedOptions[0], have = n(fo && fo.dataset.yd);
    if (!o || !o.value) { sum.textContent = ''; return; }
    const msgs = [`Cut ${cut.toFixed(2)} yd` + (ypu ? ` (${n(document.getElementById('cutUnits').value)} × ${ypu} yd)` : ''),
                  `fabric used ${used.toFixed(2)} yd (${(used * 0.9144).toFixed(2)} m)` + (fo && fo.value ? ` of ${have.toFixed(2)} yd` : '')];
    let bad = '';
    if (cut > max + 0.001) bad = ` — more than the ${max.toFixed(2)} yd still allowed on this line`;
    else if (fo && fo.value && used > have + 0.001) bad = ' — more than the fabric available';
    sum.textContent = msgs.join(' · ') + bad;
    sum.className = 'small fw-bold mt-2 ' + (bad ? 'text-danger' : 'text-success');
  }
  f.addEventListener('input', refresh); line.addEventListener('change', refresh); fab.addEventListener('change', refresh);
  refresh();
})();
</script>
@endpush
