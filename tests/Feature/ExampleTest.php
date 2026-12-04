<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['qr.admin_password' => 'contrasena-de-prueba', 'qr.session_secret' => 'secreto-de-prueba', 'qr.local' => true]);
    }

    public function test_la_pantalla_de_entrar_carga(): void
    {
        $this->get('http://localhost/login')->assertOk()->assertSee('Entrar al panel');
    }

    public function test_el_panel_sin_sesion_manda_a_entrar(): void
    {
        $this->get('http://localhost/')->assertRedirect('/login');
    }
}
