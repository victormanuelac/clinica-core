<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            $this->createMysqlTriggers();
            DB::statement('ALTER TABLE diagnosis_codes ADD FULLTEXT INDEX diagnosis_codes_search_fulltext (code, description)');
            DB::statement('ALTER TABLE cups_procedures ADD FULLTEXT INDEX cups_procedures_search_fulltext (code, description)');
        } elseif ($driver === 'sqlite') {
            $this->createSqliteTriggers();
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            $this->dropTriggers();
            DB::statement('ALTER TABLE diagnosis_codes DROP INDEX diagnosis_codes_search_fulltext');
            DB::statement('ALTER TABLE cups_procedures DROP INDEX cups_procedures_search_fulltext');
        } elseif ($driver === 'sqlite') {
            $this->dropTriggers();
        }
    }

    private function dropTriggers(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_audit_logs_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_audit_logs_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_addenda_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_addenda_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_informed_consents_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_informed_consents_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_evolutions_locked_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_evolutions_locked_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_encounters_closed_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_encounters_closed_no_delete');
    }

    private function createMysqlTriggers(): void
    {
        DB::unprepared("
            CREATE TRIGGER trg_audit_logs_no_update BEFORE UPDATE ON audit_logs
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de auditoria es estrictamente inmutable (Res. 1995/1999).'
        ");

        DB::unprepared("
            CREATE TRIGGER trg_audit_logs_no_delete BEFORE DELETE ON audit_logs
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido eliminar registros de auditoria (Res. 1995/1999).'
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_addenda_no_update BEFORE UPDATE ON clinical_addenda
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las notas aclaratorias son inmutables (Res. 1995/1999).'
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_addenda_no_delete BEFORE DELETE ON clinical_addenda
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido eliminar notas aclaratorias (Res. 1995/1999).'
        ");

        DB::unprepared("
            CREATE TRIGGER trg_informed_consents_no_update BEFORE UPDATE ON informed_consents
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los consentimientos informados firmados son inmutables.'
        ");

        DB::unprepared("
            CREATE TRIGGER trg_informed_consents_no_delete BEFORE DELETE ON informed_consents
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido eliminar consentimientos informados firmados.'
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_evolutions_locked_no_update BEFORE UPDATE ON clinical_evolutions
            FOR EACH ROW
            BEGIN
                IF OLD.is_locked = 1 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido modificar evoluciones clinicas firmadas (Res. 1995/1999).';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_evolutions_locked_no_delete BEFORE DELETE ON clinical_evolutions
            FOR EACH ROW
            BEGIN
                IF OLD.is_locked = 1 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido eliminar evoluciones clinicas firmadas (Res. 1995/1999).';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_encounters_closed_no_update BEFORE UPDATE ON clinical_encounters
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'closed_signed' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido modificar atenciones clinicas cerradas y firmadas (Res. 1995/1999).';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_encounters_closed_no_delete BEFORE DELETE ON clinical_encounters
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'closed_signed' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido eliminar atenciones clinicas cerradas y firmadas (Res. 1995/1999).';
                END IF;
            END
        ");
    }

    private function createSqliteTriggers(): void
    {
        DB::unprepared("
            CREATE TRIGGER trg_audit_logs_no_update BEFORE UPDATE ON audit_logs
            BEGIN
                SELECT RAISE(ABORT, 'La bitacora de auditoria es estrictamente inmutable (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_audit_logs_no_delete BEFORE DELETE ON audit_logs
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido eliminar registros de auditoria (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_addenda_no_update BEFORE UPDATE ON clinical_addenda
            BEGIN
                SELECT RAISE(ABORT, 'Las notas aclaratorias son inmutables (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_addenda_no_delete BEFORE DELETE ON clinical_addenda
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido eliminar notas aclaratorias (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_informed_consents_no_update BEFORE UPDATE ON informed_consents
            BEGIN
                SELECT RAISE(ABORT, 'Los consentimientos informados firmados son inmutables.');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_informed_consents_no_delete BEFORE DELETE ON informed_consents
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido eliminar consentimientos informados firmados.');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_evolutions_locked_no_update BEFORE UPDATE ON clinical_evolutions
            WHEN OLD.is_locked = 1
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido modificar evoluciones clinicas firmadas (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_evolutions_locked_no_delete BEFORE DELETE ON clinical_evolutions
            WHEN OLD.is_locked = 1
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido eliminar evoluciones clinicas firmadas (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_encounters_closed_no_update BEFORE UPDATE ON clinical_encounters
            WHEN OLD.status = 'closed_signed'
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido modificar atenciones clinicas cerradas y firmadas (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_encounters_closed_no_delete BEFORE DELETE ON clinical_encounters
            WHEN OLD.status = 'closed_signed'
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido eliminar atenciones clinicas cerradas y firmadas (Res. 1995/1999).');
            END
        ");
    }
};
