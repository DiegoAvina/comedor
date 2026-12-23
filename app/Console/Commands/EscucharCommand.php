<?php

namespace App\Console\Commands;

use App\Models\Equipo;
use App\Services\Hikvision\HikvisionException;
use App\Services\Hikvision\Sincronizador;
use App\Services\RegistroDePases;
use Illuminate\Console\Command;
use Illuminate\Process\InvokedProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

class EscucharCommand extends Command
{
    protected $signature = 'comedor:escuchar {equipo? : ID del terminal; sin él, atiende a todos los activos} {--una-vez : Termina al cortarse la conexión}';

    protected $description = 'Recibe los pases al instante, para la pantalla de avisos';

    public function handle(Sincronizador $sincronizador, RegistroDePases $pases): int
    {
        if ($this->argument('equipo') === null) {
            $this->atenderTodos();
        }

        $id = (int) $this->argument('equipo');

        while (true) {
            // Se relee en cada vuelta: el equipo pudo cambiar o darse de baja en el panel.
            $equipo = Equipo::query()->find($id);

            if ($equipo === null || ! $equipo->activo) {
                $this->error('El terminal no existe o está inactivo.');

                return self::FAILURE;
            }

            try {
                $sincronizador->eventos($equipo); // Recupera lo ocurrido mientras no había conexión.
                $this->info("Escuchando a {$equipo->nombre}...");
                $sincronizador->escuchar($equipo, function (array $mensaje) use ($pases, $equipo) {
                    $evento = $pases->registrar($equipo, $mensaje);

                    if ($evento !== null) {
                        $this->line("{$evento->empleado->numero}: {$evento->resultado->etiqueta()}");
                    }
                });
            } catch (HikvisionException $e) {
                $this->error($e->getMessage());

                if ($e->credencialesRechazadas) {
                    return self::FAILURE;
                }
            }

            if ($this->option('una-vez')) {
                return self::SUCCESS;
            }

            Sleep::for(5)->seconds();
        }
    }

    /** Mantiene un proceso por terminal activo: los inicia, los repone si terminan y detiene los dados de baja. */
    private function atenderTodos(): never
    {
        /** @var array<int, InvokedProcess> $procesos */
        $procesos = [];

        while (true) {
            $activos = Equipo::query()->where('activo', true)->pluck('nombre', 'id');

            foreach ($procesos as $id => $proceso) {
                if (! $activos->has($id) || ! $proceso->running()) {
                    $proceso->stop();
                    unset($procesos[$id]);
                }
            }

            foreach ($activos->diffKeys($procesos) as $id => $nombre) {
                $procesos[$id] = Process::path(base_path())->forever()->start(
                    [PHP_BINARY, 'artisan', 'comedor:escuchar', (string) $id],
                    fn (string $tipo, string $texto) => $this->output->write("[{$nombre}] {$texto}"),
                );
            }

            Sleep::for(5)->seconds();
        }
    }
}
