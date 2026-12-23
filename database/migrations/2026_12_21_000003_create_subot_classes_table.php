<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subot_classes', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64)->default('management_subot');
            $table->unsignedBigInteger('external_class_id');
            $table->string('name', 255);
            $table->timestamp('sumber_diubah_pada')->nullable();
            $table->timestamp('disinkronkan_pada')->nullable();
            $table->timestamps();

            $table->unique(
                ['source_system', 'external_class_id'],
                'uq_subot_class_source_id'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subot_classes');
    }
};
