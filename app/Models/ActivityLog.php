<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;
    protected $fillable = ['subject_type', 'subject_id', 'subject_label', 'event', 'changes', 'user_id', 'ip', 'source', 'created_at'];
    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }

    /** History of one record, newest first. */
    public static function for($model)
    {
        return static::with('user:id,name')->where('subject_type', class_basename($model))->where('subject_id', $model->getKey())
            ->orderByDesc('id')->limit(200)->get();
    }
}
