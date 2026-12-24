{{-- WHT on a document page (GRN, mill bill, sale invoice). $type = reference type, $id, $gross, $currency, $party = 'vendor'|'customer' --}}
@php
  $whtNotes = \Illuminate\Support\Facades\Schema::hasTable('wht_notes') ? \App\Models\WhtNote::forDocument($type, $id) : collect();
  $canWht = \App\Http\Controllers\WhtNoteController::canManage();
@endphp
@if($whtNotes->isNotEmpty() || $canWht)
<div class="border rounded p-3 mb-3">
  <h6 class="mb-2"><i class="fas fa-percent"></i> Withholding Tax (WHT)
    <small class="text-muted fw-normal">— {{ $party === 'customer' ? 'deducted by the customer from their payment' : 'deducted by us from the vendor payment' }}</small></h6>
  @if($whtNotes->isNotEmpty())
    <table class="table table-sm table-bordered small mb-2">
      <thead class="table-light"><tr><th>WHT #</th><th>Date</th><th class="text-end">Rate</th><th class="text-end">Amount</th><th>Certificate</th><th>By</th><th></th></tr></thead>
      <tbody>
      @foreach($whtNotes as $w)
        <tr><td>{{ $w->wht_no }}</td><td>{{ $w->note_date->format('d-M-Y') }}</td><td class="text-end">{{ $w->rate !== null ? rtrim(rtrim(number_format($w->rate, 3), '0'), '.') . '%' : '' }}</td>
          <td class="text-end">{{ $w->currency }} {{ number_format($w->amount, 2) }}</td><td>{{ $w->certificate_no }}</td><td>{{ $w->creator->name ?? '' }}</td>
          <td>@if($canWht)<form action="{{ route('wht_notes.destroy', $w->id) }}" method="POST" class="d-inline">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger py-0" onclick="return confirm('Delete {{ $w->wht_no }}? Its entries are reversed.')">&times;</button></form>@endif</td></tr>
      @endforeach
      </tbody>
    </table>
  @endif
  @if($canWht)
  <form action="{{ route('wht_notes.store') }}" method="POST" class="row g-2 align-items-end">@csrf
    <input type="hidden" name="reference_type" value="{{ $type }}"><input type="hidden" name="reference_id" value="{{ $id }}">
    <div class="col-6 col-md-2"><label class="small">Date</label><input type="date" name="note_date" class="form-control form-control-sm" value="{{ date('Y-m-d') }}" required></div>
    <div class="col-6 col-md-2"><label class="small">On amount ({{ $currency }})</label><input type="number" step="0.01" name="base_amount" class="form-control form-control-sm wht-base" value="{{ round($gross, 2) }}"></div>
    <div class="col-4 col-md-1"><label class="small">WHT %</label><input type="number" step="0.001" min="0" max="100" name="rate" class="form-control form-control-sm wht-rate" placeholder="e.g. 4.5"></div>
    <div class="col-8 col-md-2"><label class="small">WHT amount</label><input type="number" step="0.01" name="amount" class="form-control form-control-sm wht-amt" placeholder="auto from %"></div>
    <div class="col-6 col-md-2"><label class="small">Certificate / CPR no.</label><input name="certificate_no" class="form-control form-control-sm" maxlength="100"></div>
    <div class="col-6 col-md-2"><button class="btn btn-sm btn-warning" onclick="return confirm('Record this withholding tax?')">Deduct WHT</button></div>
  </form>
  <script>
    $(document).on('input', '.wht-rate, .wht-base', function () {
      const f = $(this).closest('form'), b = parseFloat(f.find('.wht-base').val()) || 0, r = parseFloat(f.find('.wht-rate').val());
      if (!isNaN(r)) f.find('.wht-amt').val((b * r / 100).toFixed(2));
    });
  </script>
  @endif
</div>
@endif
