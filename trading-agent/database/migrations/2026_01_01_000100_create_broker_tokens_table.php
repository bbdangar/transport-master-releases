<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broker_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('broker')->index();
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->string('user_identifier')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broker_tokens');
    }
};
