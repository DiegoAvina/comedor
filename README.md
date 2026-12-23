# Control de Comedor

Registra una comida por empleado y turno, en todos los comedores, con terminales Hikvision DS-K1T342.
Laravel 13, Livewire y MySQL (base `comedor`). Requiere PHP 8.4 o superior; en esta PC, `php85` de Herd.

## Primera vez

    php85 artisan comedor:usuario correo@empresa.com "Nombre"     # pide la contraseña sin mostrarla
    powershell -ExecutionPolicy Bypass -File iniciar.ps1

En el panel (http://localhost:8000): **Configuración** (comedores y turnos), **Terminales** (conectar y traer empleados) y **Empleados** (turno de cada quien).

## Cómo decide

- Una comida por empleado, turno y jornada. La jornada es el día en que empezó el turno, y cambia 2 horas antes de la entrada.
- Dos lecturas en el mismo terminal en 10 segundos son un solo pase.
- Un índice único en MySQL impide dos comidas aunque alguien cheque a la vez en dos comedores.
- Una comida extra requiere autorización con motivo; queda guardado el responsable.
- Se usa la hora que muestra el reloj del terminal, no la zona que declara.

Los márgenes están en `config/comedor.php`.

## Procesos

| Comando | Para qué |
|---|---|
| `artisan schedule:work` | Consulta los terminales cada minuto y recupera lo perdido |
| `artisan comedor:escuchar` | Recibe los pases al instante; lo necesita la pantalla con sonido |

El sistema **solo lee** de los terminales. Rechazar el pase en el propio terminal requiere actualizar su firmware: ver `docs/hikvision-comedor/`.

## Pruebas

    php85 artisan test
