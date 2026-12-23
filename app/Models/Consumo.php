<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $evento_id
 * @property int $empleado_id
 * @property int $turno_id
 * @property int $comedor_id
 * @property CarbonImmutable $jornada
 * @property int $numero
 * @property CarbonImmutable $consumido_en
 * @property bool $fuera_de_horario
 */
#[Fillable(['evento_id', 'empleado_id', 'turno_id', 'comedor_id', 'jornada', 'numero', 'consumido_en', 'fuera_de_horario'])]
class Consumo extends Model
{
    protected function casts(): array
    {
        return ['jornada' => 'immutable_date:Y-m-d', 'consumido_en' => 'immutable_datetime', 'fuera_de_horario' => 'boolean'];
    }

    /** @return BelongsTo<Evento, $this> */
    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class);
    }

    /** @return BelongsTo<Turno, $this> */
    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class);
    }
}
