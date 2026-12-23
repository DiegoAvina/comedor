# Abre el panel del comedor y los dos procesos que atienden a los terminales. Cada uno queda en su ventana.
#   powershell -ExecutionPolicy Bypass -File iniciar.ps1
Set-Location $PSScriptRoot
$php = Join-Path $HOME '.config\herd\bin\php85\php.exe'
if (-not (Test-Path $php)) { throw 'No encontre PHP 8.5 de Herd.' }

Start-Process $php -ArgumentList 'artisan', 'serve', '--port=8000'
Start-Process $php -ArgumentList 'artisan', 'schedule:work'
Start-Process $php -ArgumentList 'artisan', 'comedor:escuchar'
Start-Sleep -Seconds 3
Start-Process 'http://localhost:8000'
