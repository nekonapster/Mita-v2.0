<?php

namespace App\Services;

use App\Models\Empleado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Reader\Exception as ReaderException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

class EmployeeBatchImport
{
    public function importar(string $ruta): array
    {
        $reader = new Xlsx();
        $reader->setReadDataOnly(true);

        try {
            $hoja = $reader->listWorksheetInfo($ruta)[0] ?? null;
            if (!$hoja || $hoja['totalRows'] > 2001 || $hoja['totalColumns'] > 30) {
                throw new InvalidArgumentException('La primera hoja debe tener como máximo 2.000 filas de empleados y 30 columnas.');
            }
            $reader->setLoadSheetsOnly($hoja['worksheetName']);
            $libro = $reader->load($ruta);
        } catch (ReaderException $e) {
            throw new InvalidArgumentException('No se pudo leer el archivo Excel. Revisá que sea un .xlsx válido.', previous: $e);
        }

        try {
            $filas = $libro->getSheet(0)->toArray(null, false, false);
        } finally {
            $libro->disconnectWorksheets();
        }

        $alias = [
            'nombre' => 'nombre', 'apellidos' => 'apellidos', 'dni' => 'dni_nie',
            'nie' => 'dni_nie', 'dninie' => 'dni_nie', 'telefono' => 'telefono',
            'correo' => 'email', 'correoelectronico' => 'email', 'email' => 'email', 'mail' => 'email',
        ];
        $columnas = [];
        foreach (array_shift($filas) ?? [] as $indice => $titulo) {
            $clave = preg_replace('/[^a-z]/', '', Str::lower(Str::ascii((string) $titulo)));
            if (isset($alias[$clave])) {
                $columnas[$alias[$clave]] = $indice;
            }
        }

        if (!isset($columnas['nombre'], $columnas['apellidos'])) {
            throw new InvalidArgumentException('La primera fila debe incluir las columnas Nombre y Apellidos.');
        }

        return DB::transaction(function () use ($filas, $columnas) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('LOCK TABLE empleados IN SHARE ROW EXCLUSIVE MODE');
            }

            $existentes = Empleado::get(['nombre', 'apellidos', 'dni_nie', 'email']);
            $documentos = $existentes->pluck('dni_nie')->filter()->map(fn ($dni) => Str::upper(trim($dni)))->flip()->all();
            $correos = $existentes->pluck('email')->filter()->map(fn ($email) => Str::lower(trim($email)))->flip()->all();
            $nombres = $existentes->map(fn (Empleado $empleado) =>
                Str::lower(Str::squish($empleado->nombre.' '.$empleado->apellidos))
            )->flip()->all();

            $importados = $omitidos = 0;
            $errores = [];
            foreach ($filas as $indice => $fila) {
                $datos = [];
                foreach ($columnas as $campo => $columna) {
                    $valor = trim((string) ($fila[$columna] ?? ''));
                    $datos[$campo] = $valor === '' ? null : $valor;
                }

                if (!array_filter($datos, fn ($valor) => $valor !== null)) {
                    continue;
                }

                $dni = Str::upper($datos['dni_nie'] ?? '');
                $email = Str::lower($datos['email'] ?? '');
                $nombre = Str::lower(Str::squish($datos['nombre'].' '.$datos['apellidos']));
                if (($dni !== '' && isset($documentos[$dni]))
                    || ($email !== '' && isset($correos[$email]))
                    || ($dni === '' && $email === '' && isset($nombres[$nombre]))) {
                    $omitidos++;
                    continue;
                }

                $validador = Validator::make($datos, [
                    'nombre' => 'required|string|max:100|not_regex:/^=/',
                    'apellidos' => 'required|string|max:100|not_regex:/^=/',
                    'dni_nie' => 'nullable|string|max:20|not_regex:/^=/',
                    'telefono' => 'nullable|string|max:30|not_regex:/^=/',
                    'email' => 'nullable|email|max:150',
                ]);

                if ($validador->fails()) {
                    $errores[] = 'Fila '.($indice + 2).'. '.$validador->errors()->first();
                    continue;
                }

                Empleado::create([
                    ...$datos,
                    'dni_nie' => $dni !== '' ? $dni : null,
                    'email' => $email !== '' ? $email : null,
                    'activo' => true,
                ]);

                $documentos[$dni] = $correos[$email] = $nombres[$nombre] = true;
                $importados++;
            }

            return compact('importados', 'omitidos', 'errores');
        });
    }
}