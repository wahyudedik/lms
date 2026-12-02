<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah audit pause/resume pada tabel cheating_incidents.
     */
    public function up(): void
    {
        if (! Schema::hasTable('cheating_incidents')) {
            return;
        }

        Schema::table('cheating_incidents', function (Blueprint $table) {
            if (! Schema::hasColumn('cheating_incidents', 'paused_at')) {
                $table->timestamp('paused_at')->nullable()->after('blocked_at');
            }

            if (! Schema::hasColumn('cheating_incidents', 'resumed_at')) {
                $table->timestamp('resumed_at')->nullable()->after('resolved_at');
            }

            if (! Schema::hasColumn('cheating_incidents', 'resumed_by')) {
                $table->foreignId('resumed_by')
                    ->nullable()
                    ->after('resumed_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('cheating_incidents')) {
            return;
        }

        if (Schema::hasColumn('cheating_incidents', 'resumed_by')) {
            Schema::table('cheating_incidents', function (Blueprint $table) {
                $table->dropForeign(['resumed_by']);
            });
        }

        $columns = array_values(array_filter(
            ['paused_at', 'resumed_at', 'resumed_by'],
            fn (string $column): bool => Schema::hasColumn('cheating_incidents', $column)
        ));

        if ($columns === []) {
            return;
        }

        Schema::table('cheating_incidents', function (Blueprint $table) use ($columns) {
            $table->dropColumn($columns);
        });
    }
};
