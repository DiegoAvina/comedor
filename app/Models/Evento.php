<?php

namespace App\Models;

use App\Enums\Resultado;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $equipo_id
 * @property int $comedor_id
 * @property int $empleado_id
 * @property int $serial_no
 * @property CarbonImmutable $ocurrido_en
 * @property int $minor
 * @property Resultado $resultado
 * @property CarbonImmutable $created_at
 * @property-read Empleado $empleado
 * @property-read Comedor $comedor
 */
#[Fillable(['equipo_id', 'comedor_id', 'empleado_id', 'serial_no', 'ocurrido_en', 'minor', 'resultado'])]
class Evento extends Model
{
    protected function casts(): array
    {
        return ['ocurrido_en' => 'immutable_datetime', 'resultado' => Resultado::class];
    }

    public function metodo(): string
    {
        return config('comedor.metodos')[$this->minor] ?? "Código {$this->minor}";
    }

    /** @return BelongsTo<Empleado, $this> */
    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    /** @return BelongsTo<Comedor, $this> */
    public function comedor(): BelongsTo
    {
        return $this->belongsTo(Comedor::class);
    }

    /** @return HasOne<Consumo, $this> */
    public function consumo(): HasOne
    {
        return $this->hasOne(Consumo::class);
    }
}
