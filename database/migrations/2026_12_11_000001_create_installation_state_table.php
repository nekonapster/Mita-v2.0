<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installation_state', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('purged_at')->nullable();
        });

        DB::table('installation_state')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_state');
    }
};
