<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The order of the lifecycle and the freeze after the start, even when
        // the Actions are bypassed (ADR-0015, items 5 and 6; P4-T03). The
        // CHECKs of the table say which columns each state needs; this says
        // which state may follow which, and what may no longer change. A final
        // row refuses any UPDATE. Only UPDATE: a direct INSERT is bounded by
        // the CHECKs alone (accepted residual RK1).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION napi_guard_assessment_history()
            RETURNS trigger AS $$
            DECLARE
                frozen_column text;
            BEGIN
                IF OLD.status IN ('completed', 'cancelled') THEN
                    RAISE EXCEPTION '% row is final', TG_TABLE_NAME USING ERRCODE = '55000';
                END IF;

                IF (OLD.status, NEW.status) NOT IN (
                    ('draft', 'draft'),
                    ('draft', 'in_progress'),
                    ('draft', 'cancelled'),
                    ('in_progress', 'in_progress'),
                    ('in_progress', 'completed'),
                    ('in_progress', 'cancelled')
                ) THEN
                    RAISE EXCEPTION '%.status cannot change from % to %', TG_TABLE_NAME, OLD.status, NEW.status USING ERRCODE = '55000';
                END IF;

                IF OLD.status <> 'draft' THEN
                    FOREACH frozen_column IN ARRAY ARRAY[
                        'authorized_scope', 'authorization_reference', 'responsible_membership_id',
                        'authorized_from', 'authorized_until', 'started_by_membership_id', 'started_at'
                    ] LOOP
                        IF (to_jsonb(NEW) -> frozen_column) IS DISTINCT FROM (to_jsonb(OLD) -> frozen_column) THEN
                            RAISE EXCEPTION '%.% is frozen after the start', TG_TABLE_NAME, frozen_column USING ERRCODE = '55000';
                        END IF;
                    END LOOP;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER assessments_history_guard
            BEFORE UPDATE ON assessments
            FOR EACH ROW EXECUTE FUNCTION napi_guard_assessment_history();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS assessments_history_guard ON assessments;
            DROP FUNCTION IF EXISTS napi_guard_assessment_history();
        SQL);
    }
};
