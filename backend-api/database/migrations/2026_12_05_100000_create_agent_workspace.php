<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_preferences_tb', fn (Blueprint $table) => $table->boolean('agent')->default(false));
        Schema::create('agent_conversations_tb', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users_tb', 'ID')->cascadeOnDelete();
            $table->text('report')->nullable();
            $table->text('customer_draft')->nullable();
            $table->timestamp('expires_at')->index();
        });
        Schema::create('agent_actions_tb', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained('agent_conversations_tb')->cascadeOnDelete();
            $table->string('status', 20);
            $table->text('payload')->nullable();
            $table->string('reference')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_actions_tb');
        Schema::dropIfExists('agent_conversations_tb');
        Schema::table('workspace_preferences_tb', fn (Blueprint $table) => $table->dropColumn('agent'));
    }
};
