<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grade extends Model
{
    public const TERMS = [1, 2, 3];

    // recorded_by, finalized_at, and finalized_by are deliberately not fillable:
    // the server sets them, never a form.
    protected $fillable = ['student_id', 'subject_id', 'school_year', 'term', 'score'];

    protected function casts(): array
    {
        return [
            'term' => 'integer',
            'score' => 'integer',
            'finalized_at' => 'datetime',
        ];
    }

    public function isFinalized(): bool
    {
        return $this->finalized_at !== null;
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }
}
