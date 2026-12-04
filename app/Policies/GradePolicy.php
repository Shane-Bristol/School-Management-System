<?php

namespace App\Policies;

use App\Enums\StudentStatus;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;

class GradePolicy
{
    public function before(User $user): ?bool
    {
        return $user->is_active ? null : false;
    }

    public function view(User $user, Grade $grade): bool
    {
        return $this->teachesStudent($user, $grade->student);
    }

    /**
     * Enter a score for a student.
     * Use: Gate::authorize('enter', [Grade::class, $student]);
     */
    public function enter(User $user, Student $student): bool
    {
        return $student->status === StudentStatus::Active
            && $this->teachesStudent($user, $student);
    }

    /**
     * Change an existing score. A finalized grade is locked.
     */
    public function update(User $user, Grade $grade): bool
    {
        return ! $grade->isFinalized()
            && $this->teachesStudent($user, $grade->student);
    }

    /**
     * Finalize a class's term. Teachers finalize their own classes; no approval step.
     * Use: Gate::authorize('finalize', [Grade::class, $class]);
     */
    public function finalize(User $user, SchoolClass $class): bool
    {
        return $user->isAdmin()
            || ($user->isTeacher() && $user->classes()->whereKey($class->getKey())->exists());
    }

    /**
     * Reopen finalized grades. Only an administrator can, and it is audited.
     * Use: Gate::authorize('reopen', [Grade::class, $class]);
     */
    public function reopen(User $user, SchoolClass $class): bool
    {
        return $user->isAdmin();
    }

    /**
     * Grades are never deleted.
     */
    public function delete(User $user, Grade $grade): bool
    {
        return false;
    }

    private function teachesStudent(User $user, Student $student): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isTeacher()
            && $student->school_class_id !== null
            && $user->classes()->whereKey($student->school_class_id)->exists();
    }
}
