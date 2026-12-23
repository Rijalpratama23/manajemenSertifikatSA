<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subot_admin_identity_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('issuer', 255);
            $table->string('subject', 255);
            $table->unsignedInteger('admin_id');
            $table->timestamps();

            $table->unique(['issuer', 'subject']);
            $table->unique('admin_id');
            $table->foreign('admin_id')
                ->references('id_admin')
                ->on('admin')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subot_admin_identity_mappings');
    }
};
