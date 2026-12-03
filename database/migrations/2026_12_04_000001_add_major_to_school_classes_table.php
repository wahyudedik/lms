<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('school_classes')) {
            return;
        }

        if (Schema::hasColumn('school_classes', 'major')) {
            return;
        }

        Schema::table('school_classes', function (Blueprint $table) {
            // Nullable: data lama tidak punya jurusan; kolom wajib akan
            // memaksa backfill manual sebelum migrasi bisa jalan.
            $table->string('major', 100)->nullable()->after('name')->index();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('school_classes') || !Schema::hasColumn('school_classes', 'major')) {
            return;
        }

        Schema::table('school_classes', function (Blueprint $table) {
            $table->dropIndex(['major']);
            $table->dropColumn('major');
        });
    }
};
