<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CodeSubmission extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'project_id',
        'file_id',
        'code_content',
        'language',
        'status',
    ];

    // ── Relations ────────────────────────────────────────────
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function file()
    {
        return $this->belongsTo(File::class);
    }

    public function analysisResult()
    {
        return $this->hasOne(AnalysisResult::class);
    }
}