<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Single-row table holding the kill switch. A table (rather than the
        // cache) so the switch survives a cache flush or a restart.
        Schema::create('trading_states', function (Blueprint $table) {
            $table->id();
            $table->boolean('auto_trading_enabled')->default(true);
            $table->string('disabled_reason')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->date('halted_for_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trading_states');
    }
};
