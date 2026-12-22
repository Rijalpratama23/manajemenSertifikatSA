<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subot_programs', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64)->default('management_subot');
            $table->unsignedBigInteger('external_program_id');
            $table->string('name', 255);
            $table->timestamp('sumber_diubah_pada')->nullable();
            $table->timestamp('disinkronkan_pada')->nullable();
            $table->timestamps();

            $table->unique(
                ['source_system', 'external_program_id'],
                'uq_subot_program_source_id'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subot_programs');
    }
};
