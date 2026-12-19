<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_communications_tb', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('event_key', 120)->unique();
            $table->string('kind', 40);
            $table->unsignedBigInteger('booking_id')->index();
            $table->unsignedBigInteger('customer_id')->index();
            $table->text('recipient')->nullable();
            $table->longText('snapshot');
            $table->string('status', 20)->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('failure_code', 80)->nullable();
            $table->string('provider_reference', 255)->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('verification_hash', 64)->unique();
            $table->text('verification_token');
            $table->dateTime('verification_expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('access_hash', 64)->nullable();
            $table->dateTime('access_expires_at')->nullable();
            $table->timestamp('access_requested_at')->nullable();
            $table->boolean('access_pending')->default(false);
            $table->string('pdf_path')->nullable();
            $table->longText('pdf_payload')->nullable();
            $table->string('pdf_checksum', 64)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_communications_tb');
    }
};
