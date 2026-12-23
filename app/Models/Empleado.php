<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $numero
 * @property string $nombre
 * @property int $turno_id
 * @property bool $activo
 * @property-read Turno $turno
 */
#[Fillable(['numero', 'nombre', 'turno_id', 'activo'])]
class Empleado extends Model
{
    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** @return BelongsTo<Turno, $this> */
    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class);
    }

    /** @return HasMany<Consumo, $this> */
    public function consumos(): HasMany
    {
        return $this->hasMany(Consumo::class);
    }

    /** @return HasMany<Autorizacion, $this> */
    public function autorizaciones(): HasMany
    {
        return $this->hasMany(Autorizacion::class);
    }
}
