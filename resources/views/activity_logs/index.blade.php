@extends('layouts.app')
@section('title', 'Activity Log')
@section('content')
@php
  $nice = fn($k) => ucwords(str_replace(['_id', '_'], ['', ' '], $k));
  $val = fn($v) => $v === null || $v === '' ? '—' : (is_array($v) ? json_encode($v) : \Illuminate\Support\Str::limit((string) $v, 60));
@endphp
<div class="row"><div class="col">
  <section class="card">
    <header class="card-header"><h2 class="card-title">Activity Log <small class="text-muted fs-6">who created, changed or deleted what</small></h2></header>
    <div class="card-body">
      <form class="row g-2 mb-3">
        <div class="col-6 col-md-2"><input type="date" name="from" class="form-control form-control-sm" value="{{ request('from') }}"></div>
        <div class="col-6 col-md-2"><input type="date" name="to" class="form-control form-control-sm" value="{{ request('to') }}"></div>
        <div class="col-6 col-md-2"><select name="user_id" class="form-control form-control-sm"><option value="">All users</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected(request('user_id') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><select name="type" class="form-control form-control-sm"><option value="">All documents</option>@foreach($types as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $nice(\Illuminate\Support\Str::snake($t)) }}</option>@endforeach</select></div>
        <div class="col-6 col-md-1"><select name="event" class="form-control form-control-sm"><option value="">Any action</option>@foreach(['created' => 'Created', 'updated' => 'Changed', 'deleted' => 'Deleted'] as $k => $l)<option value="{{ $k }}" @selected(request('event') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-6 col-md-2"><input name="q" class="form-control form-control-sm" placeholder="Document no. / name" value="{{ request('q') }}"></div>
        <div class="col-md-1"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
      </form>
      <div class="table-responsive">
      <table class="table table-sm table-bordered small">
        <thead class="table-light"><tr><th style="width:130px">When</th><th style="width:130px">Who</th><th style="width:170px">Document</th><th style="width:100px">Action</th><th>Changes</th></tr></thead>
        <tbody>
        @forelse($logs as $l)
          @php $c = $l->changes ?? []; $url = $link($l); @endphp
          <tr>
            <td>{{ $l->created_at?->format('d-M-Y H:i') }}</td>
            <td>{{ $l->user->name ?? 'System' }} @if($l->source && $l->source !== 'web')<span class="badge bg-light text-dark">{{ $l->source }}</span>@endif</td>
            <td><span class="text-muted">{{ $nice(\Illuminate\Support\Str::snake($l->subject_type)) }}</span><br>@if($url)<a href="{{ $url }}">{{ $l->subject_label ?? '#' . $l->subject_id }}</a>@else{{ $l->subject_label ?? '#' . $l->subject_id }}@endif</td>
            <td><span class="badge bg-{{ $l->event === 'created' ? 'success' : ($l->event === 'deleted' ? 'danger' : 'info text-dark') }}">{{ ucfirst($l->event) }}</span></td>
            <td>
              @if(isset($c['_lines']))
                <strong>Before:</strong> {{ collect($c['_lines']['before'])->map(fn($x) => $x['account'] . ' ' . ($x['debit'] ? 'Dr ' . number_format($x['debit'], 2) : 'Cr ' . number_format($x['credit'], 2)))->implode(' · ') }}<br>
                <strong>After:</strong> {{ collect($c['_lines']['after'])->map(fn($x) => $x['account'] . ' ' . ($x['debit'] ? 'Dr ' . number_format($x['debit'], 2) : 'Cr ' . number_format($x['credit'], 2)))->implode(' · ') }}
              @elseif(isset($c['_new']))
                <span class="text-muted">{{ collect($c['_new'])->except(['created_by', 'updated_by'])->take(6)->map(fn($v, $k) => $nice($k) . ': ' . $val($v))->implode(' · ') }}</span>
              @else
                {!! collect($c)->map(fn($p, $k) => '<strong>' . e($nice($k)) . ':</strong> ' . e($val($p[0] ?? null)) . ' → ' . e($val($p[1] ?? null)))->implode('<br>') !!}
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="text-muted">Nothing recorded for these filters.</td></tr>
        @endforelse
        </tbody>
      </table>
      </div>
      {{ $logs->links() }}
    </div>
  </section>
</div></div>
@endsection
