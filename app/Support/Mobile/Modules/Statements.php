<?php

namespace App\Support\Mobile\Modules;

use App\Support\Mobile\{Module, Ui};
use Illuminate\Http\Request;

/** Party statements (customer / vendor / broker ledger with running balance) for a date range. */
class Statements extends Module
{
    public string $key = 'statements';
    public string $title = 'Party Statements';
    public string $icon = 'summarize';
    public string $group = 'Finance';
    public int $order = 20;
    public ?string $perm = 'reports.processing';
    public ?string $indexRoute = 'statements.index';
    public int $perPage = 200;

    public function indexQuery(Request $r): array { return array_filter($r->only('party_type', 'party_id', 'from', 'to'), fn($v) => $v !== null && $v !== ''); }
    public function items(array $data, Request $r): iterable
    {
        $res = $data['result'] ?? null;
        if (!$res) return [['hint' => true]];
        $out = [['open' => $res['opening'], 'party' => $res['party']->name ?? '', 'from' => $data['from']]];
        foreach ($res['rows'] as $row) $out[] = $row;
        $out[] = ['close' => $res['closing'], 'debits' => $res['debits'], 'credits' => $res['credits'], 'to' => $data['to']];
        return $out;
    }
    public function row($x): array
    {
        if (isset($x['hint'])) return ['id' => null, 'title' => 'Choose a party', 'subtitle' => 'Pick the party type and party in the filters above.'];
        if (array_key_exists('open', $x)) return ['id' => null, 'title' => 'Opening balance · ' . $x['party'], 'subtitle' => 'As of ' . Ui::date($x['from']), 'amount' => Ui::money($x['open'])];
        if (array_key_exists('close', $x)) return ['id' => null, 'title' => 'Closing balance', 'subtitle' => 'Debits ' . Ui::money($x['debits']) . ' · Credits ' . Ui::money($x['credits']),
            'amount' => Ui::money($x['close']), 'date' => Ui::date($x['to'])];
        return ['id' => null, 'title' => trim(($x['document'] ?? '') . ' ' . $x['voucher_no']), 'subtitle' => $x['narration'],
            'meta' => ($x['debit'] ? 'Dr ' . Ui::money($x['debit']) : '') . ($x['credit'] ? 'Cr ' . Ui::money($x['credit']) : ''), 'amount' => 'Bal ' . Ui::money($x['balance']), 'date' => Ui::date($x['date'])];
    }
    public function filters(array $data, Request $r): array
    {
        return [Ui::select('party_type', 'Party type', Ui::pairs(['customer' => 'Customer', 'vendor' => 'Vendor', 'broker' => 'Broker']), ['value' => $data['type'] ?? 'customer']),
            Ui::select('party_id', 'Party', Ui::options($data['parties'] ?? [])),
            Ui::input('from', 'From', 'date', ['value' => $data['from'] ?? null]), Ui::input('to', 'To', 'date', ['value' => $data['to'] ?? null])];
    }
}
