<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DangerZoneTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->userWithRole(Role::SUPERADMIN);
        config(['danger-zone.owner_id' => $this->owner->id]);
    }

    public function test_only_configured_superadmin_can_see_or_call_the_danger_zone(): void
    {
        $this->get(route('admin.danger-zone.show'))->assertRedirect(route('login'));
        $this->post(route('admin.danger-zone.update'), ['action' => 'suspender'])->assertRedirect(route('login'));

        foreach ([Role::ADMIN, Role::PLANNER, Role::EMPLOYEE] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->get(route('dashboard'))->assertOk()->assertDontSee('Zona de peligro');
            $this->get(route('admin.danger-zone.show'))->assertForbidden();
            foreach (['suspender', 'reanudar', 'vaciar'] as $action) {
                $this->post(route('admin.danger-zone.update'), $this->payload($action))->assertForbidden();
            }
        }

        $this->actingAs($this->owner)->get(route('dashboard'))->assertSee('Zona de peligro');
        $this->get(route('admin.danger-zone.show'))->assertOk()->assertSee('Instalación activa');
        config(['danger-zone.owner_id' => null]);
        $this->get(route('admin.danger-zone.show'))->assertForbidden();
        $this->post(route('admin.danger-zone.update'), $this->payload('suspender'))->assertForbidden();
        $this->assertDatabaseHas('installation_state', ['id' => 1, 'suspended_at' => null]);
    }

    public function test_owner_can_suspend_and_resume_without_removing_records(): void
    {
        $admin = $this->userWithRole(Role::ADMIN);
        $this->actingAs($this->owner);
        $this->post(route('admin.danger-zone.update'), ['action' => 'suspender', 'password' => 'incorrecta'])
            ->assertSessionHasErrors('password');
        $this->post(route('admin.danger-zone.update'), $this->payload('suspender'))
            ->assertRedirect(route('admin.danger-zone.show'));
        $this->get(route('dashboard'))->assertRedirect(route('admin.danger-zone.show'));
        $this->actingAs($admin)->get(route('dashboard'))->assertStatus(503)
            ->assertSee('MiTa se encuentra en suspensión');
        $this->getJson(route('dashboard'))->assertStatus(503)
            ->assertJsonPath('message', 'MiTa se encuentra en suspensión');
        $this->post(route('default-livewire.update'), [])->assertStatus(503);
        $this->get(route('admin.danger-zone.show'))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        $this->actingAs($this->owner)->post(route('admin.danger-zone.update'), $this->payload('reanudar'))
            ->assertRedirect(route('admin.danger-zone.show'));
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    }

    public function test_purge_requires_suspension_password_and_confirmation_and_preserves_owner_and_roles(): void
    {
        $other = $this->userWithRole(Role::ADMIN);
        $client = \App\Models\Cliente::create(['razon_social' => 'Cliente de prueba']);
        $project = \App\Models\Proyecto::create([
            'cliente_id' => $client->id, 'nombre' => 'Proyecto de prueba', 'fecha_inicio' => '2026-01-01',
        ]);
        DB::table('cierre_economicos')->insert([
            'proyecto_id' => $project->id, 'anio' => 2026, 'mes' => 1, 'cerrado_en' => now(),
            'cerrado_por' => $this->owner->id, 'datos_consolidados' => '{}',
        ]);

        $this->actingAs($this->owner);
        $this->post(route('admin.danger-zone.update'), $this->payload('vaciar'))->assertSessionHasErrors('confirmation');
        $this->post(route('admin.danger-zone.update'), $this->payload('suspender'))->assertSessionHasNoErrors();
        $this->post(route('admin.danger-zone.update'), array_replace($this->payload('vaciar'), ['password' => 'incorrecta']))
            ->assertSessionHasErrors('password');
        $this->post(route('admin.danger-zone.update'), array_replace($this->payload('vaciar'), ['confirmation' => 'otra frase']))
            ->assertSessionHasErrors('confirmation');
        $this->assertDatabaseHas('clientes', ['id' => $client->id]);

        $this->post(route('admin.danger-zone.update'), $this->payload('vaciar'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cierre_economicos', 0);
        $this->assertDatabaseCount('proyectos', 0);
        $this->assertDatabaseCount('clientes', 0);
        $this->assertDatabaseMissing('users', ['id' => $other->id]);
        $this->assertDatabaseHas('roles', ['name' => Role::ADMIN]);
        $this->assertTrue($this->owner->fresh()->isSuperAdmin());
        $this->get(route('admin.danger-zone.show'))->assertOk()->assertSee('Instalación suspendida');
        $this->post(route('admin.danger-zone.update'), $this->payload('reanudar'))->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertOk();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['activo' => true]);
        $user->roles()->attach(Role::firstOrCreate(['name' => $role], ['display_name' => $role]));

        return $user;
    }

    private function payload(string $action): array
    {
        return ['action' => $action, 'password' => 'password', 'confirmation' => 'confirmar vaciado'];
    }
}
