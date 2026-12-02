<?php

namespace Tests\Feature;

use App\Models\Actividad;
use App\Models\Cliente;
use App\Models\Proyecto;
use App\Models\TarifaFacturacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TarifaFacturacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_se_puede_registrar_una_tarifa_de_facturacion_por_proyecto_y_actividad(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $tarifa = TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => 'horas_reales',
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => null,
            'observaciones' => 'Tarifa contractual de socorrismo',
        ]);

        $tarifa->refresh();

        $this->assertDatabaseHas('tarifas_facturacion', [
            'id' => $tarifa->id,
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => 'horas_reales',
            'fecha_fin' => null,
        ]);

        $this->assertEquals($proyecto->id, $tarifa->proyecto->id);
        $this->assertEquals($actividad->id, $tarifa->actividad->id);

        $this->assertSame('22.50', $tarifa->precio_hora);
        $this->assertSame('horas_reales', $tarifa->modalidad);
        $this->assertSame('2026-11-01', $tarifa->fecha_inicio->format('Y-m-d'));
        $this->assertNull($tarifa->fecha_fin);
    }
    public function test_no_se_puede_registrar_una_modalidad_de_facturacion_invalida(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => 'modalidad_inexistente',
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => null,
        ]);
    }
    public function test_no_se_puede_registrar_una_tarifa_de_facturacion_negativa(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => -22.50,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => null,
        ]);
    }
    public function test_no_se_puede_registrar_una_tarifa_con_fechas_invertidas(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-11-30',
            'fecha_fin' => '2026-11-01',
        ]);
    }
    public function test_no_se_pueden_solapar_tarifas_del_mismo_proyecto_y_actividad(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => '2026-11-30',
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 25.00,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-11-15',
            'fecha_fin' => '2026-12-31',
        ]);
    }
    public function test_no_se_puede_solapar_una_tarifa_con_vigencia_indefinida(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-11-01',
            'fecha_fin' => null,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 25.00,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2027-01-01',
            'fecha_fin' => null,
        ]);
    }
    public function test_se_pueden_registrar_tarifas_con_periodos_consecutivos(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $tarifaAnterior = TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
        ]);

        $tarifaNueva = TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 25.00,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2027-01-01',
            'fecha_fin' => null,
        ]);

        $this->assertDatabaseCount('tarifas_facturacion', 2);

        $this->assertSame(
            '22.50',
            $tarifaAnterior->refresh()->precio_hora
        );

        $this->assertSame(
            '25.00',
            $tarifaNueva->refresh()->precio_hora
        );
    }
    public function test_no_se_puede_modificar_una_tarifa_provocando_un_solapamiento(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
        ]);

        $tarifaNueva = TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 25.00,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2027-01-01',
            'fecha_fin' => null,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        $tarifaNueva->update([
            'fecha_inicio' => '2026-12-15',
        ]);
    }
    public function test_se_puede_modificar_una_tarifa_sin_provocar_solapamientos(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $tarifa = TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => null,
        ]);

        $tarifa->update([
            'precio_hora' => 24.00,
            'fecha_fin' => '2026-12-31',
        ]);

        $tarifa->refresh();

        $this->assertSame('24.00', $tarifa->precio_hora);

        $this->assertSame(
            '2026-12-31',
            $tarifa->fecha_fin->format('Y-m-d')
        );

        $this->assertDatabaseCount('tarifas_facturacion', 1);
    }
    public function test_se_puede_resolver_la_tarifa_vigente_para_una_fecha(): void
    {
        $cliente = Cliente::create([
            'razon_social' => 'Ayuntamiento de Pruebas',
        ]);

        $proyecto = Proyecto::create([
            'cliente_id' => $cliente->id,
            'nombre' => 'Servicios deportivos',
            'fecha_inicio' => '2026-01-01',
        ]);

        $actividad = Actividad::create([
            'nombre' => 'Socorrismo',
            'activo' => true,
        ]);

        $tarifaAnterior = TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 22.50,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_REALES,
            'fecha_inicio' => '2026-01-01',
            'fecha_fin' => '2026-12-31',
        ]);

        $tarifaNueva = TarifaFacturacion::create([
            'proyecto_id' => $proyecto->id,
            'actividad_id' => $actividad->id,
            'precio_hora' => 25.00,
            'modalidad' => TarifaFacturacion::MODALIDAD_HORAS_PLANIFICADAS,
            'fecha_inicio' => '2027-01-01',
            'fecha_fin' => null,
        ]);

        $resultadoAnterior = TarifaFacturacion::resolverVigente(
            $proyecto->id,
            $actividad->id,
            '2026-12-31'
        );

        $resultadoNuevo = TarifaFacturacion::resolverVigente(
            $proyecto->id,
            $actividad->id,
            '2027-01-01'
        );

        $this->assertSame(
            $tarifaAnterior->id,
            $resultadoAnterior->id
        );

        $this->assertSame('22.50', $resultadoAnterior->precio_hora);

        $this->assertSame(
            $tarifaNueva->id,
            $resultadoNuevo->id
        );

        $this->assertSame('25.00', $resultadoNuevo->precio_hora);

        $this->assertSame(
            TarifaFacturacion::MODALIDAD_HORAS_PLANIFICADAS,
            $resultadoNuevo->modalidad
        );

        $this->assertNull(
            TarifaFacturacion::resolverVigente(
                $proyecto->id,
                $actividad->id,
                '2025-12-31'
            )
        );
    }
}
