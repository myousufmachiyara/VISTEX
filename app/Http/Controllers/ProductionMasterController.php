<?php

namespace App\Http\Controllers;

use App\Models\ProductionMaster;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Production masters: QC defects, remedy types, wastage categories, articles (one screen, a tab per type). */
class ProductionMasterController extends Controller
{
    public function index(Request $request)
    {
        $type = array_key_exists($request->type, ProductionMaster::TYPES) ? $request->type : 'defect';
        $rows = ProductionMaster::ofType($type)->get();
        return view('production_masters.index', ['types' => ProductionMaster::TYPES, 'type' => $type, 'rows' => $rows]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $row = ProductionMaster::create($data);
        return redirect()->route('production_masters.index', ['type' => $row->type])->with('success', "\"{$row->name}\" added.");
    }

    public function update(Request $request, $id)
    {
        $row = ProductionMaster::findOrFail($id);
        $row->update($this->validated($request, $row));
        return redirect()->route('production_masters.index', ['type' => $row->type])->with('success', "\"{$row->name}\" updated.");
    }

    public function destroy($id)
    {
        $row = ProductionMaster::findOrFail($id);
        if ($this->inUse($row)) {
            $row->update(['is_active' => false]);
            return back()->with('success', "\"{$row->name}\" is used on records, so it was deactivated instead of deleted.");
        }
        $row->delete();
        return back()->with('success', "\"{$row->name}\" deleted.");
    }

    private function validated(Request $request, ?ProductionMaster $row = null): array
    {
        $type = $row->type ?? $request->type;
        $data = $request->validate([
            'type'       => [$row ? 'nullable' : 'required', Rule::in(array_keys(ProductionMaster::TYPES))],
            'name'       => ['required', 'string', 'max:100',
                             Rule::unique('production_masters', 'name')->where('type', $type)->ignore($row?->id)],
            'code'       => 'nullable|string|max:30',
            'min_length' => 'nullable|numeric|min:0',
            'max_length' => 'nullable|numeric|min:0|gte:min_length',
            'sort'       => 'nullable|integer|min:0',
        ], ['name.unique' => 'That name already exists in this list.', 'max_length.gte' => 'The "to" size must be more than the "from" size.']);
        $data['type'] = $type;
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['is_waste'] = $type === 'wastage' ? $request->boolean('is_waste') : true;
        if ($type !== 'wastage') { $data['min_length'] = null; $data['max_length'] = null; }
        return $data;
    }

    private function inUse(ProductionMaster $row): bool
    {
        return match ($row->type) {
            'remedy_type' => \App\Models\ProductionQc::where('remedy_type_id', $row->id)->exists()
                              || \App\Models\ProductionRemedy::where('remedy_type_id', $row->id)->exists(),
            'defect'      => \App\Models\ProductionQc::whereJsonContains('defects', $row->id)->exists(),
            default       => false,
        };
    }
}
