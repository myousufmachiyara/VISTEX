<?php

namespace App\Http\Controllers;

use App\Models\{CuttingProgramImport, CuttingProgramLine};
use App\Services\CuttingProgramImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Cutting program: management's cutting plan imported from Excel (separate from customer jobs). */
class CuttingProgramController extends Controller
{
    public function __construct(private CuttingProgramImportService $service) {}

    public function index(Request $request)
    {
        $f = $request->only('from', 'to', 'customer', 'po', 'article', 'q', 'show');
        $lines = CuttingProgramLine::query()
            ->when($f['from'] ?? null, fn($q, $v) => $q->whereDate('planned_ship_date', '>=', $v))
            ->when($f['to'] ?? null, fn($q, $v) => $q->whereDate('planned_ship_date', '<=', $v))
            ->when($f['customer'] ?? null, fn($q, $v) => $q->where('customer_name', $v))
            ->when($f['po'] ?? null, fn($q, $v) => $q->where('po_number', $v))
            ->when($f['article'] ?? null, fn($q, $v) => $q->where('article', $v))
            ->when($f['q'] ?? null, fn($q, $v) => $q->where(fn($w) => $w->where('sku', 'like', "%{$v}%")->orWhere('design', 'like', "%{$v}%")->orWhere('consignee', 'like', "%{$v}%")))
            ->when(($f['show'] ?? '') === 'removed', fn($q) => $q->where('in_latest_sheet', false),
                   fn($q) => ($f['show'] ?? '') === 'all' ? $q : $q->where('in_latest_sheet', true))
            ->orderBy('planned_ship_date')->orderBy('customer_name')->orderBy('po_number')->orderBy('sheet_row')
            ->get();
        $jobs = \App\Models\Job::whereIn('customer_po_number', $lines->pluck('po_number')->unique())->get(['id', 'job_no', 'customer_po_number'])->keyBy('customer_po_number');

        return view('cutting_programs.index', [
            'lines' => $lines, 'jobs' => $jobs, 'f' => $f,
            'customers' => CuttingProgramLine::distinct()->orderBy('customer_name')->pluck('customer_name'),
            'pos' => CuttingProgramLine::distinct()->orderBy('po_number')->pluck('po_number'),
            'articles' => CuttingProgramLine::whereNotNull('article')->distinct()->orderBy('article')->pluck('article'),
            'lastImport' => CuttingProgramImport::with('user')->latest('id')->first(),
            'removedCount' => CuttingProgramLine::where('in_latest_sheet', false)->count(),
        ]);
    }

    public function importForm()
    {
        return view('cutting_programs.import', ['imports' => CuttingProgramImport::with('user')->latest('id')->limit(10)->get()]);
    }

    public function preview(Request $request)
    {
        $request->validate(['file' => 'required|file|max:20480|mimes:xlsx,xls,csv'], ['file.mimes' => 'Upload the Excel sheet (.xlsx, .xls or .csv).']);
        try {
            $file = $request->file('file');
            $parsed = $this->service->read($file->getRealPath());
            $token = $this->service->stash($parsed, $file->getClientOriginalName());
            return view('cutting_programs.preview', [
                'token' => $token, 'fileName' => $file->getClientOriginalName(), 'parsed' => $parsed, 'p' => $this->service->preview($parsed),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[CuttingProgram] preview failed: ' . $e->getMessage());
            return redirect()->route('cutting_programs.import')->with('error', 'Could not read the sheet: ' . $e->getMessage());
        }
    }

    public function confirm(Request $request)
    {
        $request->validate(['token' => 'required|string']);
        try {
            $held = $this->service->unstash($request->token);
            $import = $this->service->apply($held['parsed'], $held['file'], auth()->id());
            $this->service->forget($request->token);
            return redirect()->route('cutting_programs.index')->with('success',
                "Cutting program imported: {$import->added} new, {$import->updated} changed, {$import->unchanged} unchanged"
                . ($import->not_in_sheet ? ", {$import->not_in_sheet} no longer in the sheet (kept, marked)." : '.'));
        } catch (\Throwable $e) {
            return redirect()->route('cutting_programs.import')->with('error', $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $line = CuttingProgramLine::findOrFail($id);
        $line->delete();
        return back()->with('success', "Line {$line->po_number} / {$line->sku} deleted.");
    }
}
