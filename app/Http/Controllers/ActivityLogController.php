<?php

namespace App\Http\Controllers;

use App\Models\{ActivityLog, User};
use Illuminate\Http\Request;

/** Settings → Activity Log: every create / change / delete across accounting and stock documents. */
class ActivityLogController extends Controller
{
    /** Where the record of each type can be opened. */
    private const LINKS = [
        'PurchaseReceiving' => 'purchase_receivings.show', 'Pdc' => 'pdcs.show', 'CustomerInvoice' => 'customer_invoices.show',
        'CustomerReceipt' => 'customer_receipts.show', 'Job' => 'jobs.show', 'PurchaseOrder' => 'purchase_orders.show',
        'StockMovement' => 'stock_movements.show', 'Challan' => 'challans.show', 'MillBill' => 'mill_bills.show', 'CustomerReturn' => 'customer_returns.show',
    ];

    public function index(Request $request)
    {
        $u = auth()->user();
        abort_unless($u->hasRole('superadmin') || $u->can('activity_logs.index'), 403, 'Only administrators can see the activity log.');
        $logs = ActivityLog::with('user:id,name')
            ->when($request->user_id, fn($q, $v) => $q->where('user_id', $v))
            ->when($request->type, fn($q, $v) => $q->where('subject_type', $v))
            ->when($request->event, fn($q, $v) => $v === 'updated' ? $q->where('event', 'not like', 'created')->where('event', 'not like', 'deleted') : $q->where('event', $v))
            ->when($request->q, fn($q, $v) => $q->where('subject_label', 'like', "%{$v}%"))
            ->when($request->from, fn($q, $v) => $q->where('created_at', '>=', $v . ' 00:00:00'))
            ->when($request->to, fn($q, $v) => $q->where('created_at', '<=', $v . ' 23:59:59'))
            ->orderByDesc('id')->paginate(50)->withQueryString();
        $types = ActivityLog::distinct()->orderBy('subject_type')->pluck('subject_type');
        $users = User::orderBy('name')->get(['id', 'name']);
        $link = function ($l) {
            if ($l->event === 'deleted') return null;
            if ($l->subject_type === 'Voucher') {
                $type = \App\Models\Voucher::withTrashed()->whereKey($l->subject_id)->value('type');
                return $type ? route('vouchers.index', $type) : null;
            }
            $r = self::LINKS[$l->subject_type] ?? null;
            return $r && \Route::has($r) ? route($r, $l->subject_id) : null;
        };
        return view('activity_logs.index', compact('logs', 'types', 'users', 'link'));
    }
}
