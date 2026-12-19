<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_conversations_tb', fn (Blueprint $table) => $table->mediumText('transcript')->nullable());
    }

    public function down(): void
    {
        Schema::table('agent_conversations_tb', fn (Blueprint $table) => $table->dropColumn('transcript'));
    }
};
