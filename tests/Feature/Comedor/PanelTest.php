<?php

namespace Tests\Feature\Comedor;

use App\Models\Autorizacion;
use App\Models\Comedor;
use App\Models\Equipo;
use App\Models\Turno;
use App\Models\User;
use App\Services\RegistroDePases;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class PanelTest extends ComedorTestCase
{
    private function entrar(): User
    {
        $this->actingAs($usuario = User::factory()->create());

        return $usuario;
    }

    public function test_todo_el_panel_exige_iniciar_sesion_y_no_hay_registro_publico(): void
    {
        $comedor = $this->equipo()->comedor_id;

        foreach (['/dashboard', '/pases', '/empleados', '/terminales', '/configuracion', "/pantalla/{$comedor}"] as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
        $this->get('/register')->assertNotFound();
        $this->get(route('login'))->assertOk()->assertSee('Entre al panel');

        $this->entrar();
        foreach (['/dashboard', '/pases', '/empleados', '/terminales', '/configuracion', "/pantalla/{$comedor}"] as $ruta) {
            $this->get($ruta)->assertOk();
        }
    }

    public function test_los_filtros_y_la_descarga_muestran_los_pases_correctos(): void
    {
        $this->entrar();
        $this->empleado('15')->update(['nombre' => '=2+3']);
        $equipo = $this->equipo();
        $pases = app(RegistroDePases::class);
        $pases->registrar($equipo, $this->pase('2026-12-22 09:00:00'));
        $pases->registrar($equipo, $this->pase('2026-12-22 12:00:00'));
        $pases->registrar($equipo, $this->pase('2026-12-21 23:30:00', ['employeeNoString' => '16', 'name' => 'De Ayer']));

        $pagina = Livewire::test('pages::pases')->assertSee('Ya había comido')->assertSee('Comida registrada')->assertDontSee('De Ayer');
        $this->assertCount(2, $pagina->instance()->pases);
        $this->assertCount(1, $pagina->set('ver', 'rechazos')->instance()->pases);
        $this->assertCount(3, $pagina->set('ver', 'todos')->set('desde', '2026-12-21')->instance()->pases);
        $this->assertCount(1, $pagina->set('buscar', 'ayer')->instance()->pases);
        $pagina->set('buscar', '')->set('desde', 'basura')->assertOk();

        $pagina->set('desde', '2026-12-22')->call('exportar')->assertFileDownloaded('pases-2026-12-22-a-2026-12-22.csv');
        $csv = base64_decode($pagina->effects['download']['content']);
        $this->assertStringContainsString("'=2+3", $csv);
        $this->assertSame(3, substr_count($csv, "\n"));
    }

    public function test_autorizar_una_comida_extra_guarda_al_responsable(): void
    {
        $usuario = $this->entrar();
        $empleado = $this->empleado(turno: $this->nocturno());
        $this->travelTo('2026-12-23 02:00:00 America/Mexico_City');

        Livewire::test('pages::empleados')
            ->call('pedirAutorizacion', $empleado->id)
            ->call('autorizar')->assertHasErrors('motivo')
            ->set('motivo', 'Doble turno')->call('autorizar')->assertHasNoErrors();

        $extra = Autorizacion::sole();
        $this->assertSame([$usuario->id, '2026-12-22'], [$extra->user_id, $extra->jornada->format('Y-m-d')]);
    }

    public function test_empleados_y_turnos_se_administran(): void
    {
        $this->entrar();
        [$a, $b] = [$this->empleado('1'), $this->empleado('2')];

        Livewire::test('pages::configuracion')
            ->call('editarTurno')->set('turno', 'Nocturno')->set('inicio', '20:00')->set('fin', '06:00')->set('predeterminado', true)
            ->call('guardarTurno')->assertHasNoErrors()->assertSee('del día siguiente')
            ->call('editarComedor')->set('comedor', 'Planta 1')->call('guardarComedor')->assertHasNoErrors()->assertSee('Planta 1');

        $nocturno = Turno::firstWhere('nombre', 'Nocturno');
        $this->assertSame([$nocturno->id], Turno::where('predeterminado', true)->pluck('id')->all());

        Livewire::test('pages::empleados')
            ->set('seleccion', [(string) $a->id, (string) $b->id])->set('turnoNuevo', (string) $nocturno->id)->call('cambiarTurno')->assertHasNoErrors()
            ->call('editar')->set('numero', '1')->set('nombre', 'Otra')->call('guardar')->assertHasErrors('numero')
            ->set('numero', '3')->call('guardar')->assertHasNoErrors();

        $this->assertSame(3, $nocturno->empleados()->count());
    }

    public function test_conectar_un_terminal_cifra_la_clave_y_no_la_devuelve(): void
    {
        $this->entrar();
        $comedor = Comedor::create(['nombre' => 'Planta 1']);
        $this->terminalResponde(fn () => Http::response('<DeviceInfo xmlns="http://www.isapi.org/ver20/XMLSchema"><model>DS-K1T342MFWX</model><serialNumber>ABC</serialNumber><firmwareVersion>V3.16.1</firmwareVersion><firmwareReleasedDate>build 230802</firmwareReleasedDate></DeviceInfo>'));

        Livewire::test('pages::terminales')
            ->set('comedorId', (string) $comedor->id)->set('nombre', 'Entrada')->set('host', 'http://x/')->set('clave', 'secreta-prueba')
            ->call('agregar')->assertHasErrors('host')
            ->set('host', '10.0.0.5')->set('clave', 'secreta-prueba')->call('agregar')->assertHasNoErrors()
            ->assertSet('clave', '')->assertSee('V3.16.1 build 230802')->assertDontSee('secreta-prueba');

        $equipo = Equipo::sole();
        $this->assertSame('secreta-prueba', $equipo->clave);
        $this->assertStringNotContainsString('secreta-prueba', DB::table('equipos')->value('clave'));
        $this->assertArrayNotHasKey('clave', $equipo->toArray());
        $this->assertTrue($equipo->contar_desde->equalTo(now()));
    }

    public function test_la_pantalla_suena_solo_con_rechazos_recientes_de_su_comedor(): void
    {
        $this->entrar();
        $this->empleado();
        [$a, $b] = [$this->equipo('A'), $this->equipo('B')];
        $pases = app(RegistroDePases::class);
        $pases->registrar($a, $this->pase('2026-12-22 09:00:00'));

        $pantalla = Livewire::test('pages::pantalla', ['comedor' => $a->comedor])->assertSee('Listo para checar');
        $pases->registrar($b, $this->pase('2026-12-22 12:59:50'));
        $pantalla->call('actualizar')->assertNotDispatched('rechazo');
        $pases->registrar($a, $this->pase('2026-12-22 11:00:00')); // Llegó tarde por un corte.
        $pantalla->call('actualizar')->assertNotDispatched('rechazo');
        $pases->registrar($a, $this->pase('2026-12-22 12:59:55'));
        $pantalla->call('actualizar')->assertDispatched('rechazo')->assertSee('Ya había comido');
        $pantalla->call('actualizar')->assertNotDispatched('rechazo');
    }
}
