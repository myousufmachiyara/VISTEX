@extends('layouts.app')
@section('title', 'Invoice Settings')
@section('content')
<div class="row"><div class="col-lg-9">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
  <form method="POST" action="{{ route('customer_invoices.settings.save') }}">
  @csrf @method('PUT')
  <section class="card mb-3">
    <header class="card-header"><h2 class="card-title">Invoice settings <small class="text-muted">printed on the commercial invoice</small></h2></header>
    <div class="card-body">
      @foreach(\App\Models\CompanySetting::FIELDS as $group => $fields)
        <div class="fw-bold small text-uppercase text-muted {{ $loop->first ? '' : 'mt-3' }} mb-1">{{ $group }}</div>
        <div class="row g-2">
          @foreach($fields as $key => $label)
            <div class="{{ in_array($key, ['company_address', 'bank_address']) ? 'col-md-8' : 'col-md-4' }}">
              <label class="form-label">{{ $label }}</label>
              <input name="{{ $key }}" class="form-control form-control-sm" value="{{ old($key, $values[$key] ?? '') }}" maxlength="500">
            </div>
          @endforeach
        </div>
      @endforeach
    </div>
    <footer class="card-footer text-end"><button class="btn btn-primary">Save</button></footer>
  </section>
  </form>
</div></div>
@endsection
