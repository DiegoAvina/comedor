<?php

namespace Database\Seeders;

use App\Models\Turno;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Datos mínimos. El turno nocturno se captura en el panel cuando se confirme su horario. */
    public function run(): void
    {
        Turno::query()->firstOrCreate(['nombre' => 'Diurno'], [
            'inicio' => '08:00',
            'fin' => '17:30',
            'predeterminado' => true,
        ]);
    }
}
