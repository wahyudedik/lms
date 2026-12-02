<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom konfigurasi anti-cheat baru pada tabel exams.
     */
    public function up(): void
    {
        if (! Schema::hasTable('exams')) {
            return;
        }

        Schema::table('exams', function (Blueprint $table) {
            if (! Schema::hasColumn('exams', 'max_multiple_screens')) {
                $table->unsignedTinyInteger('max_multiple_screens')
                    ->default(2)
                    ->after('detect_multiple_screens');
            }

            // Override granular (future). null = pakai kolom individual (backward-compatible).
            if (! Schema::hasColumn('exams', 'anti_cheat_policy')) {
                $table->json('anti_cheat_policy')->nullable()->after('block_keys_and_copy');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('exams')) {
            return;
        }

        $columns = array_values(array_filter(
            ['max_multiple_screens', 'anti_cheat_policy'],
            fn (string $column): bool => Schema::hasColumn('exams', $column)
        ));

        if ($columns === []) {
            return;
        }

        Schema::table('exams', function (Blueprint $table) use ($columns) {
            $table->dropColumn($columns);
        });
    }
};
