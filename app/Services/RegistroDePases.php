<?php

namespace App\Services;

use App\Enums\Resultado;
use App\Models\Consumo;
use App\Models\Empleado;
use App\Models\Equipo;
use App\Models\Evento;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Decide si un pase por el terminal cuenta como la comida del turno. */
class RegistroDePases
{
    /**
     * Acepta el formato del historial (AcsEvent) y el de tiempo real (alertStream).
     *
     * @param  array<string, mixed>  $mensaje
     * @return Evento|null null si no identifica a una persona, es anterior al alta del equipo o ya estaba guardado.
     */
    public function registrar(Equipo $equipo, array $mensaje): ?Evento
    {
        $datos = $mensaje['AccessControllerEvent'] ?? $mensaje;
        $minor = (int) ($datos['minor'] ?? $datos['subEventType'] ?? 0);
        $numero = trim((string) ($datos['employeeNoString'] ?? ''));
        $serial = (int) ($datos['serialNo'] ?? 0);
        $fecha = (string) ($datos['time'] ?? $mensaje['dateTime'] ?? '');

        if ((int) ($datos['major'] ?? $datos['majorEventType'] ?? 0) !== 5
            || ! isset(config('comedor.metodos')[$minor])
            || $numero === '' || $serial === 0 || $fecha === '') {
            return null;
        }

        $momento = $this->momento($fecha);

        if ($momento->lessThan($equipo->contar_desde)) {
            return null;
        }

        $llave = ['equipo_id' => $equipo->id, 'serial_no' => $serial, 'ocurrido_en' => $momento];

        if ($this->existe($llave)) {
            return null;
        }

        // El terminal ya identificó a la persona; si no está dada de alta aquí, se agrega para que la regla le aplique.
        $empleado = Empleado::query()->firstOrCreate(['numero' => $numero], [
            'nombre' => trim((string) ($datos['name'] ?? '')) ?: "Empleado {$numero}",
            'turno_id' => Turno::porDefecto()->id,
        ]);

        try {
            return DB::transaction(function () use ($llave, $equipo, $empleado, $minor, $momento) {
                // Bloquear al empleado pone en fila los pases simultáneos en dos comedores.
                $empleado = Empleado::query()->lockForUpdate()->findOrFail($empleado->id);
                $resultado = $this->resolver($equipo, $empleado, $momento);

                $evento = Evento::create($llave + [
                    'comedor_id' => $equipo->comedor_id,
                    'empleado_id' => $empleado->id,
                    'minor' => $minor,
                    'resultado' => $resultado,
                ]);

                if ($resultado === Resultado::Consumo) {
                    $turno = $empleado->turno;
                    $jornada = $turno->jornada($momento)->format('Y-m-d');

                    Consumo::create([
                        'evento_id' => $evento->id,
                        'empleado_id' => $empleado->id,
                        'turno_id' => $turno->id,
                        'comedor_id' => $equipo->comedor_id,
                        'jornada' => $jornada,
                        'numero' => $this->usadas($empleado, $jornada) + 1,
                        'consumido_en' => $momento,
                        'fuera_de_horario' => $turno->fueraDeHorario($momento),
                    ]);
                }

                return $evento;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // Otro proceso guardó el mismo evento un instante antes. Cualquier otro choque sí es un error.
            if ($this->existe($llave)) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * @phpstan-impure Otro proceso puede guardarlo entre una consulta y la siguiente.
     *
     * @param  array<string, mixed>  $llave
     */
    private function existe(array $llave): bool
    {
        return Evento::query()->where($llave)->exists();
    }

    /** Comidas ya registradas en la jornada. */
    public function usadas(Empleado $empleado, string $jornada): int
    {
        return $empleado->consumos()
            ->where('turno_id', $empleado->turno_id)
            ->whereDate('jornada', $jornada)
            ->count();
    }

    /** Una por turno, más las extras autorizadas. */
    public function permitidas(Empleado $empleado, string $jornada): int
    {
        return 1 + $empleado->autorizaciones()
            ->where('turno_id', $empleado->turno_id)
            ->whereDate('jornada', $jornada)
            ->count();
    }

    private function resolver(Equipo $equipo, Empleado $empleado, CarbonImmutable $momento): Resultado
    {
        $margen = (int) config('comedor.segundos_lectura_doble');

        $esElMismoPase = Evento::query()
            ->where('empleado_id', $empleado->id)
            ->where('equipo_id', $equipo->id)
            ->where('resultado', '!=', Resultado::LecturaDoble)
            ->whereBetween('ocurrido_en', [$momento->subSeconds($margen), $momento->addSeconds($margen)])
            ->exists();

        if ($esElMismoPase) {
            return Resultado::LecturaDoble;
        }

        if (! $empleado->activo) {
            return Resultado::Inactivo;
        }

        $jornada = $empleado->turno->jornada($momento)->format('Y-m-d');

        return $this->usadas($empleado, $jornada) < $this->permitidas($empleado, $jornada)
            ? Resultado::Consumo
            : Resultado::Repetido;
    }

    /**
     * Toma la hora que muestra el reloj del terminal y descarta la zona que declara: el equipo
     * probado marca la hora correcta con zona -08:00, y respetarla movería las comidas 2 horas.
     */
    private function momento(string $fecha): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d\TH:i:s', substr($fecha, 0, 19), (string) config('comedor.zona'))
            ->utc();
    }
}
