<?php

namespace App\Enums;

/** Qué se decidió con cada pase por el terminal. */
enum Resultado: string
{
    case Consumo = 'consumo';
    case Repetido = 'repetido';
    case Inactivo = 'inactivo';
    case LecturaDoble = 'lectura_doble';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Consumo => 'Comida registrada',
            self::Repetido => 'Ya había comido',
            self::Inactivo => 'Empleado dado de baja',
            self::LecturaDoble => 'Lectura doble',
        };
    }

    /** Casos en los que no le corresponde la comida. */
    public function esRechazo(): bool
    {
        return in_array($this, self::rechazos(), true);
    }

    /** @return list<self> */
    public static function rechazos(): array
    {
        return [self::Repetido, self::Inactivo];
    }
}
