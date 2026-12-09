<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empleados', function (Blueprint $table) {
            $table->string('mitaclock_ref', 100)->nullable()->unique();
        });

        Schema::create('mitaclock_events', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('clock_employee_id', 36);
            $table->timestamp('occurred_at');
            $table->json('payload');
            $table->foreignId('registro_hora_id')->nullable()->constrained('registros_horas')->nullOnDelete();
            $table->index(['clock_employee_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitaclock_events');
        Schema::table('empleados', function (Blueprint $table) {
            $table->dropUnique(['mitaclock_ref']);
            $table->dropColumn('mitaclock_ref');
        });
    }
};
