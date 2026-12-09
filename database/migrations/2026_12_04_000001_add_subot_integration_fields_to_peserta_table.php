<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('peserta', function (Blueprint $table) {
            $table->uuid('id_eksternal')->nullable()->unique()->after('id_peserta');
            $table->string('sumber', 20)->default('manual')->after('nis');
            $table->string('status_sumber', 50)->nullable()->after('sumber');
            $table->boolean('terdaftar_kursus')->default(false)->after('status_sumber');
            $table->timestamp('disinkronkan_pada')->nullable()->after('terdaftar_kursus');
            $table->timestamp('sumber_diubah_pada')->nullable()->after('disinkronkan_pada');
            $table->string('nis', 32)->nullable()->change();
        });
    }

    public function down(): void
    {
        $nonNumericNis = DB::table('peserta')
            ->whereNotNull('nis')
            ->pluck('nis')
            ->first(fn ($nis) => (
                preg_match('/^\d+$/D', (string) $nis) !== 1
                || strlen((string) $nis) > 20
                || (
                    strlen((string) $nis) === 20
                    && strcmp((string) $nis, '18446744073709551615') > 0
                )
            ));

        if ($nonNumericNis !== null) {
            throw new RuntimeException('NIS di luar rentang UNSIGNED BIGINT harus diperbaiki sebelum migrasi ini dapat dibatalkan.');
        }

        $nisWithLeadingZero = DB::table('peserta')
            ->whereNotNull('nis')
            ->pluck('nis')
            ->first(fn ($nis) => strlen((string) $nis) > 1 && str_starts_with((string) $nis, '0'));

        if ($nisWithLeadingZero !== null) {
            throw new RuntimeException('NIS dengan angka nol di depan harus diperbaiki sebelum migrasi ini dapat dibatalkan.');
        }

        Schema::table('peserta', function (Blueprint $table) {
            $table->dropUnique(['id_eksternal']);
            $table->dropColumn([
                'id_eksternal',
                'sumber',
                'status_sumber',
                'terdaftar_kursus',
                'disinkronkan_pada',
                'sumber_diubah_pada',
            ]);
            $table->unsignedBigInteger('nis')->nullable()->change();
        });
    }
};
