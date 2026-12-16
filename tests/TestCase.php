<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function csvJornadasConDetalle(string $csv, array $valores = [], string $diferenciaPlan = '0,00', string $retribuidas = '0,00', string $bolsa = '0,00'): string
    {
        $columnas = [];
        foreach (['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'] as $dia) {
            foreach (['planificadas', 'validadas', 'pendientes', 'ausencia retribuida sin descuento', 'descuento de bolsa'] as $concepto) {
                $columnas[] = '"' . $dia . ' ' . $concepto . '"';
            }
        }

        $filas = explode("\n", rtrim($csv, "\n"));
        $filas[0] .= ';' . implode(';', [
            ...$columnas, '"Planificación menos contrato"', '"Total ausencia retribuida sin descuento"', '"Movimiento de bolsa por incidencias"',
        ]);

        if (isset($filas[1])) {
            $dias = array_replace(array_fill(0, 35, '0,00'), $valores);
            $filas[1] .= ';' . implode(';', [...$dias, $diferenciaPlan, $retribuidas, $bolsa]);
        }

        return implode("\n", $filas) . "\n";
    }
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app->make('db')->connection();

        $driver = $connection->getDriverName();
        $database = $connection->getDatabaseName();

        // Permitir las pruebas habituales en SQLite en memoria.
        if ($driver === 'sqlite' && $database === ':memory:') {
            return $app;
        }

        // Permitir exclusivamente la base PostgreSQL de pruebas.
        if ($driver === 'pgsql') {
            $databaseReal = $connection
                ->selectOne('SELECT current_database() AS nombre')
                ->nombre;

            $host = $connection->getConfig('host');

            if ($databaseReal === 'mita_testing' && $host === 'pgsql') {
                return $app;
            }
        }

        throw new RuntimeException(
            "SEGURIDAD MiTa: pruebas bloqueadas. " .
            "Conexión: {$driver}, base de datos: {$database}. " .
            "Solo se permite SQLite en memoria o PostgreSQL mita_testing."
        );
    }
}
