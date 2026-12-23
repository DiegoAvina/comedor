# Integración del DS-K1T342MFWX con Laravel por ISAPI

Equipo: DS-K1T342MFWX, firmware V3.16.1 build 230802. Uso: control de consumo de comedor, sin iVMS ni Revolution.

**De dónde sale cada dato**

| Marca | Significado |
|---|---|
| **[OFICIAL]** | Leído directamente en una página o PDF de Hikvision |
| **[OFICIAL-INDEXADO]** | De la wiki inglesa de Hikvision, que hoy da 404. Solo se vio lo que conserva el buscador |
| **[TERCERO]** | Código o foro ajeno a Hikvision |
| **[PROBADO]** | Comprobado en esta PC, contra un servidor local simulado y no contra el equipo |
| **[HIPÓTESIS]** | Deducción pendiente de confirmar en el equipo |

## 0. Resultado de la prueba en el terminal (2026-12-22)

Marca **[EQUIPO]**: respuesta real del DS-K1T342MFWX en 192.168.3.151. Manda sobre cualquier otra fuente de este informe.

| Tema | Resultado |
|---|---|
| `AcsEvent` y `AcsEventTotalNum` | **Funcionan** con el JSON enviado desde un archivo. Queda descartado un problema de formato. Había 97 eventos |
| `maxResults` | De 1 a **30** |
| `searchID` | De 1 a 64 caracteres |
| `startTime`, `endTime`, `minor` | Opcionales al parecer: la consulta sin fechas funcionó |
| `beginSerialNo`, `endSerialNo`, `timeReverseOrder` | El equipo los declara admitidos |
| Rostro válido | Llega como **5/75** |
| Huella válida | Llega como **5/38** |
| `currentVerifyMode` | `cardOrFaceOrFp` tanto con huella como con rostro: es el modo configurado, no el método usado |
| Número de empleado + clave (5/101) | **No está** entre los eventos que declara este firmware |
| Clave sola (5/181, según la wiki de Hikvision) | Sí está declarado. El modo activo, `cardOrFaceOrFp`, no incluye clave |
| Verificación remota (`remoteCheck`) | **`notSupport`** |
| Zumbador remoto | **`notSupport`** |

**Tres cuidados para el desarrollo**
- **Lecturas dobles reales:** la misma persona aparece dos veces con 3 y 4 segundos de diferencia. El margen para ignorarlas es necesario.
- **Los eventos no vienen ordenados por `serialNo`** (llegó el 34 antes que el 33). No sirve guardar solo "el último número": hay que releer una
  ventana de tiempo y dejar que el índice único descarte lo repetido.
- **Zona horaria incorrecta:** el terminal marca `-08:00` y el centro de México es `-06:00`. Su reloj parece mostrar la hora correcta, así que lo
  equivocado sería solo la zona [HIPÓTESIS]. Si Laravel la toma literal, cada comida quedaría 2 horas después y podría caer en otro turno.
  Hay que corregirla en el equipo antes de operar.

## 1. Causa del `badJsonFormat`

**El JSON era correcto, pero lo más probable es que llegara al equipo sin comillas.** Windows PowerShell 5.1 las quita
al pasar el texto a `curl.exe`. [PROBADO] con un servidor local que muestra lo que recibe:

| Forma de enviar | PowerShell 5.1 | PowerShell 7.6 |
|---|---|---|
| `-d $json` | **Inválido**: `{AcsEventCond:{searchID:COMEDOR001,...}}` | Válido |
| `-d` con comillas escapadas `\"` | Válido | **Inválido**: llegan las barras `\"` |
| `--data-binary "@archivo.json"` | Válido | Válido |

**Confirmado:** el mismo JSON, enviado desde un archivo, funcionó en el equipo [EQUIPO]. Los indicios previos eran:
- Las dos consultas, con estructuras distintas, dieron el mismo error de *formato*.
- Los errores de *contenido* de otros equipos tienen otro nombre: `badJsonContent`, `badParameters` o
  `MessageParametersLack` [TERCERO: [1](https://github.com/Iakovosv/Hikvision_access/issues/27), [2](https://github.com/niyirerayannick/attendance-agent)].

**Solución:** enviar siempre el JSON desde un archivo. Desde PHP este problema no existe.

## 2. Respuestas a las 12 preguntas

| # | Pregunta | Respuesta |
|---|---|---|
| 1 | Documentación ISAPI del modelo | No encontré una guía pública exclusiva del DS-K1T342MFWX. La más cercana es *ISAPI Developer Guide, Face Recognition Terminals, Value Series* (2024-05-29). Hay una copia subida por un usuario en Scribd; no pude leer si nombra este modelo. |
| 2 | Manual del firmware 230802 | No lo encontré público. Sí las **notas de versión** oficiales de ese firmware, que no describen ISAPI. Las guías se descargan del portal de socios (TPP) firmando un acuerdo. |
| 3 | Formato de `AcsEvent` | JSON con raíz `AcsEventCond` (sección 3). |
| 4 | Método de `AcsEventTotalNum` | **POST** [OFICIAL]. Por eso el GET da `methodNotAllowed`. Con GET solo existe `/capabilities`. |
| 5 | Estructura de `AcsEventTotalNumCond` | Sección 4 [OFICIAL]. La que usaron es correcta. |
| 6 | Campos obligatorios | TotalNum: `major` y `minor` [OFICIAL]. AcsEvent: sección 3. |
| 7 | ¿XML en lugar de JSON? | No. Las dos rutas llevan `?format=json` y solo encontré JSON documentado. |
| 8 | ¿Cambia entre firmwares? | Sí (sección 7). |
| 9 | Paginación | Sección 3. |
| 10 | Tiempo real | Sección 5. |
| 11 | Rostro exitoso | `major` 5 y `minor` 75, con `employeeNoString` (sección 6). |
| 12 | Laravel sin iVMS | Sección 8. |

## 3. `AcsEvent`: historial

```
POST /ISAPI/AccessControl/AcsEvent?format=json
GET  /ISAPI/AccessControl/AcsEvent/capabilities?format=json    <- dice qué acepta TU equipo
```
[OFICIAL-INDEXADO]. Se recomienda un tiempo de espera de 10 segundos.

```json
{
  "AcsEventCond": {
    "searchID": "COMEDOR001",
    "searchResultPosition": 0,
    "maxResults": 10,
    "major": 5,
    "minor": 75,
    "startTime": "2026-12-22T00:00:00-06:00",
    "endTime": "2026-12-22T23:59:59-06:00"
  }
}
```

No pude leer la página oficial de `AcsEventCond`, así que esta tabla se apoya en [TERCERO]:

| Campo | ¿Enviarlo? | Nota |
|---|---|---|
| `searchID` | Siempre | El mismo en todas las páginas. Un equipo rechazó un UUID: conviene un texto corto. |
| `searchResultPosition` | Siempre | Empieza en 0. |
| `maxResults` | Siempre | El límite varía: hay equipos con máximo 10 y ejemplos con 30 y 150. En este equipo, 30 [EQUIPO]. |
| `major`, `minor` | Siempre | Hay firmware que rechaza la consulta si falta `minor`. 0 significa todos. |
| `startTime`, `endTime` | Recomendado | **Con zona horaria** (`-06:00`). Un DS-K1T671MF las rechazó sin ella. |
| `beginSerialNo` | Evitar | Un DS-K1T343MX con V4.39.80 lo rechaza; este equipo declara admitirlo [EQUIPO]. |

**Respuesta** (estructura [OFICIAL-INDEXADO]; ejemplo abreviado de un [equipo real de terceros](https://community.home-assistant.io/t/rest-sensor-polling-does-not-work-from-the-second-scan/879490), DS-K1T805MBFWX):

```json
{
  "AcsEvent": {
    "searchID": "1",
    "responseStatusStrg": "MORE",
    "numOfMatches": 10,
    "totalMatches": 606,
    "InfoList": [
      { "major": 5, "minor": "...", "time": "2025-04-21T13:05:35+02:00", "serialNo": "935 a 956",
        "employeeNoString": "...", "name": "...", "userType": "normal", "currentVerifyMode": "fpOrPw" }
    ]
  }
}
```
Los valores `"..."` no venían en lo que pude leer. No es la respuesta de tu equipo.

**Paginación**
1. Enviar `searchResultPosition: 0`.
2. Si `responseStatusStrg` es `MORE`, sumar los eventos **recibidos** y repetir con el mismo `searchID`.
3. Terminar con `OK`, `NO MATCH` o una lista vacía.

## 4. `AcsEventTotalNum`: conteo [OFICIAL]

Fuente: [plataforma abierta de Hikvision](https://open.hikvision.com/hardware/v2/08%E5%8D%8F%E8%AE%AE%E9%80%8F%E4%BC%A0/%E6%98%8E%E7%9C%B8%E9%97%A8%E7%A6%81.html), secciones 4 y 5. Es genérica para control de acceso, no exclusiva del modelo.

```
POST /ISAPI/AccessControl/AcsEventTotalNum?format=json
GET  /ISAPI/AccessControl/AcsEventTotalNum/capabilities?format=json
```

| Campo | Tipo | Obligatorio |
|---|---|---|
| `major` | entero, 0 = todos | Sí |
| `minor` | entero, 0 = todos | Sí |
| `startTime`, `endTime` | fecha | No |
| `cardNo`, `name` | texto | No |
| `picEnable` | booleano | No |
| `beginSerialNo`, `endSerialNo` | entero | No |
| `employeeNoString` | texto, 1 a 32 | No |

Los códigos se envían **en decimal, nunca en hexadecimal**: 75, no `0x4b`.

```json
{ "AcsEventTotalNumCond": { "major": 5, "minor": 75 } }
```
```json
{ "AcsEventTotalNum": { "totalNum": 1 } }
```

## 5. Tiempo real

| Opción | Cómo funciona | ¿Cambia la configuración? |
|---|---|---|
| **`alertStream`** (recomendada) | Laravel abre `GET /ISAPI/Event/notification/alertStream` y el equipo manda eventos por esa conexión | **No** |
| `httpHosts` | El equipo hace POST a una URL de Laravel. Se configura con `PUT /ISAPI/Event/notification/httpHosts` | Sí |
| ISUP 5.0 | El equipo se conecta a un servidor propio de Hikvision. Pensado para sitios remotos | Sí |
| SDK (puerto 8000) | Biblioteca nativa HCNetSDK. No se usa directamente desde PHP | No |

Las notas de V4.48.0 agregan "Push SDK" como función nueva. V3.16.1 es anterior, así que no aplica al firmware actual; no encontré su documentación.

**Lo que se sabe de `alertStream`**
- La respuesta no termina y es `multipart/mixed`. Si se corta o deja de haber latidos, hay que reconectar [OFICIAL-INDEXADO].
- El separador se lee de la cabecera `Content-Type`. No encontré documentada la frecuencia de los latidos.
- En un **DS-K1T342MFWX** real, al reconectar el equipo **reenvía eventos anteriores** con `currentEvent: false`
  [TERCERO: [vvpich/hikvision-acs](https://github.com/vvpich/hikvision-acs), sobre todo con firmware V4.38.0].
- En un corte largo se pueden perder eventos. Por eso se combina con `AcsEvent`.

Los nombres cambian entre las dos vías:

| Historial (`AcsEvent`) | Tiempo real (`AccessControllerEvent`) |
|---|---|
| `major` | `majorEventType` |
| `minor` | `subEventType` |
| `time` | `dateTime` (fuera del objeto) |
| `employeeNoString`, `serialNo` | Iguales |

```json
{
  "dateTime": "2026-11-16T08:59:12+05:00",
  "eventType": "AccessControllerEvent",
  "eventState": "active",
  "AccessControllerEvent": {
    "majorEventType": 5, "subEventType": 75,
    "employeeNoString": "1001", "currentVerifyMode": "face", "serialNo": 5821
  }
}
```
Ejemplo de [TERCERO: [hikvision-best-practices](https://github.com/uchkunr/hikvision-best-practices/blob/master/docs/access-control/events.md)].

## 6. Códigos de eventos

[OFICIAL: [NET_DVR_ACS_ALARM_INFO](https://open.hikvision.com/hardware/structures/NET_DVR_ACS_ALARM_INFO.html)]. `major`: 1 alarma, 2 excepción, 3 operación, **5 evento de acceso**.

| `minor` (con major 5) | Hex | Significado | ¿Cuenta como consumo? |
|---|---|---|---|
| **75** | 0x4b | **Rostro autenticado** | **Sí** |
| 76 | 0x4c | Rostro: autenticación fallida | No |
| 80 | 0x50 | Rostro no reconocido | No |
| 104 | 0x68 | Falló la detección de persona real | No |
| 54 / 57 / 60 | 0x36 / 0x39 / 0x3c | Rostro + huella / clave / tarjeta | Si se permiten |
| 63 / 66 / 77 | 0x3f / 0x42 / 0x4d | Rostro + clave + huella / tarjeta + huella / ID | Si se permiten |
| 1 | 0x01 | Tarjeta válida | Si se permite |
| 38 | 0x26 | Huella válida | Si se permite |
| 39 | 0x27 | Huella fallida | No |
| 6 / 7 / 8 / 9 | 0x06 a 0x09 | Sin permiso / fuera de horario / vencida / tarjeta desconocida | No |
| 21 / 22 | 0x15 / 0x16 | Cerradura abierta / cerrada | No |

**Regla para un rostro exitoso:** `major == 5`, `minor == 75` y `employeeNoString` con valor.

- **No usar `currentVerifyMode` para saber el método.** Puede valer `cardOrFace` o `fpOrPw`: es el modo configurado. El método lo da `minor`.
- **Confirmar el 75 en tu equipo.** El proyecto probado en este modelo no llegó a observar 5/75, y avisa que los códigos varían entre firmwares.

## 7. Datos del modelo y del firmware

[OFICIAL: [notas de versión del DS-K1T342](https://assets.hikvision.com/prd/normal/all/files/202511/releasenote%5CDS-K1T342_Series_MinMoe_Terminal_Release_Note_V4.39.180_build250912.pdf)], que incluyen V3.16.1 build 230802:

- Capacidad: 1,500 rostros, 3,000 tarjetas, 3,000 huellas y **150,000 eventos**.
- El almacenamiento de eventos puede estar en modo de sobrescritura: los más viejos se pierden. Laravel debe guardar su copia.
- ISAPI e ISUP 5.0 soportados. El nivel antisuplantación es ajustable en este firmware.
- Hay versiones más nuevas (V3.16.1 build 240701, V4.38 y V4.39). Lo que leí no menciona cambios en `AcsEvent`, así que no hay motivo para actualizar por este error.

Diferencias vistas entre firmwares [TERCERO]: límite de `maxResults`, zona horaria obligatoria, rechazo de `beginSerialNo` y de UUID en `searchID`.

## 8. Arquitectura recomendada

**Requisito (2026-12-22):** hay varios comedores y cada persona tiene derecho a **una sola comida por turno** (también los nocturnos), a la hora que quiera.
Se identifica con tarjeta, huella o código. El segundo intento, en cualquier comedor, debe rechazarse o sonar.

```
 Comedor A ─┐                                     ┌─► sí: primera comida, se registra
 Comedor B ─┼─ alertStream ─► Laravel + MySQL ────┤
 Comedor C ─┘                 (¿ya comió?)        └─► no: rechazo en el terminal y sonido
                                   │
                                   └─► panel: consumos, intentos rechazados, empleados, comedores
```

Laravel es el único que sabe si alguien ya comió en otro comedor, por eso la decisión se toma ahí y no en cada terminal.

### Cómo impedir la segunda comida

Con el firmware actual (V3.16.1) la verificación remota y el zumbador **no están disponibles** [EQUIPO]. Quedan tres caminos:

| Opción | Cómo funciona | ¿Impide? | Qué requiere |
|---|---|---|---|
| **A. Actualizar y usar verificación remota** (recomendada) | El terminal pregunta en cada pase y Laravel responde sí o no | Sí, al instante | Actualizar el firmware (la más reciente es V4.48.40) |
| **B. Suspender a la persona tras comer** | Laravel cambia su vigencia en todos los terminales para que empiece en su siguiente turno | Sí, tras unos segundos | Escribir en los terminales en cada comida |
| **C. Solo alarma** | Laravel detecta el repetido y suena una PC o tableta con bocina | No, solo avisa | Un equipo con bocina por comedor |

**A. Verificación remota.** Las [notas de versión oficiales de V4.48.0](https://assets.hikvision.com/prd/normal/all/files/202603/releasenote%5CDS-K1T342_Series_MinMoe_Terminal_Release_Note_V4.48.0_build260212.pdf)
(que acumulan los cambios anteriores) nombran al DS-K1T342MF(W)X, e indican mejoras a la verificación remota: tipos de credencial, **texto y voz del
resultado definidos por el usuario** e ISAPI como canal predeterminado. Es decir, podría mostrar y decir "Ya consumió".
- Las notas **no dicen** si se puede pasar directo de V3.16.1 a V4.48.0 ni si se puede regresar. Consultarlo con Hikvision o el distribuidor.
- Probar primero en **un solo terminal**, con respaldo de su configuración y de las personas.
- Se activa en `AcsCfg` (`remoteCheckDoorEnabled`, `checkChannelType: "ISAPI"`). Por cada pase Laravel responde:

```
PUT /ISAPI/AccessControl/remoteCheck?format=json
```
```json
{ "RemoteCheck": { "serialNo": 5821, "checkResult": "failed", "info": "Ya consumio" } }
```
  `serialNo` es el del evento; `checkResult` es `success` o `failed`; `info` es opcional, de 1 a 32 caracteres [OFICIAL].
- El [manual oficial](https://enpinfo.hikvision.com/hkwsen/unzip/20260415170733_50405_doc/) confirma que se configuran el tiempo de espera y si acepta pases sin conexión.

**B. Suspender tras comer.** Usa `PUT /ISAPI/AccessControl/UserInfo/Modify?format=json` y el objeto `Valid` (`enable`, `beginTime`, `endTime`) [OFICIAL].
Si `beginTime` se pone al inicio de su siguiente turno, el terminal rechaza solo y la persona se reactiva sola aunque Laravel esté apagado
[HIPÓTESIS, sin probar]. Desventajas: hay unos segundos en que podría pasar en otro comedor, un terminal sin red no se entera, y la
persona queda suspendida para todo lo que use ese terminal.

**Decisión (2026-12-22): opción A**, probando en un solo terminal. Pasos en [actualizar-firmware.md](actualizar-firmware.md). B queda como alternativa si la
actualización no es posible.

### Reglas

| Caso | Resultado |
|---|---|
| Primera comida del turno | Se registra |
| Segundo intento, en cualquier comedor | No se registra como comida; queda como intento rechazado con comedor, hora y método |
| El mismo pase leído dos veces en segundos en el mismo terminal | Se ignora, sin alarma (margen configurable, por definir) |
| El mismo evento descargado dos veces | Se guarda una vez |

- **Garantía en MySQL:** índice único en `consumos` por **empleado + jornada**. Si alguien checa a la vez en dos comedores, solo uno entra.
- **Jornada = turno + fecha en que empezó el turno.** Si un nocturno entra el lunes en la noche y come el martes a las 2:00, la comida
  cuenta para el turno del lunes. Así el cambio de día no le da una segunda comida.
- **Horarios de turno configurables en el panel.** El diurno es de 8:00 a 17:30; el horario nocturno está por definir.
- **Métodos aceptados** (major 5): huella 38 y rostro 75 [EQUIPO]; tarjeta 1 y clave 181, por confirmar en la siguiente prueba.
- **Mismo número de empleado en todos los terminales**; si no, la misma persona contaría como dos.
- **La tarjeta y el código se pueden prestar.** Si eso es parte del problema, conviene exigir huella o rostro.

**Tablas:** `comedores`, `equipos`, `empleados`, `turnos`, `eventos` (único: equipo + `serialNo` + fecha y hora), `consumos` (único: empleado + jornada), `intentos_rechazados`, `correcciones` (autorizar una comida extra, con responsable y motivo).

**Procesos:** una conexión `alertStream` permanente por terminal para decidir al momento, más `AcsEvent` cada minuto para recuperar lo que se
haya perdido en un corte. Laravel debe correr en un servidor de la red que esté siempre encendido.

**Operación**
- Si el equipo responde 401, dejar de consultar: los intentos repetidos pueden bloquear la cuenta.
- Crear un usuario del equipo para Laravel en lugar de usar `admin`, si el equipo lo permite.
- Mantener en hora el equipo (NTP), porque la fecha del consumo sale de su reloj.
- iVMS puede seguir instalado; no participa en este flujo.
- Rostro y huella son datos biométricos: no copiarlos a Laravel. Basta con el número de empleado. Conviene revisar el aviso de privacidad.

## 9. Ejemplos ejecutables

Los dos son de **solo lectura** y están [PROBADOS] contra un simulador, todavía no contra el equipo.

**PowerShell con `curl.exe`:** [probar-isapi.ps1](probar-isapi.ps1). Pide la contraseña sin mostrarla.
```powershell
powershell -ExecutionPolicy Bypass -File docs\hikvision-comedor\probar-isapi.ps1
```

Una consulta suelta, válida en las dos versiones de PowerShell (`curl` pide la contraseña):
```powershell
[IO.File]::WriteAllText("$env:TEMP\acs.json", '{"AcsEventCond":{"searchID":"COMEDOR001","searchResultPosition":0,"maxResults":10,"major":0,"minor":0}}')
curl.exe --digest -u admin -H "Content-Type: application/json" --data-binary "@$env:TEMP\acs.json" "http://192.168.3.151/ISAPI/AccessControl/AcsEvent?format=json"
```

**PHP:** [ejemplo-isapi.php](ejemplo-isapi.php). Incluye conteo, historial paginado, tiempo real y clasificación del evento.

**XML:** no incluyo ejemplo para eventos porque no encontré ninguno documentado, e inventarlo iría contra lo que pediste.

## 10. Pendiente de confirmar en el equipo

Con [probar-bloqueo.ps1](probar-bloqueo.ps1), de solo lectura:
1. Hora y zona horaria configuradas.
2. Si permite modificar la vigencia de las personas (opción B).
3. Con qué código llegan el tag y la clave.
4. Cómo llega un evento por `alertStream` y si reenvía los anteriores.

## 11. Fuentes que no pude leer

- Wiki inglesa de Hikvision ([AcsEvent](https://tpp.hikvision.com/Wiki/ISAPI/Access%20Control%20on%20Person/GUID-7A5623B0-9906-4959-9E98-3BDEA9DE4024.html), [respuesta](https://tpp.hikvision.com/Wiki/ISAPI/Access%20Control%20on%20Person/GUID-7369C029-F7BD-40B8-B678-2C93C42F0C00.html), [tiempo real](https://tpp.hikvision.com/Wiki/ISAPI/Access%20Control%20on%20Person/GUID-D999F43B-89A9-4D85-A617-ED2CD0E3FD45.html)): da 404.
- [Descarga oficial de guías ISAPI](https://tpp.hikvision.com/download/ISAPI_OTAP): pide firmar un acuerdo. Es la vía para obtener el manual completo.
- [Guía Value Series en Scribd](https://www.scribd.com/document/797573521/ISAPI-Developer-Guide-Face-Recognition-Terminals-Value-Series-2024-05-29): solo se ve la portada.

Otra fuente de terceros usada: [ShipKit, paginación en un DS-K1T343MX](https://shipkit.davrapps.dev/en/blog/hikvision-isapi-access-control-events).
