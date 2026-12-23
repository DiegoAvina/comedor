<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\Turno;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Carga la lista de empleados desde un CSV. Solo escribe en el panel, nunca en los terminales. */
class ImportadorEmpleados
{
    /**
     * Compara el archivo con lo que ya existe, sin guardar nada.
     *
     * @return array{nuevos: list<array{numero: string, nombre: string, gafete: ?string}>, cambios: list<array{numero: string, nombre: string, gafete: ?string, antes: string}>, iguales: int, sinGafete: int, errores: list<string>}
     */
    public function analizar(string $contenido): array
    {
        // Excel en Windows suele guardar en Windows-1252.
        if (! mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }

        $archivo = fopen('php://temp', 'r+') ?: throw new InvalidArgumentException('No se pudo leer el archivo.');
        fwrite($archivo, preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? '');
        rewind($archivo);

        $primera = (string) fgets($archivo);
        $separador = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : ',';
        rewind($archivo);

        $titulos = array_map(
            fn ($titulo) => Str::of((string) $titulo)->ascii()->lower()->trim()->toString(),
            fgetcsv($archivo, separator: $separador, escape: '') ?: [],
        );
        $columna = array_flip($titulos);

        if (! isset($columna['numero'], $columna['nombre'])) {
            throw new InvalidArgumentException('El archivo debe tener las columnas "Número" y "Nombre".');
        }

        $existentes = Empleado::query()->get(['numero', 'nombre', 'gafete'])->keyBy('numero');
        $resultado = ['nuevos' => [], 'cambios' => [], 'iguales' => 0, 'sinGafete' => 0, 'errores' => []];
        $vistos = [];
        $linea = 1;

        while (($fila = fgetcsv($archivo, separator: $separador, escape: '')) !== false) {
            $linea++;
            $numero = trim((string) ($fila[$columna['numero']] ?? ''));
            $nombre = trim((string) ($fila[$columna['nombre']] ?? ''));
            $gafete = isset($columna['gafete']) ? trim((string) ($fila[$columna['gafete']] ?? '')) : '';

            if ($numero === '' && $nombre === '') {
                continue;
            }

            $error = match (true) {
                $numero === '' || $nombre === '' => 'falta el número o el nombre',
                mb_strlen($numero) > 32 || mb_strlen($nombre) > 128 => 'el número o el nombre es demasiado largo',
                isset($vistos[$numero]) => "el número {$numero} está repetido",
                $gafete !== '' && (! ctype_digit($gafete) || strlen($gafete) > 20) => "el gafete de {$numero} no es un número",
                default => null,
            };

            if ($error !== null) {
                $resultado['errores'][] = "Renglón {$linea}: {$error}.";

                continue;
            }

            $vistos[$numero] = true;
            $resultado['sinGafete'] += (int) ($gafete === '');
            $actual = $existentes->get($numero);
            $datos = ['numero' => $numero, 'nombre' => $nombre, 'gafete' => $gafete === '' ? null : $gafete];

            if ($actual === null) {
                $resultado['nuevos'][] = $datos;
            } elseif ($actual->nombre !== $nombre || ($gafete !== '' && $actual->gafete !== $gafete)) {
                $resultado['cambios'][] = $datos + ['antes' => $actual->nombre];
            } else {
                $resultado['iguales']++;
            }
        }

        fclose($archivo);

        return $resultado;
    }

    /**
     * Da de alta a los nuevos y actualiza nombre y gafete de los demás. No cambia turnos ni da de baja a nadie.
     *
     * @return array{nuevos: int, cambios: int}
     */
    public function importar(string $contenido): array
    {
        return DB::transaction(function () use ($contenido) {
            $analisis = $this->analizar($contenido);
            $turno = Turno::porDefecto();

            foreach ($analisis['nuevos'] as $datos) {
                Empleado::create($datos + ['turno_id' => $turno->id]);
            }

            foreach ($analisis['cambios'] as $datos) {
                // Un gafete vacío en el archivo no borra el que ya estaba.
                Empleado::query()->where('numero', $datos['numero'])->firstOrFail()->update(
                    array_filter(['nombre' => $datos['nombre'], 'gafete' => $datos['gafete']], fn ($v) => $v !== null),
                );
            }

            return ['nuevos' => count($analisis['nuevos']), 'cambios' => count($analisis['cambios'])];
        });
    }
}
