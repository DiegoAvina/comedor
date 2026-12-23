<?php

namespace App\Services\Hikvision;

use App\Models\Empleado;
use App\Models\Equipo;
use App\Models\Turno;
use App\Services\RegistroDePases;
use Carbon\CarbonImmutable;

/** Trae información de los terminales. Nunca escribe en ellos. */
class Sincronizador
{
    public function __construct(private readonly RegistroDePases $pases) {}

    /** Baja los pases pendientes. Repetirlo es seguro. Devuelve cuántos eran nuevos. */
    public function eventos(Equipo $equipo): int
    {
        return $this->conTerminal($equipo, function (Terminal $terminal) use ($equipo) {
            $ahora = CarbonImmutable::now();
            $zona = (string) config('comedor.zona');
            $desde = $equipo->sincronizado_en?->subHours((int) config('comedor.hikvision.horas_repaso'));
            $desde = $desde === null || $desde->lessThan($equipo->contar_desde) ? $equipo->contar_desde : $desde;
            $nuevos = 0;
            $aviso = null;

            // El límite superior se deja holgado por si el reloj o la zona del terminal están adelantados.
            foreach ($terminal->eventos($desde->setTimezone($zona), $ahora->addDay()->setTimezone($zona)) as $evento) {
                $aviso = $this->avisoDeZona((string) ($evento['time'] ?? '')) ?? $aviso;
                $nuevos += (int) ($this->pases->registrar($equipo, $evento) !== null);
            }

            $equipo->fill(['sincronizado_en' => $ahora, 'aviso' => $aviso]);

            return $nuevos;
        });
    }

    /**
     * Da de alta a las personas del terminal que aún no existen aquí.
     *
     * @return array{nuevas: int, avisos: list<string>}
     */
    public function personas(Equipo $equipo): array
    {
        return $this->conTerminal($equipo, function (Terminal $terminal) {
            $turno = Turno::porDefecto();
            $nuevas = 0;
            $avisos = [];

            foreach ($terminal->personas() as $persona) {
                $numero = trim((string) ($persona['employeeNo'] ?? ''));

                if ($numero === '') {
                    continue;
                }

                $nombre = trim((string) ($persona['name'] ?? '')) ?: "Empleado {$numero}";
                $empleado = Empleado::query()->firstOrCreate(['numero' => $numero], ['nombre' => $nombre, 'turno_id' => $turno->id]);

                if ($empleado->wasRecentlyCreated) {
                    $nuevas++;
                } elseif ($empleado->nombre !== $nombre) {
                    // Mismo número con otro nombre puede ser otra persona: se avisa y no se cambia.
                    $avisos[] = "Número {$numero}: aquí es \"{$empleado->nombre}\" y en el terminal es \"{$nombre}\".";
                }
            }

            return ['nuevas' => $nuevas, 'avisos' => $avisos];
        });
    }

    /** @param  callable(array<string, mixed>): void  $alRecibir */
    public function escuchar(Equipo $equipo, callable $alRecibir): void
    {
        $this->conTerminal($equipo, fn (Terminal $terminal) => $terminal->escuchar($alRecibir));
    }

    /**
     * @template T
     *
     * @param  callable(Terminal): T  $accion
     * @return T
     */
    private function conTerminal(Equipo $equipo, callable $accion): mixed
    {
        try {
            $resultado = $accion(Terminal::de($equipo));
        } catch (HikvisionException $e) {
            $equipo->error = $e->getMessage();

            // Insistir con una contraseña incorrecta puede bloquear la cuenta del terminal.
            if ($e->credencialesRechazadas) {
                $equipo->activo = false;
            }

            $equipo->save();

            throw $e;
        }

        $equipo->fill(['error' => null])->save();

        return $resultado;
    }

    private function avisoDeZona(string $fecha): ?string
    {
        $zona = substr($fecha, 19);
        $esperada = CarbonImmutable::now((string) config('comedor.zona'))->format('P');

        return $zona === '' || $zona === $esperada
            ? null
            : "El terminal marca zona {$zona} y debería ser {$esperada}. Corríjala en el equipo.";
    }
}
