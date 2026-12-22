<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subot_sync_checkpoints', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64)->default('management_subot');
            $table->string('stream', 64);
            $table->timestamp('last_committed_watermark')->nullable();
            $table->char('active_run_uuid', 36)->nullable();
            $table->text('active_cursor')->nullable();
            $table->timestamp('active_window_end')->nullable();
            $table->timestamp('last_full_reconcile_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['source_system', 'stream'],
                'uq_subot_checkpoint_source_stream'
            );
            $table->index('active_run_uuid', 'idx_subot_checkpoint_run');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subot_sync_checkpoints');
    }
};
