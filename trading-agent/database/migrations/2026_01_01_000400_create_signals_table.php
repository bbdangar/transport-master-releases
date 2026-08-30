<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signals', function (Blueprint $table) {
            $table->id();
            $table->string('symbol')->index();
            $table->string('direction');                 // long | short
            $table->decimal('entry_price', 12, 2);
            $table->decimal('stop_loss', 12, 2);
            $table->decimal('target', 12, 2);
            $table->decimal('confidence', 4, 3)->default(0);
            $table->decimal('rsi', 6, 2)->nullable();
            $table->decimal('volume_ratio', 8, 2)->nullable();
            $table->decimal('range_high', 12, 2)->nullable();
            $table->decimal('range_low', 12, 2)->nullable();
            // generated | queued | executed | skipped | failed
            $table->string('status')->default('generated')->index();
            $table->string('skip_reason')->nullable();
            $table->timestamp('generated_at')->index();
            $table->json('meta')->nullable();
            $table->timestamps();

            // One signal per symbol per candle, so re-scans stay idempotent.
            $table->unique(['symbol', 'generated_at', 'direction'], 'signals_symbol_candle_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signals');
    }
};
