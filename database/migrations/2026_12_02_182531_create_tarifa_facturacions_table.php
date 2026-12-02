<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarifas_facturacion', function (Blueprint $table) {
            $table->id();

            $table->foreignId('proyecto_id')
                ->constrained('proyectos')
                ->restrictOnDelete();

            $table->foreignId('actividad_id')
                ->constrained('actividades')
                ->restrictOnDelete();

            $table->rawColumn(
                'precio_hora',
                'decimal(10,2) check (precio_hora >= 0)'
            );

            $table->enum('modalidad', [
                'horas_planificadas',
                'horas_reales',
            ]);

            $table->date('fecha_inicio');

            $table->rawColumn(
                'fecha_fin',
                'date check (fecha_fin IS NULL OR fecha_fin >= fecha_inicio)'
            )->nullable();

            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->index([
                'proyecto_id',
                'actividad_id',
                'fecha_inicio',
                'fecha_fin',
            ], 'tarifas_facturacion_vigencia_index');
        });

        // Protección de solapamientos en SQLite.
        if (DB::getDriverName() === 'sqlite') {
            foreach (['INSERT', 'UPDATE'] as $evento) {
                $nombre = 'tarifas_facturacion_no_solapamiento_'
                    . strtolower($evento);

                $excluirPropiaTarifa = $evento === 'UPDATE'
                    ? 'AND tarifa.id != OLD.id'
                    : '';

                DB::unprepared("
                    CREATE TRIGGER {$nombre}
                    BEFORE {$evento} ON tarifas_facturacion
                    FOR EACH ROW
                    WHEN EXISTS (
                        SELECT 1
                        FROM tarifas_facturacion AS tarifa
                        WHERE tarifa.proyecto_id = NEW.proyecto_id
                          AND tarifa.actividad_id = NEW.actividad_id
                          {$excluirPropiaTarifa}
                          AND (
                              tarifa.fecha_fin IS NULL
                              OR date(tarifa.fecha_fin) >= date(NEW.fecha_inicio)
                          )
                          AND (
                              NEW.fecha_fin IS NULL
                              OR date(NEW.fecha_fin) >= date(tarifa.fecha_inicio)
                          )
                    )
                    BEGIN
                        SELECT RAISE(
                            ABORT,
                            'Existe una tarifa de facturacion solapada'
                        );
                    END;
                ");
            }
        }

        // Protección de solapamientos en PostgreSQL.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'CREATE EXTENSION IF NOT EXISTS btree_gist'
            );

            DB::statement("
                ALTER TABLE tarifas_facturacion
                ADD CONSTRAINT tarifas_facturacion_no_solapamiento
                EXCLUDE USING gist (
                    proyecto_id WITH =,
                    actividad_id WITH =,
                    daterange(fecha_inicio, fecha_fin, '[]') WITH &&
                )
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tarifas_facturacion');
    }
    
};
