<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $comedor_id
 * @property string $nombre
 * @property string $host
 * @property string $serie
 * @property string|null $modelo
 * @property string|null $firmware
 * @property string $usuario
 * @property string $clave
 * @property bool $activo
 * @property CarbonImmutable $contar_desde
 * @property CarbonImmutable|null $sincronizado_en
 * @property string|null $error
 * @property string|null $aviso
 * @property-read Comedor $comedor
 */
#[Fillable(['comedor_id', 'nombre', 'host', 'serie', 'modelo', 'firmware', 'usuario', 'clave', 'activo', 'contar_desde', 'sincronizado_en', 'error', 'aviso'])]
#[Hidden(['clave'])]
class Equipo extends Model
{
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'clave' => 'encrypted',
            'contar_desde' => 'immutable_datetime',
            'sincronizado_en' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Comedor, $this> */
    public function comedor(): BelongsTo
    {
        return $this->belongsTo(Comedor::class);
    }
}
