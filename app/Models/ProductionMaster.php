<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Editable production option lists: QC defects, remedy types, wastage categories, articles (put-up types). */
class ProductionMaster extends Model
{
    public const TYPES = [
        'defect'      => ['label' => 'QC Defects',          'help' => 'Faults the QC inspector can tick.'],
        'remedy_type' => ['label' => 'Remedy Types',        'help' => 'In-house remedies: washing, touching, polishing …'],
        'wastage'     => ['label' => 'Wastage Categories',  'help' => 'How cutting waste is sorted, by piece size in yards. Untick "waste" for usable pieces (1-up, 2-up).'],
        'article'     => ['label' => 'Articles (Put-ups)',  'help' => 'Put-up types used in the cutting program: D/R, ROT, Flat Fold …'],
    ];

    protected $fillable = ['type', 'name', 'code', 'min_length', 'max_length', 'is_waste', 'sort', 'is_active'];
    protected $casts = ['min_length' => 'float', 'max_length' => 'float', 'is_waste' => 'boolean', 'is_active' => 'boolean'];

    public function scopeOfType($q, string $type) { return $q->where('type', $type)->orderBy('sort')->orderBy('name'); }
    public function scopeActive($q) { return $q->where('is_active', true); }

    /** id => name for active entries of a type */
    public static function options(string $type): array
    {
        return self::ofType($type)->active()->pluck('name', 'id')->all();
    }

    public function getRangeLabelAttribute(): string
    {
        if ($this->min_length === null && $this->max_length === null) return '—';
        $f = fn($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
        if ($this->max_length === null) return 'above ' . $f($this->min_length) . ' yd';
        return $f($this->min_length ?? 0) . ' – ' . $f($this->max_length) . ' yd';
    }
}
