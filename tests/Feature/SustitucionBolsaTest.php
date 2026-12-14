<?php

namespace Tests\Feature;

use App\Models\Ausencia;
use App\Models\Categoria;
use App\Models\Contrato;
use App\Models\Empleado;
use App\Models\Sustitucion;
use App\Services\JornadaSemanalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SustitucionBolsaTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_sustitucion_aprobada_debita_la_bolsa_solo_en_la_modalidad_de_descuento(): void
    {
        $categoria = Categoria::create(['nombre' => 'Socorrismo', 'codigo' => 'SOC']);
        $empleado = Empleado::create([
            'nombre' => 'Persona', 'apellidos' => 'Sustituida', 'categoria_id' => $categoria->id, 'activo' => true,
        ]);
        $sustituto = Empleado::create([
            'nombre' => 'Persona', 'apellidos' => 'Sustituta', 'categoria_id' => $categoria->id, 'activo' => true,
        ]);
        Contrato::create([
            'empleado_id' => $empleado->id, 'tipo_contrato' => 'Indefinido',
            'fecha_inicio' => '2026-01-01', 'jornada_semanal_horas' => 1,
        ]);
        $ausencia = Ausencia::create([
            'empleado_id' => $empleado->id, 'tipo' => Ausencia::TIPO_PERMISO,
            'fecha_hora_inicio' => '2026-06-15 08:00:00', 'fecha_hora_fin' => '2026-06-15 09:00:00',
            'estado' => Ausencia::ESTADO_PENDIENTE,
        ]);
        $sustitucion = Sustitucion::create([
            'ausencia_id' => $ausencia->id, 'modalidad_pago' => Sustitucion::PAGO_EMPRESA,
        ]);
        $sustitucion->tramos()->create([
            'empleado_id' => $sustituto->id, 'inicio' => '2026-06-15 08:00:00', 'fin' => '2026-06-15 09:00:00',
        ]);

        $jornadas = app(JornadaSemanalService::class);
        $semana = '2026-06-15';
        $this->assertEquals(0, $jornadas->calcular($empleado, $semana)['horas_ausencia_cubiertas_empresa']);

        $ausencia->update(['estado' => Ausencia::ESTADO_APROBADA]);
        $this->assertEquals(5, $jornadas->calcularAcumulado($empleado, $semana, $semana, 5)['saldo_final']);
        $sustitucion->update(['modalidad_pago' => Sustitucion::PAGO_EMPRESA_DESCUENTO_HORAS]);

        $this->assertEquals(4, $jornadas->calcularAcumulado($empleado, $semana, $semana, 5)['saldo_final']);
        $this->assertEquals(-1, $jornadas->calcularAcumulado($empleado, $semana, $semana)['saldo_final']);
        $this->assertEquals(0, $jornadas->calcular($empleado, $semana)['horas_validadas']);
        $this->assertEquals(0, $jornadas->calcular($sustituto, $semana)['horas_descuento_bolsa_sustitucion']);
    }
}
