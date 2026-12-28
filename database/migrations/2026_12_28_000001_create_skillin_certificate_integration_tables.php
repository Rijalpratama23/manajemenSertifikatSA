<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('peserta', function (Blueprint $table): void {
            $table->unsignedBigInteger('lms_skillin_user_id')
                ->nullable()
                ->unique('uq_peserta_lms_skillin_user');
        });

        Schema::create('skillin_programs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('external_program_id')->unique();
            $table->string('name', 255);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('skillin_certificates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('external_certificate_id')->unique();
            $table->unsignedInteger('id_peserta');
            $table->unsignedBigInteger('skillin_program_id');
            $table->date('issued_at');
            $table->timestamps();

            $table->unique(
                ['id_peserta', 'skillin_program_id'],
                'uq_skillin_certificate_participant_program',
            );
            $table->foreign('id_peserta')
                ->references('id_peserta')
                ->on('peserta')
                ->cascadeOnDelete();
            $table->foreign('skillin_program_id')
                ->references('id')
                ->on('skillin_programs')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('skillin_certificates');
        Schema::dropIfExists('skillin_programs');

        Schema::table('peserta', function (Blueprint $table): void {
            $table->dropUnique('uq_peserta_lms_skillin_user');
            $table->dropColumn('lms_skillin_user_id');
        });
    }
};
