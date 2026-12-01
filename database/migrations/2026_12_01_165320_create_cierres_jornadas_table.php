<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cierres_jornadas', function (Blueprint $table) {
            $table->id();

            $table->foreignId('empleado_id')
                ->constrained('empleados')
                ->restrictOnDelete();

            $table->date('semana_inicio');

            $table->json('datos_consolidados');

            $table->foreignId('cerrado_por')
                ->constrained('users')
                ->restrictOnDelete();

            $table->timestamp('cerrado_en');

            $table->timestamps();

            $table->unique(
                ['empleado_id', 'semana_inicio'],
                'cierre_jornada_empleado_semana_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cierres_jornadas');
    }
};
