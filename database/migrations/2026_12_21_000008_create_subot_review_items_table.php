<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subot_review_items', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64)->default('management_subot');
            $table->unsignedBigInteger('sync_run_id')->nullable();
            $table->string('stream', 64);
            $table->string('issue_code', 80);
            $table->string('severity', 20);
            $table->string('entity_type', 30);
            $table->string('external_entity_id', 255)->nullable();
            $table->string('conflicting_external_id', 255)->nullable();
            $table->string('field_name', 100)->nullable();
            $table->unsignedInteger('actual_length')->nullable();
            $table->unsignedInteger('max_allowed_length')->nullable();
            $table->char('value_sha256', 64)->nullable();
            $table->json('metadata_json')->nullable();
            $table->string('status', 30)->default('open');
            $table->text('resolution_note')->nullable();
            $table->unsignedInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('first_seen_at')->useCurrent();
            $table->timestamp('last_seen_at')->useCurrent();
            $table->unsignedInteger('occurrence_count')->default(1);
            $table->timestamps();

            $table->index(
                ['status', 'issue_code', 'stream'],
                'idx_subot_review_status_issue_stream'
            );
            $table->index(
                ['source_system', 'stream'],
                'idx_subot_review_source_stream'
            );
            $table->foreign('sync_run_id', 'fk_subot_review_sync_run')
                ->references('id')
                ->on('subot_sync_runs')
                ->restrictOnDelete();
            $table->foreign('resolved_by', 'fk_subot_review_resolver')
                ->references('id_admin')
                ->on('admin')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subot_review_items');
    }
};
