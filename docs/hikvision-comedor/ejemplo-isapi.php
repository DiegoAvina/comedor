<?php

/**
 * Ejemplo independiente de consulta ISAPI (solo lectura). No forma parte de la aplicación.
 *
 *   $env:HIK_PASSWORD = '...'
 *   php85 docs/hikvision-comedor/ejemplo-isapi.php historial
 *   php85 docs/hikvision-comedor/ejemplo-isapi.php tiempo-real
 */
final class TerminalHikvision
{
    public function __construct(
        private string $host,
        private string $usuario,
        private string $clave,
    ) {}

    /** Total de eventos que cumplen el filtro. */
    public function total(array $filtro): int
    {
        $respuesta = $this->post('/ISAPI/AccessControl/AcsEventTotalNum?format=json', ['AcsEventTotalNumCond' => $filtro]);

        return (int) ($respuesta['AcsEventTotalNum']['totalNum'] ?? 0);
    }

    /** Recorre todas las páginas y entrega evento por evento. */
    public function eventos(DateTimeInterface $desde, DateTimeInterface $hasta, int $major = 5, int $minor = 0): Generator
    {
        $searchId = 'COMEDOR'.time(); // El mismo durante todas las páginas de una búsqueda.
        $posicion = 0;

        do {
            $pagina = $this->post('/ISAPI/AccessControl/AcsEvent?format=json', ['AcsEventCond' => [
                'searchID' => $searchId,
                'searchResultPosition' => $posicion,
                'maxResults' => 10,
                'major' => $major,
                'minor' => $minor,
                'startTime' => $desde->format('Y-m-d\TH:i:sP'), // con zona horaria: 2026-12-22T00:00:00-06:00
                'endTime' => $hasta->format('Y-m-d\TH:i:sP'),
            ]])['AcsEvent'] ?? throw new RuntimeException('Respuesta sin AcsEvent');

            $lista = $pagina['InfoList'] ?? [];
            yield from array_values($lista);

            // Se avanza por lo recibido, no por lo pedido.
            $posicion += count($lista);
        } while ($lista !== [] && ($pagina['responseStatusStrg'] ?? '') === 'MORE');
    }

    /** Mantiene abierto alertStream y llama a $alRecibir con cada mensaje JSON. Regresa cuando se corta la conexión. */
    public function escuchar(callable $alRecibir, int $segundosSinDatos = 60): void
    {
        $buffer = '';
        $curl = $this->curl('/ISAPI/Event/notification/alertStream');
        curl_setopt_array($curl, [
            // Si no llega nada (ni latidos) se corta, para que el proceso reconecte.
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => $segundosSinDatos,
            CURLOPT_WRITEFUNCTION => function ($curl, string $datos) use (&$buffer, $alRecibir): int {
                $buffer .= $datos;

                // Cada parte trae cabeceras, línea vacía y un cuerpo de Content-Length bytes.
                while (preg_match('/Content-Length:\s*(\d+)[^\n]*\r?\n(?:[^\r\n]+\r?\n)*\r?\n/i', $buffer, $m, PREG_OFFSET_CAPTURE)) {
                    $inicio = $m[0][1] + strlen($m[0][0]);
                    $largo = (int) $m[1][0];

                    if (strlen($buffer) < $inicio + $largo) {
                        break; // Falta parte del cuerpo.
                    }

                    $mensaje = json_decode(substr($buffer, $inicio, $largo), true);
                    $buffer = substr($buffer, $inicio + $largo);

                    if (is_array($mensaje)) { // Las fotos JPEG y las partes XML se ignoran aquí.
                        $alRecibir($mensaje);
                    }
                }

                return strlen($datos);
            },
        ]);
        curl_exec($curl);
        $this->revisar($curl);
    }

    private function post(string $ruta, array $cuerpo): array
    {
        $curl = $this->curl($ruta);
        curl_setopt_array($curl, [
            CURLOPT_POSTFIELDS => json_encode($cuerpo, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
        ]);
        $texto = (string) curl_exec($curl);
        $this->revisar($curl, $texto);

        return json_decode($texto, true, flags: JSON_THROW_ON_ERROR);
    }

    private function curl(string $ruta): CurlHandle
    {
        $curl = curl_init("http://{$this->host}{$ruta}");
        curl_setopt_array($curl, [
            CURLOPT_HTTPAUTH => CURLAUTH_DIGEST,
            CURLOPT_USERNAME => $this->usuario,
            CURLOPT_PASSWORD => $this->clave,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        return $curl;
    }

    private function revisar(CurlHandle $curl, string $texto = ''): void
    {
        $codigo = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($codigo === 401) {
            throw new RuntimeException('Credenciales rechazadas: no reintentar, el equipo puede bloquear la cuenta.');
        }
        if ($codigo !== 200) {
            throw new RuntimeException("HTTP {$codigo}: ".($texto ?: curl_error($curl)));
        }
    }
}

/** Unifica el evento histórico (major/minor/time) y el de tiempo real (majorEventType/subEventType/dateTime). */
function normalizar(array $mensaje): ?array
{
    $vivo = $mensaje['AccessControllerEvent'] ?? null;
    $e = $vivo ?? $mensaje;
    $major = (int) ($e['major'] ?? $e['majorEventType'] ?? 0);
    $minor = (int) ($e['minor'] ?? $e['subEventType'] ?? 0);
    $empleado = trim((string) ($e['employeeNoString'] ?? ''));

    if ($major !== 5 || $empleado === '') {
        return null; // Latidos, puertas, alarmas, desconocidos.
    }

    return [
        'empleado' => $empleado,
        'nombre' => $e['name'] ?? null,
        'fecha' => $e['time'] ?? $mensaje['dateTime'] ?? null,
        'major' => $major,
        'minor' => $minor,
        'rostro_ok' => $minor === 75,
        'modo' => $e['currentVerifyMode'] ?? null, // Modo configurado; no siempre el método usado.
        'serie' => $e['serialNo'] ?? null,
        'reenviado' => ($e['currentEvent'] ?? true) === false,
    ];
}

$terminal = new TerminalHikvision(
    getenv('HIK_HOST') ?: '192.168.3.151',
    getenv('HIK_USER') ?: 'admin',
    getenv('HIK_PASSWORD') ?: exit("Falta la variable HIK_PASSWORD\n"),
);
$mostrar = function (array $mensaje): void {
    if ($evento = normalizar($mensaje)) {
        echo json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    }
};

if (($argv[1] ?? 'historial') === 'tiempo-real') {
    $terminal->escuchar($mostrar);
} else {
    $zona = new DateTimeZone('America/Mexico_City');
    echo 'Total de eventos de acceso: ', $terminal->total(['major' => 5, 'minor' => 0]), "\n";
    foreach ($terminal->eventos(new DateTimeImmutable('today', $zona), new DateTimeImmutable('tomorrow', $zona)) as $evento) {
        $mostrar($evento);
    }
}
