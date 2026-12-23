<?php

namespace Tests\Feature\Comedor;

use App\Models\Empleado;
use App\Models\Evento;
use App\Services\Hikvision\Sincronizador;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class TerminalTest extends ComedorTestCase
{
    public function test_recorre_todas_las_paginas_y_repetir_no_duplica(): void
    {
        $equipo = $this->equipo();
        $uno = [$this->pase('2026-12-22 09:00:00'), $this->pase('2026-12-22 10:00:00')];
        $dos = [$this->pase('2026-12-22 11:00:00')];
        $this->terminalResponde(fn (Request $r) => Http::response($r['AcsEventCond']['searchResultPosition'] === 0 ? $this->pagina($uno, 'MORE') : $this->pagina($dos)));

        $this->artisan('comedor:sincronizar')->assertSuccessful();
        $this->artisan('comedor:sincronizar')->assertSuccessful();

        $this->assertSame(3, Evento::count());
        $this->assertNotNull($equipo->fresh()->sincronizado_en);
        Http::assertSent(fn (Request $r) => ($r['AcsEventCond']['searchResultPosition'] ?? null) === 2
            && $r['AcsEventCond']['maxResults'] === 30 && str_ends_with($r['AcsEventCond']['startTime'], '-06:00'));
    }

    public function test_avisa_si_la_zona_horaria_del_terminal_es_incorrecta(): void
    {
        $equipo = $this->equipo();
        $this->terminalResponde(fn () => Http::response($this->pagina([$this->pase('', ['time' => '2026-12-22T09:00:00-08:00'])])));

        $this->artisan('comedor:sincronizar')->assertSuccessful();

        $this->assertStringContainsString('-08:00', $equipo->fresh()->aviso);
    }

    public function test_si_rechaza_la_contrasena_se_desactiva_y_no_insiste(): void
    {
        $equipo = $this->equipo();
        $intentos = 0;
        $this->terminalResponde(function () use (&$intentos) {
            $intentos++;

            return Http::response('', 401);
        });

        $this->artisan('comedor:sincronizar')->assertFailed();
        $this->artisan('comedor:sincronizar')->assertSuccessful();

        $this->assertSame(1, $intentos);
        $this->assertFalse($equipo->fresh()->activo);
        $this->assertNull($equipo->fresh()->sincronizado_en);
    }

    public function test_un_terminal_sin_conexion_no_detiene_a_los_demas(): void
    {
        $caido = $this->equipo('A', ['host' => '10.0.0.9']);
        $this->equipo('B');
        $pase = $this->pase('2026-12-22 09:00:00');
        $this->terminalResponde(fn (Request $r) => str_contains($r->url(), '10.0.0.9') ? Http::response(['subStatusCode' => 'busy'], 503) : Http::response($this->pagina([$pase])));

        $this->artisan('comedor:sincronizar')->assertFailed();

        $this->assertSame(1, Evento::count());
        $this->assertStringContainsString('503', $caido->fresh()->error);
        $this->assertTrue($caido->fresh()->activo);
    }

    public function test_crear_usuario_del_panel(): void
    {
        $this->artisan('comedor:usuario', ['correo' => 'Panel@Example.com', 'nombre' => 'Panel'])
            ->expectsQuestion('Contraseña', 'prueba-12345')
            ->expectsQuestion('Repita la contraseña', 'prueba-12345')
            ->assertSuccessful();

        $this->post(route('login.store'), ['email' => 'panel@example.com', 'password' => 'prueba-12345'])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
    }

    public function test_solo_se_agregan_personas_nuevas_del_terminal(): void
    {
        $equipo = $this->equipo();
        $this->empleado('15');
        $this->terminalResponde(fn () => Http::response(['UserInfoSearch' => ['responseStatusStrg' => 'OK', 'UserInfo' => [
            ['employeeNo' => '15', 'name' => 'Otro Nombre'], ['employeeNo' => '16', 'name' => 'Nueva'],
        ]]]));

        $resultado = app(Sincronizador::class)->personas($equipo);

        $this->assertSame(1, $resultado['nuevas']);
        $this->assertCount(1, $resultado['avisos']);
        $this->assertSame('Persona 15', Empleado::firstWhere('numero', '15')->nombre);
    }
}
