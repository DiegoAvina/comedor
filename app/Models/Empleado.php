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
 * @property string|null $gafete
 * @property int $turno_id
 * @property bool $activo
 * @property-read Turno $turno
 */
#[Fillable(['numero', 'nombre', 'gafete', 'turno_id', 'activo'])]
class Empleado extends Model
{
    protected $attributes = ['activo' => true];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /**
     * Número que lee el terminal al pasar el gafete: el de la lista de RR. HH. con sus 4 bytes en orden inverso.
     * Devuelve null si no hay gafete o si es demasiado corto o largo para ser válido.
     */
    public function tarjeta(): ?string
    {
        $gafete = (string) $this->gafete;

        if (! ctype_digit($gafete) || strlen($gafete) < 6 || (int) $gafete > 0xFFFFFFFF) {
            return null;
        }

        return (string) hexdec(bin2hex(strrev(pack('N', (int) $gafete))));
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
