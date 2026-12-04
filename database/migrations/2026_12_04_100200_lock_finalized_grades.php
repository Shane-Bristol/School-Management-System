<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A finalized grade cannot be changed or deleted at the database level.
     *
     * Finalizing a row (finalized_at going from empty to set) and reopening it
     * (set back to empty) are allowed. Changing a row that stays finalized is not.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::unprepared("
                CREATE TRIGGER grades_lock_finalized_update BEFORE UPDATE ON grades FOR EACH ROW
                BEGIN
                    IF OLD.finalized_at IS NOT NULL AND NEW.finalized_at IS NOT NULL THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'finalized grades cannot be changed';
                    END IF;
                END
            ");
            DB::unprepared("
                CREATE TRIGGER grades_lock_finalized_delete BEFORE DELETE ON grades FOR EACH ROW
                BEGIN
                    IF OLD.finalized_at IS NOT NULL THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'finalized grades cannot be deleted';
                    END IF;
                END
            ");
        } elseif ($driver === 'sqlite') {
            // Same rules for the in-memory test database, so tests can prove them.
            DB::unprepared("
                CREATE TRIGGER grades_lock_finalized_update BEFORE UPDATE ON grades
                WHEN OLD.finalized_at IS NOT NULL AND NEW.finalized_at IS NOT NULL
                BEGIN
                    SELECT RAISE(ABORT, 'finalized grades cannot be changed');
                END
            ");
            DB::unprepared("
                CREATE TRIGGER grades_lock_finalized_delete BEFORE DELETE ON grades
                WHEN OLD.finalized_at IS NOT NULL
                BEGIN
                    SELECT RAISE(ABORT, 'finalized grades cannot be deleted');
                END
            ");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS grades_lock_finalized_update');
        DB::unprepared('DROP TRIGGER IF EXISTS grades_lock_finalized_delete');
    }
};
