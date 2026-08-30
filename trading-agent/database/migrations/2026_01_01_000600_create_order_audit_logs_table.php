<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_id')->nullable()->constrained()->nullOnDelete();
            $table->string('symbol')->nullable()->index();
            $table->string('broker')->nullable();
            $table->string('action')->index();          // place | modify | cancel | status
            $table->boolean('is_paper')->default(true);
            $table->boolean('successful')->default(false)->index();
            $table->string('message')->nullable();
            $table->json('request')->nullable();
            $table->json('response')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_audit_logs');
    }
};
