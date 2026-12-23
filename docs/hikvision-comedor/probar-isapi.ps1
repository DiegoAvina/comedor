# Prueba de SOLO LECTURA del terminal Hikvision (no cambia ninguna configuracion).
# Funciona igual en Windows PowerShell 5.1 y PowerShell 7: el JSON viaja en un archivo,
# asi PowerShell no puede quitarle las comillas.
#
#   powershell -ExecutionPolicy Bypass -File docs\hikvision-comedor\probar-isapi.ps1
#   ... -Dias 30          cuantos dias de historial consultar
#   ... -TiempoReal 30    ademas escucha alertStream durante 30 segundos
param(
    [string]$Equipo = '192.168.3.151',
    [string]$Usuario = 'admin',
    [string]$Zona = '-06:00',
    [int]$Dias = 7,
    [int]$TiempoReal = 0
)

$utf8 = New-Object System.Text.UTF8Encoding($false)
$OutputEncoding = $utf8
[Console]::OutputEncoding = $utf8

$clave = $env:HIK_PASSWORD
if (-not $clave) {
    $segura = Read-Host "Contrasena de $Usuario en $Equipo" -AsSecureString
    $clave = (New-Object System.Net.NetworkCredential('', $segura)).Password
}

# La contrasena entra por la entrada estandar de curl: no aparece en la lista de procesos.
$credencial = ("{0}:{1}" -f $Usuario, $clave).Replace('\', '\\').Replace('"', '\"')
$config = 'user = "' + $credencial + '"'
$temporal = Join-Path ([IO.Path]::GetTempPath()) ("hik-" + [guid]::NewGuid().ToString('N') + ".json")

function Consultar([string]$Titulo, [string]$Metodo, [string]$Ruta, $Cuerpo) {
    Write-Host "`n=== $Titulo" -ForegroundColor Cyan
    Write-Host "$Metodo $Ruta"
    $opciones = @('-sS', '-K', '-', '--digest', '-m', '20', '-X', $Metodo, '-w', '\nHTTP %{http_code}\n')
    if ($Cuerpo) {
        $json = $Cuerpo | ConvertTo-Json -Depth 5
        [IO.File]::WriteAllText($temporal, $json, $utf8)
        Write-Host $json
        $opciones += @('-H', 'Content-Type: application/json', '--data-binary', "@$temporal")
    }
    $salida = ($config | curl.exe @opciones "http://$Equipo$Ruta") -join "`n"
    Write-Host $salida
    # Repetir con una contrasena incorrecta puede bloquear la cuenta del equipo.
    if ($salida -match 'HTTP 401') { throw 'El equipo rechazo las credenciales. Me detengo para no bloquear la cuenta.' }
}

try {
    $inicio = (Get-Date).Date.AddDays(-$Dias).ToString('yyyy-MM-ddTHH:mm:ss') + $Zona
    $fin = (Get-Date).Date.AddDays(1).AddSeconds(-1).ToString('yyyy-MM-ddTHH:mm:ss') + $Zona

    Consultar '1. Que acepta AcsEvent en ESTE equipo' GET '/ISAPI/AccessControl/AcsEvent/capabilities?format=json'
    Consultar '2. Que acepta AcsEventTotalNum en ESTE equipo' GET '/ISAPI/AccessControl/AcsEventTotalNum/capabilities?format=json'

    Consultar '3. Total de eventos (la misma consulta que fallaba)' POST '/ISAPI/AccessControl/AcsEventTotalNum?format=json' @{
        AcsEventTotalNumCond = [ordered]@{ major = 0; minor = 0 }
    }
    Consultar '4. Primera pagina, sin fechas (la misma consulta que fallaba)' POST '/ISAPI/AccessControl/AcsEvent?format=json' @{
        AcsEventCond = [ordered]@{ searchID = 'COMEDOR001'; searchResultPosition = 0; maxResults = 10; major = 0; minor = 0 }
    }
    Consultar "5. Eventos de acceso de los ultimos $Dias dias" POST '/ISAPI/AccessControl/AcsEvent?format=json' @{
        AcsEventCond = [ordered]@{ searchID = 'COMEDOR002'; searchResultPosition = 0; maxResults = 10; major = 5; minor = 0; startTime = $inicio; endTime = $fin }
    }
    Consultar '6. Solo rostro autenticado (5/75)' POST '/ISAPI/AccessControl/AcsEvent?format=json' @{
        AcsEventCond = [ordered]@{ searchID = 'COMEDOR003'; searchResultPosition = 0; maxResults = 10; major = 5; minor = 75; startTime = $inicio; endTime = $fin }
    }

    Consultar '7. Configuracion actual: buscar remoteCheckDoorEnabled y checkChannelType' GET '/ISAPI/AccessControl/AcsCfg?format=json'
    Consultar '8. Admite que Laravel acepte o rechace cada pase?' GET '/ISAPI/AccessControl/remoteCheck/capabilities?format=json'
    Consultar '9. Admite hacer sonar el zumbador?' GET '/ISAPI/AccessControl/RemoteControl/buzzer/capabilities?format=json'

    if ($TiempoReal -gt 0) {
        Write-Host "`n=== 10. Tiempo real durante $TiempoReal s: checa ahora con tarjeta, huella y codigo" -ForegroundColor Cyan
        $config | curl.exe -sS -N -K - --digest -m $TiempoReal "http://$Equipo/ISAPI/Event/notification/alertStream"
    }
}
finally {
    Remove-Item $temporal -ErrorAction SilentlyContinue
}
