<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $nombre
 * @property bool $activo
 */
#[Fillable(['nombre', 'activo'])]
class Comedor extends Model
{
    protected $table = 'comedores';

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** @return HasMany<Equipo, $this> */
    public function equipos(): HasMany
    {
        return $this->hasMany(Equipo::class);
    }

    /** @return HasMany<Consumo, $this> */
    public function consumos(): HasMany
    {
        return $this->hasMany(Consumo::class);
    }

    /** @return HasMany<Evento, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(Evento::class);
    }
}
