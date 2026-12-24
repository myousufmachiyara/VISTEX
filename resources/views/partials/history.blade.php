{{-- History of a record: who created / changed / deleted it, when, from where, and old → new values. --}}
@php
  $logs = (isset($subject) && $subject && \App\Services\ActivityLogger::ready()) ? \App\Models\ActivityLog::for($subject) : collect();
  if (!empty($extra)) $logs = $logs->concat($extra)->sortByDesc('id')->values();
  $nice = fn($k) => ucwords(str_replace(['_id', '_'], ['', ' '], $k));
  $val = function ($v) { if ($v === null || $v === '') return '—'; if (is_bool($v)) return $v ? 'Yes' : 'No'; if (is_array($v)) return json_encode($v); return \Illuminate\Support\Str::limit((string) $v, 80); };
  $creator = $subject?->creator ?? null;
@endphp
<section class="card mt-3">
  <header class="card-header py-2 d-flex justify-content-between align-items-center" data-bs-toggle="collapse" data-bs-target="#historyBox" style="cursor:pointer">
    <h2 class="card-title fs-6 mb-0"><i class="fas fa-history"></i> History
      <small class="text-muted fw-normal">— {{ $logs->count() }} {{ \Illuminate\Support\Str::plural('entry', $logs->count()) }}
        @if($creator && !$logs->firstWhere('event', 'created')) · created by {{ $creator->name }} {{ $subject->created_at?->format('d-M-Y H:i') }}@endif
      </small></h2>
    <i class="fas fa-chevron-down text-muted"></i>
  </header>
  <div id="historyBox" class="collapse {{ !empty($open) ? 'show' : '' }}">
    <div class="card-body p-2">
      @if($logs->isEmpty())
        <p class="text-muted small mb-0">No changes recorded yet. (History is kept from the day this feature was installed.)</p>
      @else
      <table class="table table-sm table-bordered mb-0 small">
        <thead class="table-light"><tr><th style="width:140px">When</th><th style="width:140px">Who</th><th style="width:110px">Action</th><th>Details</th></tr></thead>
        <tbody>
        @foreach($logs as $l)
          <tr>
            <td>{{ $l->created_at?->format('d-M-Y H:i') }}</td>
            <td>{{ $l->user->name ?? 'System' }}@if($l->source && $l->source !== 'web')<span class="badge bg-light text-dark ms-1">{{ $l->source }}</span>@endif</td>
            <td><span class="badge bg-{{ $l->event === 'created' ? 'success' : ($l->event === 'deleted' ? 'danger' : 'info text-dark') }}">{{ ucfirst($l->event) }}</span>
              @if($l->subject_type !== class_basename($subject))<br><small class="text-muted">{{ $l->subject_label ?? $l->subject_type }}</small>@endif</td>
            <td>
              @php $c = $l->changes ?? []; @endphp
              @if(isset($c['_lines']))
                <div class="row g-1">
                  @foreach(['before' => 'Before', 'after' => 'After'] as $k => $t)
                    <div class="col-md-6"><strong>{{ $t }}</strong>
                      @foreach($c['_lines'][$k] ?? [] as $ln)
                        <div>{{ $ln['account'] }} — {{ $ln['debit'] ? 'Dr ' . number_format($ln['debit'], 2) : 'Cr ' . number_format($ln['credit'], 2) }}@if(!empty($ln['party'])) · {{ $ln['party'] }}@endif @if(!empty($ln['ref_no'])) · ref {{ $ln['ref_no'] }}@endif</div>
                      @endforeach
                    </div>
                  @endforeach
                </div>
              @elseif(isset($c['_new']))
                <span class="text-muted">{{ collect($c['_new'])->except(['created_by', 'updated_by'])->take(8)->map(fn($v, $k) => $nice($k) . ': ' . $val($v))->implode(' · ') }}</span>
              @else
                @foreach($c as $k => $pair)
                  <div><strong>{{ $nice($k) }}:</strong> <span class="text-danger text-decoration-line-through">{{ $val($pair[0] ?? null) }}</span> → <span class="text-success">{{ $val($pair[1] ?? null) }}</span></div>
                @endforeach
              @endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
      @endif
    </div>
  </div>
</section>
