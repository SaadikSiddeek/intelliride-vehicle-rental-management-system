<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_actions_tb', fn (Blueprint $table) => $table->string('tool', 30)->default('customer_form'));
        Schema::create('agent_messages_tb', function (Blueprint $table) {
            $table->bigIncrements('sequence');
            $table->uuid('id')->unique();
            $table->foreignUuid('conversation_id')->constrained('agent_conversations_tb')->cascadeOnDelete();
            $table->mediumText('payload');
            $table->index(['conversation_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_messages_tb');
        Schema::table('agent_actions_tb', fn (Blueprint $table) => $table->dropColumn('tool'));
    }
};
