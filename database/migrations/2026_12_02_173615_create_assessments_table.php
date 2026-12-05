<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Targets of the composite foreign keys below (ADR-0015, item 3). The
        // id is already unique, so no existing row can break them.
        Schema::table('environments', function (Blueprint $table) {
            $table->unique(['organization_id', 'application_id', 'id'], 'environments_application_id_unique');
        });
        Schema::table('api_specifications', function (Blueprint $table) {
            $table->unique(['organization_id', 'application_id', 'id'], 'api_specifications_application_id_unique');
        });
        Schema::table('api_specification_versions', function (Blueprint $table) {
            $table->unique(['api_specification_id', 'id'], 'api_specification_versions_specification_id_unique');
        });

        Schema::create('assessments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('organization_id');
            $table->ulid('application_id');
            $table->ulid('environment_id');
            $table->ulid('api_specification_id');
            $table->ulid('api_specification_version_id');
            $table->ulid('created_by_membership_id');
            $table->string('title', 150);
            $table->string('status', 20);
            $table->timestamp('authorized_from')->nullable();
            $table->timestamp('authorized_until')->nullable();
            // Copied from the environment at the start, so editing it later
            // does not rewrite what was authorized (ADR-0015, item 10).
            $table->text('authorized_scope')->nullable();
            $table->string('authorization_reference', 255)->nullable();
            $table->ulid('responsible_membership_id')->nullable();
            $table->ulid('started_by_membership_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->ulid('finished_by_membership_id')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();

            // The environment and the specification share the application,
            // and the version is of that specification, even when Eloquent is
            // bypassed. Names are explicit: the generated ones pass
            // PostgreSQL's 63-character limit.
            $table->foreign(['organization_id', 'application_id', 'environment_id'], 'assessments_environment_foreign')
                ->references(['organization_id', 'application_id', 'id'])
                ->on('environments')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'application_id', 'api_specification_id'], 'assessments_specification_foreign')
                ->references(['organization_id', 'application_id', 'id'])
                ->on('api_specifications')
                ->restrictOnDelete();
            $table->foreign(['api_specification_id', 'api_specification_version_id'], 'assessments_version_foreign')
                ->references(['api_specification_id', 'id'])
                ->on('api_specification_versions')
                ->restrictOnDelete();

            // A null membership skips its foreign key; the CHECKs say when
            // each one is required.
            $memberships = [
                'creator' => 'created_by_membership_id',
                'responsible' => 'responsible_membership_id',
                'starter' => 'started_by_membership_id',
                'finisher' => 'finished_by_membership_id',
            ];
            foreach ($memberships as $name => $column) {
                $table->foreign(['organization_id', $column], "assessments_{$name}_foreign")
                    ->references(['organization_id', 'id'])
                    ->on('organization_memberships')
                    ->restrictOnDelete();
            }

            // Serves the listing by organization, application and environment.
            $table->index(['organization_id', 'application_id', 'environment_id'], 'assessments_environment_index');
        });

        DB::statement("ALTER TABLE assessments ADD CONSTRAINT assessments_status_check CHECK (status IN ('draft', 'in_progress', 'completed', 'cancelled'))");
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_window_check CHECK (authorized_until > authorized_from)');
        // The start is recorded whole or not at all. The reference is optional
        // in the environment, and the window may be set before the start.
        DB::statement(<<<'SQL'
            ALTER TABLE assessments ADD CONSTRAINT assessments_start_check CHECK (
                CASE
                    WHEN num_nonnulls(authorized_scope, responsible_membership_id, started_by_membership_id, started_at) = 0
                        THEN authorization_reference IS NULL AND status NOT IN ('in_progress', 'completed')
                    ELSE num_nulls(authorized_scope, responsible_membership_id, started_by_membership_id, started_at, authorized_from, authorized_until) = 0
                        AND status <> 'draft'
                END
            )
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE assessments ADD CONSTRAINT assessments_finish_check CHECK (
                num_nonnulls(finished_by_membership_id, finished_at) = CASE WHEN status IN ('completed', 'cancelled') THEN 2 ELSE 0 END
            )
        SQL);
        DB::statement("ALTER TABLE assessments ADD CONSTRAINT assessments_cancellation_check CHECK ((cancellation_reason IS NOT NULL) = (status = 'cancelled'))");

        // Another environment or version is another assessment (ADR-0015,
        // item 2), and none is deleted: cancelled is the end of one that
        // should not go on (item 4). Both functions already exist.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER assessments_links_immutable
            BEFORE UPDATE ON assessments
            FOR EACH ROW EXECUTE FUNCTION napi_prevent_tenant_reassignment(
                'organization_id', 'application_id', 'environment_id',
                'api_specification_id', 'api_specification_version_id', 'created_by_membership_id'
            );

            CREATE TRIGGER assessments_never_deleted
            BEFORE DELETE ON assessments
            FOR EACH ROW EXECUTE FUNCTION napi_prevent_row_mutation();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('assessments');

        Schema::table('api_specification_versions', function (Blueprint $table) {
            $table->dropUnique('api_specification_versions_specification_id_unique');
        });
        Schema::table('api_specifications', function (Blueprint $table) {
            $table->dropUnique('api_specifications_application_id_unique');
        });
        Schema::table('environments', function (Blueprint $table) {
            $table->dropUnique('environments_application_id_unique');
        });
    }
};
