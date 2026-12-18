@extends('layouts.app')
@section('title', 'Gate Out')
@section('content')
<div class="row"><div class="col">
  <section class="card mb-3">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <header class="card-header"><h2 class="card-title">Gate Out — Passes Waiting to Leave</h2></header>
    <div class="card-body">
      @forelse($waiting as $m)
        <div class="border rounded p-2 mb-2 d-flex flex-wrap gap-2 justify-content-between align-items-center">
          <div>
            <strong>{{ $m->movement_no }}</strong> · {{ $m->fromLocation->name ?? '' }} → {{ $m->toLocation->name ?? '' }}
            <div class="small text-muted">{{ $m->items->map(fn($i) => ($i->product->name ?? '') . ' ' . rtrim(rtrim(number_format($i->quantity, 3), '0'), '.'))->implode(' · ') }} · approved {{ $m->approved_at?->format('d-M H:i') }}</div>
          </div>
          <a href="{{ route('stock_movements.show', $m->id) }}#gateOut" class="btn btn-primary btn-sm">Check &amp; Let Out</a>
        </div>
      @empty
        <p class="text-muted mb-0">No gate passes waiting.</p>
      @endforelse
    </div>
  </section>
  <section class="card mb-3">
    <header class="card-header"><h2 class="card-title" style="font-size:15px">Yarn Issuance — Yarn Leaving for the Weaver</h2></header>
    <div class="card-body">
      <p class="small text-muted">Yarn issued against a Weaving PO leaves our warehouse on its issuance — check the bags and let it out. Greige issued at a processing mill is already at the mill, so it does not come to the gate.</p>
      @forelse($yarnWaiting as $i)
        <form action="{{ route('issuances.gate_out', $i->id) }}" method="POST" class="border rounded p-2 mb-2" onsubmit="return confirm('Let {{ $i->issue_no }} out through the gate?')">
          @csrf
          <div class="d-flex flex-wrap justify-content-between gap-2">
            <div>
              <a href="{{ route('issuances.show', $i->id) }}"><strong>{{ $i->issue_no }}</strong></a> · {{ $i->sourceLocation->name ?? '' }} → {{ $i->purchaseOrder->vendor->name ?? 'weaver' }} ({{ $i->purchaseOrder->order_no ?? '' }})
              <div class="small text-muted">{{ $i->items->map(fn($x) => ($x->product->name ?? '') . ' ' . rtrim(rtrim(number_format($x->quantity, 3), '0'), '.') . ($x->bags ? ' · ' . rtrim(rtrim(number_format($x->bags, 2), '0'), '.') . ' bags' : ''))->implode(' · ') }} · issued {{ $i->created_at?->format('d-M H:i') }}</div>
            </div>
            <a href="{{ route('issuances.print', $i->id) }}" target="_blank" class="btn btn-outline-success btn-sm align-self-start">Gate Pass</a>
          </div>
          <div class="row g-2 mt-1">
            <div class="col-md-2"><input name="vehicle_no" class="form-control form-control-sm" placeholder="Vehicle no" value="{{ $i->vehicle_no }}"></div>
            <div class="col-md-2"><input name="driver_name" class="form-control form-control-sm" placeholder="Driver" value="{{ $i->driver_name }}"></div>
            <div class="col-md-2"><input name="driver_contact" class="form-control form-control-sm" placeholder="Driver contact" value="{{ $i->driver_contact }}"></div>
            <div class="col-md-4"><input name="gate_remarks" class="form-control form-control-sm" placeholder="Gate remarks (optional)"></div>
            <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">Check &amp; Let Out</button></div>
          </div>
        </form>
      @empty
        <p class="text-muted mb-0">No yarn waiting at the gate.</p>
      @endforelse
    </div>
  </section>
  <section class="card">
    <header class="card-header"><h2 class="card-title" style="font-size:15px">Left Today</h2></header>
    <div class="card-body">
      @foreach($today as $m)
        <div class="small mb-1"><a href="{{ route('stock_movements.show', $m->id) }}">{{ $m->movement_no }}</a> · {{ $m->fromLocation->name ?? '' }} → {{ $m->toLocation->name ?? '' }} · {{ $m->dispatched_at?->format('H:i') }} · {{ $m->vehicle_no ?? 'no vehicle #' }} · by {{ $m->dispatcher->name ?? '' }}</div>
      @endforeach
      @foreach($yarnToday as $i)
        <div class="small mb-1"><a href="{{ route('issuances.show', $i->id) }}">{{ $i->issue_no }}</a> (yarn) · {{ $i->sourceLocation->name ?? '' }} → {{ $i->purchaseOrder->vendor->name ?? '' }} · {{ $i->gate_out_at?->format('H:i') }} · {{ $i->vehicle_no ?? 'no vehicle #' }}{{ $i->gateOutUser ? ' · by ' . $i->gateOutUser->name : ' · issued before the gate check' }}</div>
      @endforeach
      @if($today->isEmpty() && $yarnToday->isEmpty())
        <p class="text-muted mb-0">Nothing has left today.</p>
      @endif
    </div>
  </section>
</div></div>
@endsection
