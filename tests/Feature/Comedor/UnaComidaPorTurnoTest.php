<?php

namespace Tests\Feature\Comedor;

use App\Enums\Resultado;
use App\Models\Consumo;
use App\Models\Empleado;
use App\Models\Equipo;
use App\Models\Evento;
use App\Services\RegistroDePases;
use Illuminate\Database\UniqueConstraintViolationException;

class UnaComidaPorTurnoTest extends ComedorTestCase
{
    private function resultado(Equipo $equipo, string $hora, array $datos = []): ?Resultado
    {
        return app(RegistroDePases::class)->registrar($equipo, $this->pase($hora, $datos))?->resultado;
    }

    public function test_la_segunda_comida_se_rechaza_en_cualquier_comedor(): void
    {
        $this->empleado();
        [$a, $b] = [$this->equipo('A'), $this->equipo('B')];

        $this->assertSame(Resultado::Consumo, $this->resultado($a, '2026-12-22 09:00:00'));
        $this->assertSame(Resultado::Repetido, $this->resultado($b, '2026-12-22 13:00:00', ['minor' => 75]));
        $this->assertSame(Resultado::Repetido, $this->resultado($a, '2026-12-22 16:00:00', ['minor' => 1]));
        $this->assertSame(Resultado::Consumo, $this->resultado($b, '2026-12-23 08:30:00'));
        $this->assertSame(2, Consumo::count());
    }

    public function test_el_nocturno_no_recibe_otra_comida_al_pasar_la_medianoche(): void
    {
        $this->empleado(turno: $this->nocturno());
        $equipo = $this->equipo();

        $this->assertSame(Resultado::Consumo, $this->resultado($equipo, '2026-12-21 22:00:00'));
        $this->assertSame(Resultado::Repetido, $this->resultado($equipo, '2026-12-22 02:00:00'));
        $this->assertSame(Resultado::Repetido, $this->resultado($equipo, '2026-12-22 05:59:00'));
        $this->assertSame(Resultado::Consumo, $this->resultado($equipo, '2026-12-22 20:10:00'));
        $this->assertSame(['2026-12-21', '2026-12-22'], Consumo::orderBy('id')->get()->map(fn ($c) => $c->jornada->format('Y-m-d'))->all());
    }

    public function test_comer_despues_de_medianoche_cuenta_para_el_turno_en_que_entro(): void
    {
        $this->empleado(turno: $this->nocturno());

        $this->resultado($this->equipo(), '2026-12-22 02:00:00');

        $this->assertSame('2026-12-21', Consumo::sole()->jornada->format('Y-m-d'));
        $this->assertFalse(Consumo::sole()->fuera_de_horario);
    }

    public function test_dos_lecturas_seguidas_son_un_solo_pase(): void
    {
        $this->empleado();
        $equipo = $this->equipo();

        $this->assertSame(Resultado::Consumo, $this->resultado($equipo, '2026-12-22 13:00:00'));
        $this->assertSame(Resultado::LecturaDoble, $this->resultado($equipo, '2026-12-22 13:00:04'));
        $this->assertSame(Resultado::Repetido, $this->resultado($equipo, '2026-12-22 13:00:11'));
    }

    public function test_el_mismo_evento_no_se_guarda_dos_veces(): void
    {
        $this->empleado();
        $equipo = $this->equipo();
        $pase = $this->pase('2026-12-22 13:00:00');
        // Así llega el mismo pase por alertStream.
        $enVivo = ['dateTime' => $pase['time'], 'eventType' => 'AccessControllerEvent', 'AccessControllerEvent' => [
            'majorEventType' => 5, 'subEventType' => 38, 'employeeNoString' => '15', 'serialNo' => $pase['serialNo'], 'currentEvent' => false,
        ]];

        $this->assertNotNull(app(RegistroDePases::class)->registrar($equipo, $pase));
        $this->assertNull(app(RegistroDePases::class)->registrar($equipo, $enVivo));
        $this->assertSame(1, Evento::count());
    }

    public function test_una_autorizacion_permite_solo_una_comida_mas_en_ese_turno(): void
    {
        $empleado = $this->empleado();
        $equipo = $this->equipo();
        $empleado->autorizaciones()->create(['turno_id' => $this->diurno->id, 'jornada' => '2026-12-22', 'motivo' => 'Doble turno']);

        $this->assertSame(Resultado::Consumo, $this->resultado($equipo, '2026-12-22 09:00:00'));
        $this->assertSame(Resultado::Consumo, $this->resultado($equipo, '2026-12-22 14:00:00'));
        $this->assertSame(Resultado::Repetido, $this->resultado($equipo, '2026-12-22 15:00:00'));
        $this->resultado($equipo, '2026-12-23 09:00:00');
        $this->assertSame(Resultado::Repetido, $this->resultado($equipo, '2026-12-23 14:00:00'));
    }

    public function test_ignora_puertas_fallos_desconocidos_y_pases_anteriores_al_alta(): void
    {
        $equipo = $this->equipo(datos: ['contar_desde' => '2026-12-22 18:00:00']); // 12:00 en México.

        foreach ([['minor' => 21, 'employeeNoString' => ''], ['minor' => 76], ['minor' => 9], ['major' => 3]] as $datos) {
            $this->assertNull($this->resultado($equipo, '2026-12-22 13:00:00', $datos));
        }
        $this->assertNull($this->resultado($equipo, '2026-12-22 11:59:59'));
        $this->assertSame(0, Evento::count());
    }

    public function test_usa_la_hora_del_reloj_aunque_el_terminal_declare_otra_zona(): void
    {
        $this->resultado($this->equipo(), '', ['time' => '2026-12-22T13:00:00-08:00']);

        $this->assertSame('2026-12-22 19:00:00', Evento::sole()->ocurrido_en->utc()->format('Y-m-d H:i:s'));
    }

    public function test_da_de_alta_a_quien_el_terminal_reconoce_y_rechaza_a_los_dados_de_baja(): void
    {
        $equipo = $this->equipo();
        $this->empleado('20', activo: false);

        $this->assertSame(Resultado::Consumo, $this->resultado($equipo, '2026-12-22 13:00:00', ['employeeNoString' => '007', 'name' => 'Nueva Persona']));
        $this->assertSame('Nueva Persona', Empleado::firstWhere('numero', '007')->nombre);
        $this->assertSame(Resultado::Inactivo, $this->resultado($equipo, '2026-12-22 13:05:00', ['employeeNoString' => '20']));
        $this->assertSame(1, Consumo::count());
    }

    public function test_la_base_de_datos_impide_dos_comidas_en_el_mismo_turno(): void
    {
        $this->empleado();
        $equipo = $this->equipo();
        $this->resultado($equipo, '2026-12-22 09:00:00');
        $this->resultado($equipo, '2026-12-22 13:00:00');

        $this->expectException(UniqueConstraintViolationException::class);
        Consumo::sole()->replicate()->fill(['evento_id' => Evento::latest('id')->value('id')])->save();
    }
}
