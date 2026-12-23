<?php

namespace Tests\Feature\Comedor;

use App\Models\Comedor;
use App\Models\Empleado;
use App\Models\Equipo;
use App\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

abstract class ComedorTestCase extends TestCase
{
    use RefreshDatabase;

    protected Turno $diurno;

    private int $serial = 100;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-22 13:00:00 America/Mexico_City');
        $this->diurno = Turno::create(['nombre' => 'Diurno', 'inicio' => '08:00', 'fin' => '17:30', 'predeterminado' => true]);
    }

    protected function equipo(string $nombre = 'A', array $datos = []): Equipo
    {
        return Equipo::create($datos + [
            'comedor_id' => Comedor::create(['nombre' => "Comedor {$nombre}"])->id,
            'nombre' => "Terminal {$nombre}",
            'host' => '10.0.0.5',
            'serie' => "SERIE-{$nombre}",
            'usuario' => 'admin',
            'clave' => 'clave-de-prueba',
            'contar_desde' => '2026-12-01 00:00:00',
        ]);
    }

    protected function empleado(string $numero = '15', ?Turno $turno = null, bool $activo = true): Empleado
    {
        return Empleado::create(['numero' => $numero, 'nombre' => "Persona {$numero}", 'turno_id' => ($turno ?? $this->diurno)->id, 'activo' => $activo]);
    }

    protected function nocturno(): Turno
    {
        return Turno::create(['nombre' => 'Nocturno', 'inicio' => '20:00', 'fin' => '06:00']);
    }

    /** Evento con la forma que devolvió el terminal real. */
    protected function pase(string $hora, array $datos = []): array
    {
        return $datos + [
            'major' => 5,
            'minor' => 38,
            'time' => str_replace(' ', 'T', $hora).'-06:00',
            'cardReaderNo' => 1,
            'doorNo' => 1,
            'name' => 'Persona 15',
            'employeeNoString' => '15',
            'serialNo' => $this->serial++,
            'currentVerifyMode' => 'cardOrFaceOrFp',
        ];
    }

    protected function terminalResponde(callable $respuesta): void
    {
        Http::fake(fn (Request $request) => $request->hasHeader('Authorization')
            ? $respuesta($request)
            : Http::response('', 401, ['WWW-Authenticate' => 'Digest qop="auth", realm="PRUEBA", nonce="abc123"']));
    }

    protected function pagina(array $eventos, string $estado = 'OK'): array
    {
        return ['AcsEvent' => ['searchID' => 'X', 'responseStatusStrg' => $estado, 'numOfMatches' => count($eventos), 'totalMatches' => 99, 'InfoList' => $eventos]];
    }
}
