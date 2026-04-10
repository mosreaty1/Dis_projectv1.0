<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_limits', function (Blueprint $table) {
            $table->string('identity')->primary();
            $table->unsignedInteger('limit_per_minute')->default(60);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_limits');
    }
};
