<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_tb', function (Blueprint $table) {
            $table->id('ID');
            $table->foreignId('first_user_id')->constrained('users_tb', 'ID')->restrictOnDelete();
            $table->foreignId('second_user_id')->constrained('users_tb', 'ID')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users_tb', 'ID')->restrictOnDelete();
            $table->unsignedBigInteger('first_read_cursor')->default(0);
            $table->unsignedBigInteger('second_read_cursor')->default(0);
            $table->unsignedBigInteger('last_cursor')->nullable();
            $table->timestamps();
            $table->unique(['first_user_id', 'second_user_id'], 'conversation_pair_unique');
            $table->index(['second_user_id', 'last_cursor']);
            $table->index(['first_user_id', 'last_cursor']);
        });

        Schema::create('message_tb', function (Blueprint $table) {
            $table->id('ID');
            $table->foreignId('conversation_id')->constrained('conversation_tb', 'ID')->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users_tb', 'ID')->restrictOnDelete();
            $table->uuid('request_key');
            $table->text('body');
            $table->timestamp('created_at');
            $table->unique(['conversation_id', 'sender_id', 'request_key'], 'message_request_unique');
            $table->index(['conversation_id', 'ID']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id', 'read_at'], 'notification_recipient_unread');
        });

        Schema::create('workspace_preferences_tb', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users_tb', 'ID')->cascadeOnDelete();
            $table->boolean('calculator')->default(true);
            $table->boolean('chatbot')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_preferences_tb');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('message_tb');
        Schema::dropIfExists('conversation_tb');
    }
};
