@extends('layouts.app')
@section('title', 'Sale Invoice')
@section('content')
<div class="row"><div class="col">
  @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
  <section class="card mb-3">
    <header class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
      <h2 class="card-title mb-0">Sale Invoice <small class="text-muted">delivered packing lists waiting to be invoiced</small></h2>
      <div class="d-flex gap-1">
        @can('company_settings.edit')<a href="{{ route('customer_invoices.settings') }}" class="btn btn-sm btn-outline-secondary">Invoice settings</a>@endcan
        <a href="{{ route('customer_invoices.index') }}" class="btn btn-sm btn-default">All invoices</a>
      </div>
    </header>
    <div class="card-body small">
      <p class="text-muted">Tick the packing lists going on one invoice (one customer PO per invoice) and click <strong>Make invoice</strong>. The invoice prints in the commercial invoice format.</p>
      @forelse($groups as $g)
        @php $p = $g['p']; @endphp
        <form method="GET" action="{{ route('job_production.invoice.create', $p->id) }}" class="border rounded p-2 mb-2">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
            <div><strong>{{ $p->job->customer->name ?? '' }}</strong> · PO <strong>{{ $p->job->customer_po_number }}</strong>
              · <a href="{{ route('job_production.show', $p->id) }}#invoice">{{ $p->production_no }}</a></div>
            <button class="btn btn-sm btn-primary">Make invoice</button>
          </div>
          <table class="table table-sm table-bordered mb-0">
            <thead><tr><th style="width:30px"></th><th>Packing list</th><th>Date</th><th>Layout</th><th>Ship to</th><th class="text-end">Packages</th><th class="text-end">Yards</th><th>Gate pass</th></tr></thead>
            <tbody>
            @foreach($g['lists'] as $pl)
              @php $gp = $pl->activeDispatch(); @endphp
              <tr><td><input type="checkbox" name="lists[]" value="{{ $pl->id }}" checked></td>
                <td><a href="{{ route('job_production.packing.show', [$p->id, $pl->id]) }}">{{ $pl->packing_no }}</a></td><td>{{ $pl->packing_date->format('d-M-Y') }}</td>
                <td>{{ \App\Models\PackingList::LAYOUTS[$pl->layout] }}</td><td>{{ $pl->ship_to ?: '—' }}</td>
                <td class="text-end">{{ $pl->total_packages }} {{ strtolower($pl->package_label) }}</td><td class="text-end">{{ number_format($pl->total_yards, 2) }}</td>
                <td>{{ $gp->movement_no ?? '' }}</td></tr>
            @endforeach
            </tbody>
          </table>
        </form>
      @empty
        <p class="text-muted mb-0">Nothing waiting. A packing list can be invoiced once it is final and its dispatch gate pass has left the gate.</p>
      @endforelse
      @if($atGate->isNotEmpty())
        <div class="mt-3 text-muted"><strong>Not yet delivered</strong> (invoice after the gate):
          @foreach($atGate as $pl)<a href="{{ route('job_production.packing.show', [$pl->job_production_id, $pl->id]) }}" class="ms-2">{{ $pl->packing_no }}</a>
            <span>({{ $pl->dispatch_state === 'pending' ? 'on gate pass' : 'not dispatched' }})</span>@endforeach
        </div>
      @endif
    </div>
  </section>
</div></div>
@endsection
