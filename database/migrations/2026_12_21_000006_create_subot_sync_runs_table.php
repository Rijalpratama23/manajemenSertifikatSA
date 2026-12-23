<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subot_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->char('run_uuid', 36);
            $table->string('source_system', 64)->default('management_subot');
            $table->string('stream', 64);
            $table->string('mode', 20);
            $table->string('status', 20);
            $table->timestamp('window_start')->nullable();
            $table->timestamp('window_end')->nullable();
            $table->unsignedInteger('pages_processed')->default(0);
            $table->unsignedInteger('records_received')->default(0);
            $table->unsignedInteger('records_upserted')->default(0);
            $table->unsignedInteger('records_flagged')->default(0);
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('finished_at')->nullable();
            $table->text('error_summary')->nullable();
            $table->timestamps();

            $table->unique('run_uuid', 'uq_subot_sync_run_uuid');
            $table->index(
                ['source_system', 'stream', 'status'],
                'idx_subot_sync_source_stream_status'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subot_sync_runs');
    }
};
