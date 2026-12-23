<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $nombre
 * @property string $inicio
 * @property string $fin
 * @property bool $predeterminado
 */
#[Fillable(['nombre', 'inicio', 'fin', 'predeterminado'])]
class Turno extends Model
{
    protected function casts(): array
    {
        return ['predeterminado' => 'boolean'];
    }

    public static function porDefecto(): self
    {
        return self::query()->orderByDesc('predeterminado')->orderBy('id')->firstOrFail();
    }

    /** @return HasMany<Empleado, $this> */
    public function empleados(): HasMany
    {
        return $this->hasMany(Empleado::class);
    }

    /**
     * Día al que pertenece la comida: la fecha en que empezó el turno.
     *
     * La jornada cambia unas horas antes de la entrada, no a medianoche; así un nocturno
     * que come a las 2:00 sigue en la jornada del día anterior.
     */
    public function jornada(CarbonInterface $momento): CarbonImmutable
    {
        $corte = $this->minutos($this->inicio) - 60 * (int) config('comedor.horas_antes_del_turno');

        return CarbonImmutable::instance($momento)
            ->setTimezone((string) config('comedor.zona'))
            ->subMinutes($corte)
            ->startOfDay();
    }

    public function fueraDeHorario(CarbonInterface $momento): bool
    {
        $hora = $this->minutos($momento->copy()->setTimezone((string) config('comedor.zona'))->format('H:i'));
        $inicio = $this->minutos($this->inicio);
        $fin = $this->minutos($this->fin);

        $dentro = $inicio <= $fin
            ? $hora >= $inicio && $hora <= $fin
            : $hora >= $inicio || $hora <= $fin;

        return ! $dentro;
    }

    private function minutos(string $hora): int
    {
        [$h, $m] = explode(':', $hora);

        return (int) $h * 60 + (int) $m;
    }
}
