# Segunda prueba, de SOLO LECTURA. No cambia nada en el terminal.
#   powershell -ExecutionPolicy Bypass -File docs\hikvision-comedor\probar-bloqueo.ps1
# Al final escucha en tiempo real: checa con tag, con huella y con codigo mientras corre.
param(
    [string]$Equipo = '192.168.3.151',
    [string]$Usuario = 'admin',
    [int]$Segundos = 60
)

$utf8 = New-Object System.Text.UTF8Encoding($false)
$OutputEncoding = $utf8
[Console]::OutputEncoding = $utf8

$clave = $env:HIK_PASSWORD
if (-not $clave) {
    $segura = Read-Host "Contrasena de $Usuario en $Equipo" -AsSecureString
    $clave = (New-Object System.Net.NetworkCredential('', $segura)).Password
}
$credencial = ("{0}:{1}" -f $Usuario, $clave).Replace('\', '\\').Replace('"', '\"')
$config = 'user = "' + $credencial + '"'

function Leer([string]$Titulo, [string]$Ruta) {
    Write-Host "`n=== $Titulo" -ForegroundColor Cyan
    Write-Host "GET $Ruta"
    $salida = ($config | curl.exe -sS -K - --digest -m 20 -w '\nHTTP %{http_code}\n' "http://$Equipo$Ruta") -join "`n"
    Write-Host $salida
    if ($salida -match 'HTTP 401') { throw 'El equipo rechazo las credenciales. Me detengo para no bloquear la cuenta.' }
}

Write-Host "Hora de esta PC: $(Get-Date -Format o)"
Leer '1. Hora y zona horaria del terminal' '/ISAPI/System/time'
Leer '2. Que datos de la persona se pueden cambiar (vigencia, limite de pases)' '/ISAPI/AccessControl/UserInfo/capabilities?format=json'

Write-Host "`n=== 3. Tiempo real durante $Segundos segundos" -ForegroundColor Cyan
Write-Host 'CHECA AHORA: primero con tag, luego con huella, luego con codigo.' -ForegroundColor Yellow
$config | curl.exe -sS -N -K - --digest -m $Segundos "http://$Equipo/ISAPI/Event/notification/alertStream"
Write-Host "`nListo. (Es normal ver 'Operation timed out': la escucha termina por tiempo.)"
