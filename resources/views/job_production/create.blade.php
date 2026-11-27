@extends('layouts.app')
@section('title', 'Start Production')
@section('content')
<div class="row"><div class="col-lg-8">
  <form method="POST" action="{{ route('job_production.store') }}">
  @csrf
  <section class="card">
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <header class="card-header"><h2 class="card-title">Start Production</h2></header>
    <div class="card-body">
      <p class="text-muted small">One production order per customer job. Its fabric is the processed fabric received on the job's processing POs.</p>
      <div class="row">
        <div class="col-md-8 mb-3"><label>Customer Job <span class="text-danger">*</span></label>
          <select name="job_id" class="form-control select2-js" required>
            <option value="">Select an approved job</option>
            @foreach($jobs as $j)
              <option value="{{ $j->id }}" @selected(old('job_id', $preselect) == $j->id)>{{ $j->job_no }} — {{ $j->customer->name ?? '' }}{{ $j->customer_po_number ? ' — PO ' . $j->customer_po_number : '' }}</option>
            @endforeach
          </select>
          @if($jobs->isEmpty())<small class="text-muted">Every approved job already has a production order.</small>@endif
        </div>
        <div class="col-md-4 mb-3"><label>Start Date</label><input type="date" name="start_date" class="form-control" value="{{ old('start_date', date('Y-m-d')) }}" required></div>
        <div class="col-12 mb-3"><label>Remarks</label><textarea name="remarks" class="form-control" rows="2">{{ old('remarks') }}</textarea></div>
      </div>
    </div>
    <footer class="card-footer text-end">
      <a href="{{ route('job_production.index') }}" class="btn btn-default">Cancel</a>
      <button class="btn btn-primary">Start Production</button>
    </footer>
  </section>
  </form>
</div></div>
@endsection
