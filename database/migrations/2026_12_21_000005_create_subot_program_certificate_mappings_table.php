<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        $mappingLevelExpression = $driver === 'sqlite'
            ? "CASE WHEN external_level_id IS NULL THEN 'N' ELSE 'L:' || CAST(external_level_id AS TEXT) END"
            : "CASE WHEN external_level_id IS NULL THEN 'N' ELSE CONCAT('L:', external_level_id) END";

        Schema::create('subot_program_certificate_mappings', function (Blueprint $table) use ($mappingLevelExpression) {
            $table->id();
            $table->string('source_system', 64)->default('management_subot');
            $table->unsignedBigInteger('external_program_id');
            $table->unsignedBigInteger('external_level_id')->nullable();
            $table->unsignedInteger('id_jenis');
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            $table->string('mapping_level_key', 22)
                ->storedAs($mappingLevelExpression);

            $table->unique(
                ['source_system', 'external_program_id', 'mapping_level_key'],
                'uq_subot_mapping_source_program_level'
            );
            $table->index(
                ['source_system', 'external_program_id', 'external_level_id', 'aktif'],
                'idx_subot_mapping_lookup'
            );
            $table->foreign('id_jenis', 'fk_subot_mapping_jenis')
                ->references('id_jenis')
                ->on('jenis_sertifikat')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subot_program_certificate_mappings');
    }
};
