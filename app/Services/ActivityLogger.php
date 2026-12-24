<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Records who created / changed / deleted the documents that matter to accounts and stock.
 * Hooked to model events in AppServiceProvider, so every screen, the app and the system postings are covered.
 */
class ActivityLogger
{
    /** Model => the field that names a record (used in the log list). */
    public const MODELS = [
        \App\Models\Voucher::class            => 'voucher_no',
        \App\Models\PurchaseReceiving::class  => 'receiving_no',
        \App\Models\Pdc::class                => 'pdc_no',
        \App\Models\PdcCheque::class          => 'cheque_no',
        \App\Models\CustomerInvoice::class    => 'invoice_no',
        \App\Models\CustomerReceipt::class    => 'receipt_no',
        \App\Models\CustomerCreditNote::class => 'credit_no',
        \App\Models\CustomerReturn::class     => 'return_no',
        \App\Models\MillBill::class           => 'bill_no',
        \App\Models\PurchaseReturn::class     => 'return_no',
        \App\Models\PurchaseOrder::class      => 'order_no',
        \App\Models\Challan::class            => 'challan_no',
        \App\Models\StockMovement::class      => 'movement_no',
        \App\Models\Job::class                => 'job_no',
        \App\Models\ChartOfAccounts::class    => 'name',
        \App\Models\Customer::class           => 'name',
        \App\Models\Vendor::class             => 'name',
        \App\Models\OpeningStock::class       => 'doc_no',
        \App\Models\ProductionExpense::class  => 'expense_no',
        \App\Models\WhtNote::class            => 'wht_no',
    ];

    /** Noise that changes on every save. */
    private const SKIP = ['updated_at', 'created_at', 'remember_token', 'password'];

    private static ?bool $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('activity_logs');
    }

    public static function label(Model $m): ?string
    {
        $f = self::MODELS[get_class($m)] ?? null;
        $v = $f ? $m->getAttribute($f) : null;
        if ($m instanceof \App\Models\PdcCheque) $v = trim(($m->pdc?->pdc_no ?? 'PDC') . ' cheque ' . ($v ?: '#' . $m->sequence_no));
        return $v !== null ? mb_substr((string) $v, 0, 120) : null;
    }

    public static function write(Model $m, string $event, ?array $changes = null): void
    {
        if (!self::ready()) return;
        try {
            $req = app()->runningInConsole() ? null : request();
            ActivityLog::create([
                'subject_type' => class_basename($m), 'subject_id' => $m->getKey(), 'subject_label' => self::label($m),
                'event' => $event, 'changes' => $changes ?: null, 'user_id' => auth()->id(),
                'ip' => $req?->ip(), 'source' => !$req ? 'system' : ($req->is('api/*') || $req->attributes->get('mobile') ? 'app' : 'web'),
            ]);
        } catch (\Throwable $e) {
            report($e); // a log failure must never stop the real work
        }
    }

    public static function created(Model $m): void
    {
        $vals = collect($m->getAttributes())->except(array_merge(self::SKIP, ['id']))->filter(fn($v) => $v !== null && $v !== '')
            ->map(fn($v) => is_string($v) ? mb_substr($v, 0, 300) : $v)->all();
        self::write($m, 'created', $vals ? ['_new' => $vals] : null);
    }

    public static function updated(Model $m): void
    {
        $diff = [];
        foreach ($m->getChanges() as $k => $new) {
            if (in_array($k, self::SKIP, true)) continue;
            $old = $m->getOriginal($k);
            if (is_numeric($old) && is_numeric($new) && abs((float) $old - (float) $new) < 0.00001) continue;
            if ($old instanceof \DateTimeInterface) $old = $old->format('Y-m-d H:i:s');
            if (is_array($old)) $old = json_encode($old);
            $diff[$k] = [is_string($old) ? mb_substr($old, 0, 300) : $old, is_string($new) ? mb_substr($new, 0, 300) : $new];
        }
        if ($diff) {
            $event = isset($diff['status']) ? 'status: ' . mb_substr((string) $diff['status'][1], 0, 20) : 'updated';
            self::write($m, $event, $diff);
        }
    }

    /** Voucher lines, written as one entry (old lines → new lines) when a voucher is edited. */
    public static function lines($voucher, array $before, array $after): void
    {
        if ($before != $after) self::write($voucher, 'lines changed', ['_lines' => ['before' => $before, 'after' => $after]]);
    }

    public static function voucherLines($voucher): array
    {
        return $voucher->entries()->with('account:id,account_code,name')->get()->map(fn($e) => [
            'account' => trim(($e->account->account_code ?? '') . ' ' . ($e->account->name ?? '')), 'debit' => (float) $e->debit, 'credit' => (float) $e->credit,
            'party' => $e->party_type ? $e->party_type . ':' . $e->party_id : null, 'ref_no' => $e->ref_no ?? null, 'remarks' => $e->narration,
        ])->all();
    }

    public static function register(): void
    {
        foreach (array_keys(self::MODELS) as $class) {
            if (!class_exists($class)) continue;
            $class::created(fn($m) => self::created($m));
            $class::updated(fn($m) => self::updated($m));
            $class::deleted(fn($m) => self::write($m, 'deleted'));
            if (method_exists($class, 'restored')) $class::restored(fn($m) => self::write($m, 'restored'));
        }
    }
}
