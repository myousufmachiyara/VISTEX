<?php

namespace App\Http\Controllers;

use App\Models\JobProduction;
use App\Services\JobClosingService;
use Illuminate\Http\Request;

/** Job closing report of a production order (customer PO), its print, and closing / reopening the order. */
class JobClosingController extends Controller
{
    public function __construct(private JobClosingService $service) {}

    public function show($id)
    {
        $p = JobProduction::with('job.customer', 'closer')->findOrFail($id);
        return view('job_production.closing', ['p' => $p, 'r' => $this->service->report($p)]);
    }

    public function print($id)
    {
        $p = JobProduction::with('job.customer', 'closer')->findOrFail($id);
        return view('job_production.closing_print', ['p' => $p, 'r' => $this->service->report($p), 'company' => \App\Models\CompanySetting::allValues()]);
    }

    public function close(Request $request, $id)
    {
        $request->validate(['closing_remarks' => 'nullable|string|max:1000']);
        try {
            $p = $this->service->close(JobProduction::findOrFail($id), $request->boolean('qc_to_leftover'), $request->closing_remarks, auth()->id());
            return redirect()->route('job_production.closing', $p->id)->with('success', "{$p->production_no} closed.");
        } catch (\Exception $e) {
            return redirect()->route('job_production.closing', $id)->with('error', $e->getMessage());
        }
    }

    public function reopen($id)
    {
        try {
            $p = $this->service->reopen(JobProduction::findOrFail($id), auth()->id());
            return redirect()->route('job_production.closing', $p->id)->with('success', "{$p->production_no} reopened.");
        } catch (\Exception $e) {
            return redirect()->route('job_production.closing', $id)->with('error', $e->getMessage());
        }
    }
}
