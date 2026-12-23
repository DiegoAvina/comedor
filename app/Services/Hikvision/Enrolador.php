<?php

namespace App\Services\Hikvision;

use App\Models\Empleado;
use App\Models\Equipo;
use Carbon\CarbonImmutable;

/** Da de alta empleados con su gafete en un terminal. Nunca cambia ni borra a quien ya está. */
class Enrolador
{
    /**
     * @param  iterable<Empleado>  $empleados
     * @return array<string, string> Resultado por número de empleado.
     */
    public function enrolar(Equipo $equipo, iterable $empleados): array
    {
        $terminal = Terminal::de($equipo);
        $resultado = [];

        try {
            $personas = [];
            foreach ($terminal->personas() as $persona) {
                $personas[(string) ($persona['employeeNo'] ?? '')] = $persona;
            }

            $duenos = [];
            foreach ($terminal->tarjetas() as $tarjeta) {
                $duenos[(string) ($tarjeta['cardNo'] ?? '')] = (string) ($tarjeta['employeeNo'] ?? '');
            }

            foreach ($empleados as $empleado) {
                $numero = $empleado->numero;
                $tarjeta = $empleado->tarjeta();
                $persona = $personas[$numero] ?? null;

                $omitir = match (true) {
                    $tarjeta === null => 'omitido: no tiene un gafete válido',
                    isset($duenos[$tarjeta]) => $duenos[$tarjeta] === $numero
                        ? 'ya estaba dado de alta con su gafete'
                        : "omitido: su gafete ya lo tiene el empleado {$duenos[$tarjeta]}",
                    $persona !== null && ((int) ($persona['numOfCard'] ?? 0) > 0 || ($persona['name'] ?? '') !== $empleado->nombre) => 'omitido: el número ya existe en el terminal con otros datos',
                    default => null,
                };

                if ($omitir !== null) {
                    $resultado[$numero] = $omitir;

                    continue;
                }

                try {
                    if ($persona === null) {
                        $terminal->crearPersona($numero, $empleado->nombre, CarbonImmutable::now((string) config('comedor.zona')));
                    }

                    $terminal->crearTarjeta($numero, (string) $tarjeta);
                    $duenos[(string) $tarjeta] = $numero;
                    $resultado[$numero] = 'dado de alta';
                } catch (HikvisionException $e) {
                    if ($e->credencialesRechazadas) {
                        throw $e;
                    }

                    $resultado[$numero] = "error: {$e->getMessage()}";
                }
            }
        } catch (HikvisionException $e) {
            // Insistir con una contraseña incorrecta puede bloquear la cuenta del terminal.
            if ($e->credencialesRechazadas) {
                $equipo->update(['activo' => false, 'error' => $e->getMessage()]);
            }

            throw $e;
        }

        return $resultado;
    }
}
