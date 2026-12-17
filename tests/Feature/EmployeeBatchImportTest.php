<?php

namespace Tests\Feature;

use App\Livewire\Rrhh\EmployeeIndex;
use App\Models\Empleado;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class EmployeeBatchImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_importa_fichas_sin_categoria_y_omite_existentes_al_repetir(): void
    {
        $usuario = User::factory()->create();
        $rol = Role::firstOrCreate(['name' => Role::RRHH], ['display_name' => 'RRHH']);
        $usuario->roles()->attach($rol);

        $libro = new Spreadsheet();
        $libro->getActiveSheet()->fromArray([
            ['Nombre', 'Apellidos', 'DNI/NIE', 'Teléfono', 'Correo electrónico'],
            ['Ana', 'Prueba', '98765432a', '612000001', 'ANA@example.org'],
            ['Otra', 'Persona', '98765432A', null, null],
            ['Lucía', null, null, null, null],
        ]);

        $ruta = tempnam(sys_get_temp_dir(), 'mita-xlsx-');
        try {
            (new Xlsx($libro))->save($ruta);
            $contenido = file_get_contents($ruta);

            $componente = Livewire::actingAs($usuario)->test(EmployeeIndex::class);
            foreach ([1 => '1 importados · 1 existentes omitidos', 2 => '0 importados · 2 existentes omitidos'] as $mensaje) {
                $componente->call('abrirImportacion')
                    ->set('archivoEmpleados', UploadedFile::fake()->createWithContent('empleados.xlsx', $contenido))
                    ->call('importarEmpleados')
                    ->assertHasNoErrors()
                    ->assertSee($mensaje)
                    ->assertSee('Fila 4');
            }

            $this->assertDatabaseCount('empleados', 1);
            $this->assertDatabaseHas('empleados', [
                'nombre' => 'Ana', 'dni_nie' => '98765432A', 'email' => 'ana@example.org',
                'categoria_id' => null, 'activo' => true,
            ]);
            $this->assertSame(0, Empleado::sole()->categoriasHabilitadas()->count());
        } finally {
            unlink($ruta);
            $libro->disconnectWorksheets();
        }
    }
}