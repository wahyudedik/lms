<?php

use App\Models\ExamAttempt;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom pause/resume + dukung status "paused" pada exam_attempts.
     */
    public function up(): void
    {
        if (! Schema::hasTable('exam_attempts')) {
            return;
        }

        // MySQL: tambah nilai 'paused' ke enum status tanpa menghapus nilai lama.
        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('exam_attempts', 'status')) {
            $row = DB::selectOne("SHOW COLUMNS FROM exam_attempts WHERE Field = 'status'");
            $type = $row->Type ?? ''; // enum('in_progress','submitted','graded')

            if ($type !== '' && ! str_contains($type, "'paused'")) {
                $newType = str_replace("enum('", "enum('paused','", $type); // prepend
                DB::statement("ALTER TABLE exam_attempts MODIFY status {$newType} NOT NULL DEFAULT 'in_progress'");
            }
        }

        Schema::table('exam_attempts', function (Blueprint $table) {
            if (! Schema::hasColumn('exam_attempts', 'paused_at')) {
                $table->timestamp('paused_at')->nullable()->after('submitted_at');
            }

            if (! Schema::hasColumn('exam_attempts', 'paused_seconds')) {
                $table->unsignedInteger('paused_seconds')->default(0)->after('paused_at');
            }

            if (! Schema::hasColumn('exam_attempts', 'resume_count')) {
                $table->unsignedTinyInteger('resume_count')->default(0)->after('paused_seconds');
            }

            if (! Schema::hasColumn('exam_attempts', 'blocked_incident_id')) {
                $table->foreignId('blocked_incident_id')
                    ->nullable()
                    ->after('resume_count')
                    ->constrained('cheating_incidents')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('exam_attempts', 'auto_submitted_reason')) {
                $table->string('auto_submitted_reason', 64)->nullable()->after('blocked_incident_id');
            }

            // Non-MySQL (sqlite/pgsql, dipakai test): jadikan string agar nilai 'paused' sah.
            if (DB::getDriverName() !== 'mysql' && Schema::hasColumn('exam_attempts', 'status')) {
                $table->string('status', 20)->default('in_progress')->change();
            }

            // Middleware global melakukan where(user_id, status) setiap request -> wajib diindeks.
            if (! Schema::hasIndex('exam_attempts', 'exam_attempts_user_status_idx')) {
                $table->index(['user_id', 'status'], 'exam_attempts_user_status_idx');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('exam_attempts')) {
            return;
        }

        // Netralkan baris paused dulu supaya aman bila nilai enum dicabut.
        if (Schema::hasColumn('exam_attempts', 'status')) {
            ExamAttempt::where('status', 'paused')->update(['status' => 'in_progress']);
        }

        // MySQL: cabut nilai 'paused' dari enum.
        if (DB::getDriverName() === 'mysql' && Schema::hasColumn('exam_attempts', 'status')) {
            $row = DB::selectOne("SHOW COLUMNS FROM exam_attempts WHERE Field = 'status'");
            $type = str_replace("'paused',", '', $row->Type ?? '');

            if ($type !== '' && ! str_contains($type, "'paused'")) {
                DB::statement("ALTER TABLE exam_attempts MODIFY status {$type} NOT NULL DEFAULT 'in_progress'");
            }
        }

        // Drop FK dulu sebelum kolom.
        if (Schema::hasColumn('exam_attempts', 'blocked_incident_id')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->dropForeign(['blocked_incident_id']);
            });
        }

        if (Schema::hasIndex('exam_attempts', 'exam_attempts_user_status_idx')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->dropIndex('exam_attempts_user_status_idx');
            });
        }

        $columns = array_values(array_filter(
            ['paused_at', 'paused_seconds', 'resume_count', 'blocked_incident_id', 'auto_submitted_reason'],
            fn (string $column): bool => Schema::hasColumn('exam_attempts', $column)
        ));

        if ($columns !== []) {
            Schema::table('exam_attempts', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
