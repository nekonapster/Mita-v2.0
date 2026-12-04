<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Route;
use Illuminate\Session\TokenMismatchException;
use Tests\TestCase;

class ExpiredLoginSessionTest extends TestCase
{
    public function test_login_con_token_csrf_caducado_redirige_al_login(): void
    {
        Route::post('/login', function () {
            throw new TokenMismatchException();
        })->middleware('web');

        $response = $this->post('/login', [
            '_token' => 'token-caducado',
        ]);

        $response->assertRedirect(route('login'));

        $response->assertSessionHas(
            'session_expired',
            'Tu sesión ha caducado. Por favor, vuelve a iniciar sesión.'
        );

        $this->assertGuest();
    }

    public function test_login_muestra_aviso_de_sesion_caducada(): void
    {
        $mensaje = 'Tu sesión ha caducado. Por favor, vuelve a iniciar sesión.';

        $response = $this
            ->withSession(['session_expired' => $mensaje])
            ->get('/login');

        $response->assertOk();

        $response->assertSee($mensaje);
    }

    public function test_error_419_fuera_del_login_no_redirige(): void
    {
        Route::post('/csrf-test', function () {
            throw new TokenMismatchException();
        })->middleware('web');

        $response = $this->post('/csrf-test');

        $response->assertStatus(419);

        $response->assertSessionMissing('session_expired');
    }
}
