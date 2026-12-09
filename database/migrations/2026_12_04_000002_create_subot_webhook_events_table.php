<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subot_webhook_events', function (Blueprint $table) {
            $table->uuid('event_id')->primary();
            $table->string('event_type', 80);
            $table->timestamp('received_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subot_webhook_events');
    }
};
