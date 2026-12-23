<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Comida extra autorizada para un empleado en una jornada. */
#[Fillable(['empleado_id', 'turno_id', 'jornada', 'user_id', 'motivo'])]
class Autorizacion extends Model
{
    protected $table = 'autorizaciones';

    protected function casts(): array
    {
        return ['jornada' => 'immutable_date:Y-m-d'];
    }
}
