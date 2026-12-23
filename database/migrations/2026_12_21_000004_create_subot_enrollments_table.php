<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subot_enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64)->default('management_subot');
            $table->unsignedInteger('id_peserta')->nullable();
            $table->char('student_external_id', 36);
            $table->string('enrollment_type', 20);
            $table->unsignedBigInteger('external_enrollment_id');
            $table->unsignedBigInteger('source_reference_id');
            $table->unsignedBigInteger('external_program_id');
            $table->unsignedBigInteger('external_level_id')->nullable();
            $table->unsignedBigInteger('external_class_id')->nullable();
            $table->string('status_sumber', 50);
            $table->date('tanggal_mulai')->nullable();
            $table->date('tanggal_berakhir')->nullable();
            $table->timestamp('enrollment_updated_at')->nullable();
            $table->timestamp('membership_updated_at')->nullable();
            $table->timestamp('subscription_updated_at')->nullable();
            $table->timestamp('sumber_diubah_pada')->nullable();
            $table->boolean('relation_valid')->default(true);
            $table->char('content_hash', 64)->nullable();
            $table->timestamp('disinkronkan_pada')->nullable();
            $table->timestamps();

            $table->unique(
                ['source_system', 'enrollment_type', 'external_enrollment_id'],
                'uq_subot_enroll_source_type_id'
            );
            $table->index(
                ['source_system', 'student_external_id'],
                'idx_subot_enroll_source_student'
            );
            $table->index(
                ['external_program_id', 'external_level_id'],
                'idx_subot_enroll_program_level'
            );
            $table->foreign('id_peserta', 'fk_subot_enroll_peserta')
                ->references('id_peserta')
                ->on('peserta')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subot_enrollments');
    }
};
