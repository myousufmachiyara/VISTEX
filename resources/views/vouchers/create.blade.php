@extends('layouts.app')
@php
  $vo = $voucher ?? null; // editing a voucher entered by hand
  $lines = old('lines') ?? ($vo
      ? $vo->entries->map(fn($e) => ['account_id' => $e->account_id, 'party_type' => $e->party_type, 'party_id' => $e->party_id, 'ref_no' => $e->ref_no,
            'narration' => $e->narration, 'debit' => (float) $e->debit, 'credit' => (float) $e->credit])->values()->all()
      : [[], []]);
  $lines = array_values($lines);
  while (count($lines) < 2) $lines[] = [];
  $partyLists = ['customer' => $customers->pluck('name', 'id'), 'vendor' => $vendors->pluck('name', 'id')];
  foreach ($lines as $k => $ln) {
      $pt = $ln['party_type'] ?? '';
      $opts = $pt && isset($partyLists[$pt]) ? $partyLists[$pt]->all() : [];
      $pid = $ln['party_id'] ?? null;
      if ($pt && $pid && !isset($opts[$pid])) { // a party since made inactive keeps showing on its old voucher
          $model = \App\Services\Reports\AccountsReports::partyModel($pt);
          $opts[$pid] = $model ? ($model::find($pid)?->name ?? '#' . $pid) : '#' . $pid;
      }
      $lines[$k]['_opts'] = $opts;
  }
@endphp
@section('title', ucfirst($type) . ' Voucher | ' . ($vo ? 'Edit ' . $vo->voucher_no : 'New'))
@section('content')
<div class="row"><div class="col">
  <form action="{{ $vo ? route('vouchers.update', [$type, $vo->id]) : route('vouchers.store', $type) }}" method="POST" onkeydown="return event.key != 'Enter';">
    @csrf
    @if($vo) @method('PUT') @endif
    <section class="card">
      <header class="card-header"><h2 class="card-title">{{ $vo ? 'Edit ' . $vo->voucher_no . ' (' . ucfirst($type) . ')' : 'New ' . ucfirst($type) . ' Voucher' }}</h2></header>
      <div class="card-body">
        @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if($errors->any())
          <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        <div class="row">
          <div class="col-md-3 mb-3">
            <label>Voucher Date</label>
            <input type="date" name="voucher_date" class="form-control" value="{{ old('voucher_date', $vo?->voucher_date?->format('Y-m-d') ?? date('Y-m-d')) }}" required>
          </div>
          <div class="col-md-9 mb-3">
            <label>Narration</label>
            <input type="text" name="narration" class="form-control" value="{{ old('narration', $vo?->narration) }}">
          </div>
        </div>

        <div class="table-responsive">
        <table class="table table-bordered" id="linesTable" style="min-width:1100px">
          <thead><tr><th style="width:24%">Account</th><th style="width:20%">Party (optional)</th><th style="width:11%">Ref No.</th><th>Remarks</th><th style="width:11%">Debit</th><th style="width:11%">Credit</th><th></th></tr></thead>
          <tbody id="linesBody">
            @foreach($lines as $i => $l)
            <tr class="line-row">
              <td>
                <select name="lines[{{ $i }}][account_id]" class="form-control select2-js" required>
                  <option value="">Select Account</option>
                  @foreach($accounts as $acc)
                    <option value="{{ $acc->id }}" @selected(($l['account_id'] ?? null) == $acc->id)>{{ $acc->account_code }} — {{ $acc->name }}</option>
                  @endforeach
                </select>
              </td>
              <td>
                <select name="lines[{{ $i }}][party_type]" class="form-control party-type-select">
                  <option value="">None</option>
                  <option value="customer" @selected(($l['party_type'] ?? '') === 'customer')>Customer</option>
                  <option value="vendor" @selected(($l['party_type'] ?? '') === 'vendor')>Vendor</option>
                </select>
                <select name="lines[{{ $i }}][party_id]" class="form-control party-id-select mt-1 {{ !empty($l['party_type']) ? 'prefilled' : '' }}" @if(empty($l['party_type'])) style="display:none" @endif>
                  @if(!empty($l['party_type']))
                    <option value="">Select {{ ucfirst($l['party_type']) }}</option>
                    @foreach($l['_opts'] as $pid => $pname)<option value="{{ $pid }}" @selected(($l['party_id'] ?? null) == $pid)>{{ $pname }}</option>@endforeach
                  @endif
                </select>
              </td>
              <td><input type="text" name="lines[{{ $i }}][ref_no]" class="form-control" maxlength="100" placeholder="Cheque / bill no." value="{{ $l['ref_no'] ?? '' }}"></td>
              <td><input type="text" name="lines[{{ $i }}][narration]" class="form-control" maxlength="500" placeholder="Remarks" value="{{ $l['narration'] ?? '' }}"></td>
              <td><input type="number" name="lines[{{ $i }}][debit]" class="form-control debit-input" step="any" min="0" value="{{ $l['debit'] ?? 0 }}"></td>
              <td><input type="number" name="lines[{{ $i }}][credit]" class="form-control credit-input" step="any" min="0" value="{{ $l['credit'] ?? 0 }}"></td>
              <td><button type="button" class="btn btn-sm btn-outline-danger remove-row">&times;</button></td>
            </tr>
            @endforeach
          </tbody>
          <tfoot>
            <tr class="fw-bold">
              <td colspan="4" class="text-end">Total:</td>
              <td id="totalDebit">0.00</td>
              <td id="totalCredit">0.00</td>
              <td></td>
            </tr>
          </tfoot>
        </table>
        </div>
        <button type="button" class="btn btn-outline-primary" id="addRowBtn">Add Line</button>

        <div class="alert alert-warning mt-3" id="balanceWarning" style="display:none">
          Debit and Credit totals must match before saving.
        </div>
      </div>
      <footer class="card-footer text-end">
        @if($vo)<a href="{{ route('vouchers.index', $type) }}" class="btn btn-outline-secondary">Cancel</a>@endif
        <button type="submit" class="btn btn-success">{{ $vo ? 'Update Voucher' : 'Save Voucher' }}</button>
      </footer>
    </section>
  </form>
</div></div>

<script>
  let rowIndex = {{ count($lines) }};
  const customers = @json($customers->map(fn($c) => ['id' => $c->id, 'name' => $c->name]));
  const vendors    = @json($vendors->map(fn($v) => ['id' => $v->id, 'name' => $v->name]));

  $(document).ready(function () {
    $('.select2-js').select2({ width: '100%' });
    $('.party-id-select.prefilled').each(function () {
      const label = $(this).closest('td').find('.party-type-select').val() === 'customer' ? 'customer' : 'vendor';
      $(this).select2({ width: '100%', placeholder: 'Search ' + label + '…', allowClear: true });
    });
    recalcTotals();
  });

  function accountOptionsHtml() {
    let html = '<option value="">Select Account</option>';
    @foreach($accounts as $acc)
      html += `<option value="{{ $acc->id }}">{{ $acc->account_code }} — {{ $acc->name }}</option>`;
    @endforeach
    return html;
  }

  $('#addRowBtn').on('click', function () {
    const idx = rowIndex++;
    const row = $(`
      <tr class="line-row">
        <td><select name="lines[${idx}][account_id]" class="form-control select2-js" required>${accountOptionsHtml()}</select></td>
        <td>
          <select name="lines[${idx}][party_type]" class="form-control party-type-select">
            <option value="">None</option><option value="customer">Customer</option><option value="vendor">Vendor</option>
          </select>
          <select name="lines[${idx}][party_id]" class="form-control party-id-select mt-1" style="display:none"></select>
        </td>
        <td><input type="text" name="lines[${idx}][ref_no]" class="form-control" maxlength="100" placeholder="Cheque / bill no."></td>
        <td><input type="text" name="lines[${idx}][narration]" class="form-control" maxlength="500" placeholder="Remarks"></td>
        <td><input type="number" name="lines[${idx}][debit]" class="form-control debit-input" step="any" min="0" value="0"></td>
        <td><input type="number" name="lines[${idx}][credit]" class="form-control credit-input" step="any" min="0" value="0"></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger remove-row">&times;</button></td>
      </tr>
    `);
    $('#linesBody').append(row);
    row.find('.select2-js').select2({ width: '100%' });
  });

  $(document).on('change', '.party-type-select', function () {
    const row = $(this).closest('tr');
    const $partyId = row.find('.party-id-select');
    const type = $(this).val();

    if ($partyId.hasClass('select2-hidden-accessible')) $partyId.select2('destroy');
    if (!type) { $partyId.hide().html(''); return; }

    const list = type === 'customer' ? customers : vendors;
    const label = type === 'customer' ? 'Customer' : 'Vendor';
    const $opts = [$('<option value="">').text('Select ' + label)];
    list.forEach(p => $opts.push($('<option>').val(p.id).text(p.name)));
    $partyId.empty().append($opts).show()
      .select2({ width: '100%', placeholder: 'Search ' + label.toLowerCase() + '…', allowClear: true });
    $partyId.select2('open');
  });

  $(document).on('input', '.debit-input, .credit-input', recalcTotals);

  function recalcTotals() {
    let debit = 0, credit = 0;
    $('.debit-input').each(function () { debit += parseFloat($(this).val()) || 0; });
    $('.credit-input').each(function () { credit += parseFloat($(this).val()) || 0; });
    $('#totalDebit').text(debit.toFixed(2));
    $('#totalCredit').text(credit.toFixed(2));
    $('#balanceWarning').toggle(Math.abs(debit - credit) > 0.01);
  }

  $(document).on('click', '.remove-row', function () {
    if ($('.line-row').length > 2) { $(this).closest('tr').remove(); recalcTotals(); }
  });
</script>
@endsection