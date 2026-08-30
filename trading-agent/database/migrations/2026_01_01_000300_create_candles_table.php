<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candles', function (Blueprint $table) {
            $table->id();
            $table->string('symbol')->index();
            $table->string('interval')->index();
            $table->timestamp('opened_at');
            $table->decimal('open', 12, 2);
            $table->decimal('high', 12, 2);
            $table->decimal('low', 12, 2);
            $table->decimal('close', 12, 2);
            $table->unsignedBigInteger('volume')->default(0);
            $table->timestamps();

            $table->unique(['symbol', 'interval', 'opened_at']);
            $table->index(['symbol', 'interval', 'opened_at'], 'candles_series_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candles');
    }
};
