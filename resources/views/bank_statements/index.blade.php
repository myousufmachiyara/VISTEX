@extends('layouts.app')
@section('title', 'Bank Statement Imports')
@section('content')
<div class="row"><div class="col">
  <section class="card">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    <header class="card-header d-flex justify-content-between align-items-center">
      <h2 class="card-title">Bank Statement Imports</h2>
      <a href="{{ route('bank_statements.create') }}" class="btn btn-primary"><i class="fa fa-file-import"></i> Import Bank Statement</a>
    </header>
    <div class="card-body">
      <table class="table table-sm table-bordered table-striped">
        <thead class="table-light"><tr><th>Import #</th><th>Bank account</th><th>File</th><th>Period</th><th class="text-end">Lines posted</th><th class="text-end">Money in</th><th class="text-end">Money out</th><th>By</th><th>On</th></tr></thead>
        <tbody>
        @forelse($imports as $s)
          <tr>
            <td><a href="{{ route('bank_statements.show', $s->id) }}">{{ $s->import_no }}</a></td><td>{{ $s->bankAccount->name ?? '' }}</td><td class="small">{{ $s->file_name }}</td>
            <td>{{ $s->from_date?->format('d-M-Y') }} – {{ $s->to_date?->format('d-M-Y') }}</td>
            <td class="text-end">{{ $s->posted_count }}{{ $s->lines_count > $s->posted_count ? ' / ' . $s->lines_count : '' }}</td>
            <td class="text-end text-success">{{ number_format($s->total_in, 2) }}</td><td class="text-end text-danger">{{ number_format($s->total_out, 2) }}</td>
            <td class="small">{{ $s->creator->name ?? '' }}</td><td class="small">{{ $s->created_at?->format('d-M-Y H:i') }}</td>
          </tr>
        @empty
          <tr><td colspan="9" class="text-muted">No statements imported yet.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </section>
</div></div>
@endsection
