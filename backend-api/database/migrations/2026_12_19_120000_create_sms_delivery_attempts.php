<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_delivery_attempts_tb', function (Blueprint $table) {
            $table->id('ID');
            $table->string('event', 40);
            $table->unsignedBigInteger('record_id');
            $table->unsignedBigInteger('customer_id');
            $table->string('status', 16);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->timestamp('attempted_at');
            $table->timestamp('finished_at')->nullable();
            $table->unique(['event', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_delivery_attempts_tb');
    }
};

