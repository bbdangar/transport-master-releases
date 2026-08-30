<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('signal_id')->nullable()->constrained()->nullOnDelete();
            $table->string('symbol')->index();
            $table->string('instrument_key')->nullable();
            $table->string('side');                       // BUY | SELL
            $table->unsignedInteger('quantity');
            $table->decimal('entry_price', 12, 2)->nullable();
            $table->decimal('exit_price', 12, 2)->nullable();
            $table->decimal('stop_loss', 12, 2)->nullable();
            $table->decimal('target', 12, 2)->nullable();
            $table->decimal('pnl', 14, 2)->default(0);
            // pending | open | closed | rejected | cancelled
            $table->string('status')->default('pending')->index();
            $table->string('broker_order_id')->nullable()->index();
            $table->string('exit_order_id')->nullable();
            $table->string('exit_reason')->nullable();
            $table->boolean('is_paper')->default(true)->index();
            $table->timestamp('placed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trades');
    }
};
