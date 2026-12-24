<?php

namespace App\Services;

use App\Models\{BankStatement, BankStatementLine, ChartOfAccounts};
use Illuminate\Support\Facades\DB;

/** Bank statement import: suggest accounts, catch lines already imported, and post one voucher per line. */
class BankStatementService
{
    public function __construct(private VoucherService $vouchers, private DocumentNumberService $numbers) {}

    /** Normalised start of a description, used to remember / suggest the other account. */
    public static function pattern(?string $desc): string
    {
        $s = mb_strtolower((string) $desc);
        $s = preg_replace('/\d{3,}/', ' ', $s);            // cheque / reference numbers and amounts change every time
        $s = preg_replace('/[^a-z\s]/', ' ', $s);
        $words = array_slice(array_values(array_filter(explode(' ', $s), fn($w) => strlen($w) > 1)), 0, 4);
        return mb_substr(implode(' ', $words), 0, 120);
    }

    /** For each row: already imported? suggested account / party. */
    public function prepare(int $bankId, array $rows): array
    {
        $out = [];
        foreach ($rows as $i => $r) {
            $in = round((float) ($r['money_in'] ?? 0), 2); $outAmt = round((float) ($r['money_out'] ?? 0), 2);
            $hash = BankStatementLine::hashOf($bankId, (string) ($r['date'] ?? ''), $in, $outAmt, $r['description'] ?? null, $r['ref_no'] ?? null);
            $dup = BankStatementLine::where('bank_account_id', $bankId)->where('hash', $hash)->whereNotNull('voucher_id')->first();
            $rule = DB::table('bank_statement_rules')->where('pattern', self::pattern($r['description'] ?? ''))->where('direction', $in > 0 ? 'in' : 'out')->first();
            $out[$i] = ['duplicate' => $dup ? ($dup->voucher->voucher_no ?? 'imported') : null,
                'account_id' => $rule?->account_id, 'party' => $rule && $rule->party_type ? $rule->party_type . ':' . $rule->party_id : null];
        }
        return $out;
    }

    /** Post the chosen lines. Rows: date, description, ref_no, money_in, money_out, balance, account_id, party ("vendor:5"), skip. */
    public function import(int $bankId, array $rows, ?string $fileName, int $userId): BankStatement
    {
        $bank = ChartOfAccounts::findOrFail($bankId);
        if (!in_array($bank->account_type, ['bank', 'cash'], true)) throw new \Exception('Choose a bank (or cash) account.');
        $rows = array_values(array_filter($rows, fn($r) => empty($r['skip']) && ((float) ($r['money_in'] ?? 0) > 0 || (float) ($r['money_out'] ?? 0) > 0)));
        if (!$rows) throw new \Exception('No lines to post — tick at least one line with an amount.');
        foreach ($rows as $n => $r) {
            if (empty($r['account_id'])) throw new \Exception('Line ' . ($n + 1) . ' (' . ($r['date'] ?? '') . ' ' . mb_substr((string) ($r['description'] ?? ''), 0, 40) . '): choose the account, or tick Skip.');
            if (empty($r['date']) || !strtotime($r['date'])) throw new \Exception('Line ' . ($n + 1) . ': the date could not be read.');
            if ((int) $r['account_id'] === $bankId) throw new \Exception('Line ' . ($n + 1) . ': the other account cannot be the bank account itself.');
        }

        return DB::transaction(function () use ($bank, $rows, $fileName, $userId) {
            $st = BankStatement::create(['import_no' => $this->numbers->next('bank_statement', 'bank_statements', 'import_no', 'BSI'),
                'bank_account_id' => $bank->id, 'file_name' => $fileName ? mb_substr($fileName, 0, 191) : null, 'created_by' => $userId]);
            $posted = 0; $tin = 0; $tout = 0; $dates = [];
            foreach ($rows as $r) {
                $in = round((float) ($r['money_in'] ?? 0), 2); $out = round((float) ($r['money_out'] ?? 0), 2);
                $date = date('Y-m-d', strtotime($r['date']));
                $hash = BankStatementLine::hashOf($bank->id, $date, $in, $out, $r['description'] ?? null, $r['ref_no'] ?? null);
                if (BankStatementLine::where('bank_account_id', $bank->id)->where('hash', $hash)->whereNotNull('voucher_id')->exists()) continue; // already in the books
                [$pt, $pid] = array_pad(explode(':', (string) ($r['party'] ?? '')), 2, null);
                $pt = in_array($pt, ['vendor', 'customer'], true) && $pid ? $pt : null;
                $line = BankStatementLine::create(['bank_statement_id' => $st->id, 'bank_account_id' => $bank->id, 'line_date' => $date,
                    'description' => mb_substr((string) ($r['description'] ?? ''), 0, 500) ?: null, 'ref_no' => mb_substr(trim((string) ($r['ref_no'] ?? '')), 0, 100) ?: null,
                    'money_in' => $in, 'money_out' => $out, 'balance' => is_numeric($r['balance'] ?? null) ? $r['balance'] : null, 'hash' => $hash,
                    'account_id' => $r['account_id'], 'party_type' => $pt, 'party_id' => $pt ? (int) $pid : null]);
                $amt = $in > 0 ? $in : $out;
                $other = ['account_id' => (int) $r['account_id'], 'debit' => $in > 0 ? 0 : $amt, 'credit' => $in > 0 ? $amt : 0,
                    'party_type' => $pt, 'party_id' => $pt ? (int) $pid : null, 'ref_no' => $line->ref_no];
                $bankLine = ['account_id' => $bank->id, 'debit' => $in > 0 ? $amt : 0, 'credit' => $in > 0 ? 0 : $amt, 'ref_no' => $line->ref_no];
                $v = $this->vouchers->post($in > 0 ? 'receipt' : 'payment', $date, [$bankLine, $other],
                    trim(($line->description ?: 'Bank statement line') . " [{$st->import_no}]"), 'BankStatementLine', $line->id, $userId);
                $line->update(['voucher_id' => $v->id]);
                $this->remember($line, $in > 0 ? 'in' : 'out');
                $posted++; $tin += $in; $tout += $out; $dates[] = $date;
            }
            $st->update(['lines_count' => count($rows), 'posted_count' => $posted, 'total_in' => $tin, 'total_out' => $tout,
                'from_date' => $dates ? min($dates) : null, 'to_date' => $dates ? max($dates) : null]);
            return $st->fresh();
        });
    }

    private function remember(BankStatementLine $l, string $dir): void
    {
        $p = self::pattern($l->description);
        if ($p === '') return;
        $row = DB::table('bank_statement_rules')->where('pattern', $p)->where('direction', $dir)->first();
        $vals = ['account_id' => $l->account_id, 'party_type' => $l->party_type, 'party_id' => $l->party_id, 'updated_at' => now()];
        if ($row) DB::table('bank_statement_rules')->where('id', $row->id)->update($vals + ['hits' => $row->hits + 1]);
        else DB::table('bank_statement_rules')->insert($vals + ['pattern' => $p, 'direction' => $dir, 'hits' => 1, 'created_at' => now()]);
    }

    /** Undo a whole import: its vouchers are reversed and the lines removed (they can be imported again). */
    public function undo(BankStatement $st): void
    {
        DB::transaction(function () use ($st) {
            foreach ($st->lines as $l) $this->vouchers->deleteByReference('BankStatementLine', $l->id);
            $st->lines()->delete();
            $st->delete();
        });
    }
}
