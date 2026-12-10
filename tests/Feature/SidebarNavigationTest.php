<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrador_tiene_un_solo_enlace_a_control_de_horas(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);

        $respuesta = $this->actingAs($admin)
            ->get(route('dashboard'));

        $respuesta->assertOk();

        $enlace = 'href="' . route('horas.validacion') . '"';
        $this->assertSame(
            2,
            substr_count($respuesta->getContent(), $enlace),
            'Debe existir un enlace en el menú y otro como acceso rápido del dashboard.'
        );
    }

    public function test_el_menu_despliega_el_modulo_de_la_pagina_activa(): void
    {
        $rol = Role::firstOrCreate(
            ['name' => Role::ADMIN],
            ['display_name' => 'Administrador']
        );

        $admin = User::factory()->create();
        $admin->roles()->attach($rol->id);
        $this->actingAs($admin);

        foreach (['dashboard' => false, 'horas.validacion' => true] as $ruta => $abierto) {
            $respuesta = $this->get(route($ruta))->assertOk();
            $documento = new \DOMDocument();
            $documento->loadHTML('<?xml encoding="UTF-8">' . $respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($documento);
            $modulos = $xpath->query('//aside/nav/details');
            $rrhh = $xpath->query('//aside/nav/details[.//a[contains(@href, "/rrhh/empleados")]]')->item(0);

            $this->assertCount(6, $modulos);
            $this->assertInstanceOf(\DOMElement::class, $rrhh);
            $this->assertSame($abierto, $rrhh->hasAttribute('open'));
            $this->assertSame($abierto ? 1 : 0, $xpath->query('//aside/nav/details[@open]')->length);
        }
    }
}
