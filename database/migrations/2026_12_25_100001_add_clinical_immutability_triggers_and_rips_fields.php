<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('professionals', function (Blueprint $table): void {
            $table->string('document_type', 8)->nullable()->after('user_id');
            $table->string('document_number', 40)->nullable()->after('document_type');
        });

        Schema::table('clinical_document_tokens', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable()->after('issued_at');
        });

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            $this->createMysqlTriggers();
        } elseif ($driver === 'sqlite') {
            $this->createSqliteTriggers();
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'sqlite'], true)) {
            $this->dropTriggers();
        }

        Schema::table('clinical_document_tokens', function (Blueprint $table): void {
            $table->dropColumn('expires_at');
        });

        Schema::table('professionals', function (Blueprint $table): void {
            $table->dropColumn(['document_type', 'document_number']);
        });
    }

    private function dropTriggers(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_diagnoses_closed_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_diagnoses_closed_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_procedures_closed_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_clinical_procedures_closed_no_delete');
    }

    private function createMysqlTriggers(): void
    {
        DB::unprepared("
            CREATE TRIGGER trg_clinical_diagnoses_closed_no_update BEFORE UPDATE ON clinical_diagnoses
            FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM clinical_encounters WHERE id = OLD.encounter_id AND status = 'closed_signed') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido modificar diagnosticos de una atencion clinica cerrada y firmada (Res. 1995/1999).';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_diagnoses_closed_no_delete BEFORE DELETE ON clinical_diagnoses
            FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM clinical_encounters WHERE id = OLD.encounter_id AND status = 'closed_signed') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido eliminar diagnosticos de una atencion clinica cerrada y firmada (Res. 1995/1999).';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_procedures_closed_no_update BEFORE UPDATE ON clinical_procedures
            FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM clinical_encounters WHERE id = OLD.encounter_id AND status = 'closed_signed') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido modificar procedimientos de una atencion clinica cerrada y firmada (Res. 1995/1999).';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_procedures_closed_no_delete BEFORE DELETE ON clinical_procedures
            FOR EACH ROW
            BEGIN
                IF EXISTS (SELECT 1 FROM clinical_encounters WHERE id = OLD.encounter_id AND status = 'closed_signed') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Prohibido eliminar procedimientos de una atencion clinica cerrada y firmada (Res. 1995/1999).';
                END IF;
            END
        ");
    }

    private function createSqliteTriggers(): void
    {
        DB::unprepared("
            CREATE TRIGGER trg_clinical_diagnoses_closed_no_update BEFORE UPDATE ON clinical_diagnoses
            WHEN EXISTS (SELECT 1 FROM clinical_encounters WHERE id = OLD.encounter_id AND status = 'closed_signed')
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido modificar diagnosticos de una atencion clinica cerrada y firmada (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_diagnoses_closed_no_delete BEFORE DELETE ON clinical_diagnoses
            WHEN EXISTS (SELECT 1 FROM clinical_encounters WHERE id = OLD.encounter_id AND status = 'closed_signed')
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido eliminar diagnosticos de una atencion clinica cerrada y firmada (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_procedures_closed_no_update BEFORE UPDATE ON clinical_procedures
            WHEN EXISTS (SELECT 1 FROM clinical_encounters WHERE id = OLD.encounter_id AND status = 'closed_signed')
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido modificar procedimientos de una atencion clinica cerrada y firmada (Res. 1995/1999).');
            END
        ");

        DB::unprepared("
            CREATE TRIGGER trg_clinical_procedures_closed_no_delete BEFORE DELETE ON clinical_procedures
            WHEN EXISTS (SELECT 1 FROM clinical_encounters WHERE id = OLD.encounter_id AND status = 'closed_signed')
            BEGIN
                SELECT RAISE(ABORT, 'Prohibido eliminar procedimientos de una atencion clinica cerrada y firmada (Res. 1995/1999).');
            END
        ");
    }
};
