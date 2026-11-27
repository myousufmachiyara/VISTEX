@extends('layouts.app')
@section('title', 'Production Masters')
@section('content')
@php $isWaste = $type === 'wastage'; $num = fn($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.'); @endphp
<div class="row"><div class="col">
  <section class="card">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <header class="card-header"><h2 class="card-title">Production Masters</h2></header>
    <div class="card-body">
      <ul class="nav nav-tabs mb-3">
        @foreach($types as $key => $t)
          <li class="nav-item"><a class="nav-link {{ $key === $type ? 'active' : '' }}" href="{{ route('production_masters.index', ['type' => $key]) }}">{{ $t['label'] }}</a></li>
        @endforeach
      </ul>
      <p class="text-muted small">{{ $types[$type]['help'] }}</p>

      @can('production_masters.create')
      <form method="POST" action="{{ route('production_masters.store') }}" class="row g-2 align-items-end mb-4">
        @csrf <input type="hidden" name="type" value="{{ $type }}">
        <div class="col-md-3"><label class="small">Name <span class="text-danger">*</span></label><input name="name" class="form-control form-control-sm" maxlength="100" required value="{{ old('name') }}"></div>
        <div class="col-md-2"><label class="small">Code</label><input name="code" class="form-control form-control-sm" maxlength="30" value="{{ old('code') }}"></div>
        @if($isWaste)
          <div class="col-md-2"><label class="small">From (yd)</label><input type="number" step="any" min="0" name="min_length" class="form-control form-control-sm" value="{{ old('min_length') }}"></div>
          <div class="col-md-2"><label class="small">To (yd) <small class="text-muted">blank = no limit</small></label><input type="number" step="any" min="0" name="max_length" class="form-control form-control-sm" value="{{ old('max_length') }}"></div>
          <div class="col-md-1"><label class="small d-block">Waste</label><input type="checkbox" name="is_waste" value="1" checked></div>
        @endif
        <div class="col-md-1"><label class="small">Order</label><input type="number" min="0" name="sort" class="form-control form-control-sm" value="{{ old('sort', $rows->max('sort') + 1) }}"></div>
        <div class="col-md-1"><button class="btn btn-primary btn-sm w-100">Add</button></div>
      </form>
      @endcan

      <table class="table table-bordered table-striped table-sm">
        <thead><tr><th style="width:60px">Order</th><th>Name</th><th>Code</th>@if($isWaste)<th>Size range</th><th>Type</th>@endif<th>Status</th><th style="width:140px"></th></tr></thead>
        <tbody>
        @forelse($rows as $r)
          <tr>
            <td>{{ $r->sort }}</td><td>{{ $r->name }}</td><td>{{ $r->code ?: '—' }}</td>
            @if($isWaste)<td>{{ $r->range_label }}</td><td>{{ $r->is_waste ? 'Waste' : 'Usable piece' }}</td>@endif
            <td><span class="badge bg-{{ $r->is_active ? 'success' : 'secondary' }}">{{ $r->is_active ? 'Active' : 'Inactive' }}</span></td>
            <td class="text-nowrap">
              @can('production_masters.edit')<a href="javascript:void(0)" class="text-primary me-2" onclick="document.getElementById('edit-{{ $r->id }}').classList.toggle('d-none')">Edit</a>@endcan
              @can('production_masters.delete')
              <form action="{{ route('production_masters.destroy', $r->id) }}" method="POST" class="d-inline">@csrf @method('DELETE')
                <button class="btn btn-link p-0 text-danger" onclick="return confirm('Delete {{ addslashes($r->name) }}?')">Delete</button></form>
              @endcan
            </td>
          </tr>
          @can('production_masters.edit')
          <tr id="edit-{{ $r->id }}" class="d-none"><td colspan="{{ $isWaste ? 7 : 5 }}">
            <form method="POST" action="{{ route('production_masters.update', $r->id) }}" class="row g-2 align-items-end">
              @csrf @method('PUT')
              <div class="col-md-3"><label class="small">Name</label><input name="name" class="form-control form-control-sm" maxlength="100" required value="{{ $r->name }}"></div>
              <div class="col-md-2"><label class="small">Code</label><input name="code" class="form-control form-control-sm" maxlength="30" value="{{ $r->code }}"></div>
              @if($isWaste)
                <div class="col-md-2"><label class="small">From (yd)</label><input type="number" step="any" min="0" name="min_length" class="form-control form-control-sm" value="{{ $num($r->min_length) }}"></div>
                <div class="col-md-2"><label class="small">To (yd)</label><input type="number" step="any" min="0" name="max_length" class="form-control form-control-sm" value="{{ $num($r->max_length) }}"></div>
                <div class="col-md-1"><label class="small d-block">Waste</label><input type="hidden" name="is_waste" value="0"><input type="checkbox" name="is_waste" value="1" @checked($r->is_waste)></div>
              @endif
              <div class="col-md-1"><label class="small">Order</label><input type="number" min="0" name="sort" class="form-control form-control-sm" value="{{ $r->sort }}"></div>
              <div class="col-md-1"><label class="small d-block">Active</label><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($r->is_active)></div>
              <div class="col-md-1"><button class="btn btn-success btn-sm w-100">Save</button></div>
            </form>
          </td></tr>
          @endcan
        @empty
          <tr><td colspan="{{ $isWaste ? 7 : 5 }}" class="text-muted">Nothing added yet.</td></tr>
        @endforelse
        </tbody>
      </table>
    </div>
  </section>
</div></div>
@endsection
