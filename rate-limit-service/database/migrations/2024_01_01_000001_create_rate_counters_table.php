<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_counters', function (Blueprint $table) {
            $table->id();
            $table->string('identity');
            $table->timestamp('window_start');
            $table->unsignedInteger('count')->default(0);

            $table->unique(['identity', 'window_start']);
            $table->index('identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_counters');
    }
};
