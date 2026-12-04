<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            // restrictOnDelete: a student, subject, or teacher with grades cannot be removed
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->string('school_year', 9);            // e.g. "2026-2027"
            $table->unsignedTinyInteger('term');         // 1, 2, or 3
            $table->unsignedTinyInteger('score');        // 0 to 100, validated in the application
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            // Set when the teacher finalizes the term. A finalized grade is locked.
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            // One score per student, subject, and term
            $table->unique(['student_id', 'subject_id', 'school_year', 'term']);
            $table->index(['school_year', 'term']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grades');
    }
};
