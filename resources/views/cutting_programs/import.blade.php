@extends('layouts.app')
@section('title', 'Import Cutting Program')
@section('content')
<div class="row"><div class="col-lg-9">
  <section class="card mb-3">
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <header class="card-header"><h2 class="card-title">Import Cutting Program</h2></header>
    <form method="POST" action="{{ route('cutting_programs.preview') }}" enctype="multipart/form-data">
      @csrf
      <div class="card-body">
        <p class="small text-muted mb-2">Upload the cutting program Excel sheet. The <strong>"Cutting Program"</strong> tab is read (or the first sheet with these headings, in any order):</p>
        <p class="small"><code>Planned Ship Date · Customer · Direct/Drop Ship · Consignee · PO · SKU · Design · Width · Quality · Article · Put-Up · Total Yards · Total Units · +/- Allowance · TP Allowed · Bolt/Tube Size · BellyBand</code></p>
        <p class="small text-muted">You see a preview first — nothing is saved until you confirm. Importing an updated sheet updates the same lines; lines that are no longer in the sheet are kept and marked.</p>
        <input type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
      </div>
      <footer class="card-footer text-end">
        <a href="{{ route('cutting_programs.index') }}" class="btn btn-default">Cancel</a>
        <button class="btn btn-primary">Preview</button>
      </footer>
    </form>
  </section>
  @if($imports->isNotEmpty())
  <section class="card">
    <header class="card-header"><h2 class="card-title">Recent imports</h2></header>
    <div class="card-body">
      <table class="table table-sm table-bordered small mb-0">
        <thead><tr><th>When</th><th>File</th><th class="text-end">Lines</th><th class="text-end">New</th><th class="text-end">Changed</th><th class="text-end">Unchanged</th><th class="text-end">Not in sheet</th><th>By</th></tr></thead>
        <tbody>
        @foreach($imports as $i)
          <tr><td>{{ $i->created_at->format('d-M-Y H:i') }}</td><td>{{ $i->file_name }}</td><td class="text-end">{{ $i->rows_total }}</td><td class="text-end">{{ $i->added }}</td>
            <td class="text-end">{{ $i->updated }}</td><td class="text-end">{{ $i->unchanged }}</td><td class="text-end">{{ $i->not_in_sheet }}</td><td>{{ $i->user->name ?? '' }}</td></tr>
        @endforeach
        </tbody>
      </table>
    </div>
  </section>
  @endif
</div></div>
@endsection
