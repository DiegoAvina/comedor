<?php

namespace App\Services\Hikvision;

use App\Models\Equipo;
use Carbon\CarbonInterface;
use CurlHandle;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Cliente ISAPI para terminales Hikvision (DS-K1T342). Solo lee, salvo las altas de crearPersona y crearTarjeta. */
class Terminal
{
    /** @var non-empty-string */
    private readonly string $usuario;

    /** @var non-empty-string */
    private readonly string $clave;

    public function __construct(private readonly string $host, string $usuario, string $clave)
    {
        if ($usuario === '' || $clave === '') {
            throw new HikvisionException('Falta el usuario o la contraseña del terminal.');
        }

        $this->usuario = $usuario;
        $this->clave = $clave;
    }

    public static function de(Equipo $equipo): self
    {
        return new self($equipo->host, $equipo->usuario, $equipo->clave);
    }

    /** @return array{serie: string, modelo: string, firmware: string} */
    public function info(): array
    {
        $xml = @simplexml_load_string($this->enviar('GET', '/ISAPI/System/deviceInfo')->body(), options: LIBXML_NONET);

        if ($xml === false || (string) $xml->serialNumber === '') {
            throw new HikvisionException('El terminal respondió, pero no devolvió su número de serie.');
        }

        return [
            'serie' => (string) $xml->serialNumber,
            'modelo' => (string) $xml->model,
            'firmware' => trim($xml->firmwareVersion.' '.$xml->firmwareReleasedDate),
        ];
    }

    /** @return Generator<int, array<string, mixed>> */
    public function eventos(CarbonInterface $desde, CarbonInterface $hasta): Generator
    {
        return $this->buscar('/ISAPI/AccessControl/AcsEvent', 'AcsEventCond', 'AcsEvent', 'InfoList', [
            'major' => 5,
            'minor' => 0,
            'startTime' => $desde->format('Y-m-d\TH:i:sP'),
            'endTime' => $hasta->format('Y-m-d\TH:i:sP'),
        ]);
    }

    /** @return Generator<int, array<string, mixed>> */
    public function personas(): Generator
    {
        return $this->buscar('/ISAPI/AccessControl/UserInfo/Search', 'UserInfoSearchCond', 'UserInfoSearch', 'UserInfo');
    }

    /** @return Generator<int, array<string, mixed>> */
    public function tarjetas(): Generator
    {
        return $this->buscar('/ISAPI/AccessControl/CardInfo/Search', 'CardInfoSearchCond', 'CardInfoSearch', 'CardInfo');
    }

    /** Alta de una persona con acceso a la puerta 1. No modifica a las que ya existen. */
    public function crearPersona(string $numero, string $nombre, CarbonInterface $desde): void
    {
        $this->enviar('POST', '/ISAPI/AccessControl/UserInfo/Record?format=json', ['UserInfo' => [
            'employeeNo' => $numero,
            'name' => $nombre,
            'userType' => 'normal',
            'Valid' => [
                'enable' => true,
                'beginTime' => $desde->format('Y-m-d').'T00:00:00',
                'endTime' => '2037-12-31T23:59:59',
                'timeType' => 'local',
            ],
            'doorRight' => '1',
            'RightPlan' => [['doorNo' => 1, 'planTemplateNo' => '1']],
        ]]);
    }

    public function crearTarjeta(string $numero, string $tarjeta): void
    {
        $this->enviar('POST', '/ISAPI/AccessControl/CardInfo/Record?format=json', ['CardInfo' => [
            'employeeNo' => $numero,
            'cardNo' => $tarjeta,
            'cardType' => 'normalCard',
        ]]);
    }

    /**
     * Mantiene abierto alertStream y entrega cada mensaje JSON. Regresa cuando se corta la conexión.
     *
     * @param  callable(array<string, mixed>): void  $alRecibir
     */
    public function escuchar(callable $alRecibir, int $segundosSinDatos = 60): void
    {
        $buffer = '';
        $curl = curl_init("http://{$this->host}/ISAPI/Event/notification/alertStream");
        curl_setopt_array($curl, [
            CURLOPT_HTTPAUTH => CURLAUTH_DIGEST,
            CURLOPT_USERNAME => $this->usuario,
            CURLOPT_PASSWORD => $this->clave,
            CURLOPT_CONNECTTIMEOUT => 5,
            // Si no llega nada, ni latidos, se corta para que el proceso reconecte.
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => $segundosSinDatos,
            CURLOPT_WRITEFUNCTION => function (CurlHandle $curl, string $datos) use (&$buffer, $alRecibir): int {
                $buffer .= $datos;

                // Cada parte trae cabeceras, línea vacía y un cuerpo de Content-Length bytes.
                while (preg_match('/Content-Length:\s*(\d+)[^\n]*\r?\n(?:[^\r\n]+\r?\n)*\r?\n/i', $buffer, $m, PREG_OFFSET_CAPTURE)) {
                    $inicio = $m[0][1] + strlen($m[0][0]);
                    $largo = (int) $m[1][0];

                    if (strlen($buffer) < $inicio + $largo) {
                        break;
                    }

                    $mensaje = json_decode(substr($buffer, $inicio, $largo), true);
                    $buffer = substr($buffer, $inicio + $largo);

                    if (is_array($mensaje)) {
                        $alRecibir($mensaje);
                    }
                }

                return strlen($datos);
            },
        ]);
        curl_exec($curl);
        $codigo = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($codigo === 401) {
            throw $this->rechazo();
        }

        if ($codigo !== 200) {
            throw new HikvisionException("No se pudo escuchar al terminal {$this->host} (HTTP {$codigo}).");
        }
    }

    /**
     * @param  array<string, mixed>  $condiciones
     * @return Generator<int, array<string, mixed>>
     */
    private function buscar(string $ruta, string $raizCondicion, string $raizRespuesta, string $lista, array $condiciones = []): Generator
    {
        $busqueda = 'COMEDOR'.Str::random(12); // El mismo en todas las páginas de una búsqueda.
        $posicion = 0;

        do {
            $pagina = $this->enviar('POST', $ruta.'?format=json', [$raizCondicion => [
                'searchID' => $busqueda,
                'searchResultPosition' => $posicion,
                'maxResults' => (int) config('comedor.hikvision.eventos_por_pagina'),
            ] + $condiciones])->json($raizRespuesta);

            if (! is_array($pagina)) {
                throw new HikvisionException("Respuesta inesperada del terminal en {$ruta}.");
            }

            $elementos = array_values($pagina[$lista] ?? []);

            foreach ($elementos as $elemento) {
                yield $elemento;
            }

            $posicion += count($elementos); // Se avanza por lo recibido, no por lo pedido.
        } while ($elementos !== [] && ($pagina['responseStatusStrg'] ?? '') === 'MORE');
    }

    /** @param  array<string, mixed>  $cuerpo */
    private function enviar(string $metodo, string $ruta, array $cuerpo = []): Response
    {
        try {
            $respuesta = Http::withDigestAuth($this->usuario, $this->clave)
                ->connectTimeout(5)
                ->timeout(20)
                ->send($metodo, "http://{$this->host}{$ruta}", $cuerpo === [] ? [] : ['json' => $cuerpo]);
        } catch (RequestException $e) {
            $respuesta = $e->response; // El reto digest va sin cuerpo; si falla ahí, llega como excepción.
        } catch (ConnectionException) {
            throw new HikvisionException("No hay conexión con el terminal {$this->host}.");
        }

        if ($respuesta->status() === 401) {
            throw $this->rechazo();
        }

        if ($respuesta->failed()) {
            $detalle = $respuesta->json('subStatusCode') ?? 'sin detalle';

            throw new HikvisionException("El terminal respondió HTTP {$respuesta->status()} en {$ruta} ({$detalle}).");
        }

        return $respuesta;
    }

    private function rechazo(): HikvisionException
    {
        return new HikvisionException('El terminal rechazó el usuario o la contraseña.', credencialesRechazadas: true);
    }
}
