<?php

namespace App\Console\Commands;

use App\Models\Empleado;
use App\Models\Equipo;
use App\Services\Hikvision\Enrolador;
use App\Services\Hikvision\HikvisionException;
use Illuminate\Console\Command;

class EnrolarCommand extends Command
{
    protected $signature = 'comedor:enrolar {host : Dirección IP del terminal} {numeros* : Números de empleado}';

    protected $description = 'Da de alta empleados con su gafete en UN terminal (escribe en el equipo)';

    public function handle(Enrolador $enrolador): int
    {
        $equipo = Equipo::query()->where('host', $this->argument('host'))->where('activo', true)->first();

        if ($equipo === null) {
            $this->error('No hay un terminal activo con esa dirección.');

            return self::FAILURE;
        }

        $numeros = (array) $this->argument('numeros');
        $empleados = Empleado::query()->where('activo', true)->whereIn('numero', $numeros)->get();

        if ($empleados->count() !== count($numeros)) {
            $this->error('Algún número no existe o está dado de baja. No se envió nada.');

            return self::FAILURE;
        }

        if (! $this->confirm("Se darán de alta {$empleados->count()} personas en {$equipo->nombre} ({$equipo->host}). ¿Continuar?")) {
            return self::FAILURE;
        }

        try {
            foreach ($enrolador->enrolar($equipo, $empleados) as $numero => $resultado) {
                $this->line("{$numero}: {$resultado}");
            }
        } catch (HikvisionException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
