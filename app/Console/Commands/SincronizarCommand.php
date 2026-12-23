<?php

namespace App\Console\Commands;

use App\Models\Equipo;
use App\Services\Hikvision\HikvisionException;
use App\Services\Hikvision\Sincronizador;
use Illuminate\Console\Command;

class SincronizarCommand extends Command
{
    protected $signature = 'comedor:sincronizar';

    protected $description = 'Baja los pases nuevos de todos los terminales activos';

    public function handle(Sincronizador $sincronizador): int
    {
        $codigo = self::SUCCESS;

        foreach (Equipo::query()->where('activo', true)->get() as $equipo) {
            try {
                $this->info("{$equipo->nombre}: {$sincronizador->eventos($equipo)} pases nuevos.");
            } catch (HikvisionException $e) {
                $this->error("{$equipo->nombre}: {$e->getMessage()}");
                $codigo = self::FAILURE;
            }
        }

        return $codigo;
    }
}
