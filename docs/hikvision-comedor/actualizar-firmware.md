# Actualizar un terminal para probar el rechazo desde Laravel

**Equipo:** solo 192.168.3.151 (DS-K1T342MFWX, V3.16.1 build 230802). Ya tenemos su prueba "antes", así que podremos comparar.
El de 192.168.3.157 **no se toca** hasta terminar.

**Versión:** V4.48.40 build 260629, la más reciente que publica Hikvision para esta serie.

## 1. Antes: preguntar al distribuidor

Las notas de versión que pude leer (hasta V4.48.0) no lo aclaran, y equivocarse puede dejar el equipo inservible:

> Tengo un DS-K1T342MFWX con V3.16.1 build 230802 y quiero pasar a V4.48.40 build 260629.
> 1. ¿Puedo actualizar directo o necesito una versión intermedia?
> 2. ¿Este firmware corresponde a mi equipo y región? ¿Uso el archivo NEU o el STD?
> 3. ¿Se conservan personas, tarjetas, huellas y rostros?
> 4. ¿Puedo regresar a V3.16.1 si algo falla?

Tenga a mano el número de serie. NEU y STD son dos variantes que aparecen en las notas de versión; no hay que mezclarlas.

## 2. Respaldar

En el navegador, `http://192.168.3.151`, o en la pantalla del equipo. En V3.16.1 los nombres del menú pueden variar.

- [ ] **Configuración:** Maintenance > Backup and Reset > Export.
- [ ] **Personas, rostros y eventos:** en la pantalla del equipo, Data > Export Data, con una memoria USB.
- [ ] **Huellas y tarjetas:** confirmar que quedaron en el respaldo. El manual no menciona las huellas; conviene probar con pocas personas y
      estar listos para volver a registrarlas.
- [ ] Anotar IP, máscara, puerta de enlace y zona horaria.

## 3. Descargar

Desde la [página oficial del DS-K1T342MFWX-E1](https://www.hikvision.com/en/products/Access-Control-Products/terminals/face-recognition-terminal/ds-k1t342mfwx-e1/),
sección de firmware: `Firmware_V4.48.40_260629`. Las notas de V4.48.0 indican que la versión con PoE (E1) y la normal usan el mismo firmware.

No usar archivos de foros ni de otras páginas.

## 4. Actualizar

- [ ] Hacerlo cuando nadie use el comedor.
- [ ] Conectar por cable de red, no por Wi-Fi.
- [ ] Descomprimir el archivo; el equipo usa el `.dav`.
- [ ] En el navegador: Maintenance > Upgrade, elegir el archivo y pulsar **Upgrade**.
- [ ] **No apagar ni desconectar** hasta que reinicie solo.

También se puede con una memoria USB que contenga `digicap.dav`: Maint. > Device Upgrade.

## 5. Comprobar

- [ ] La versión nueva aparece y las personas siguen registradas.
- [ ] Tag, huella y rostro funcionan.
- [ ] **Zona horaria correcta** (hoy marca `-08:00`): System and Maintenance > System Configuration > System > System Settings > Time Settings.
- [ ] Repetir la prueba de solo lectura. El punto 8 ya no debe decir `notSupport`:

```powershell
powershell -ExecutionPolicy Bypass -File C:\laragon\www\checador-revolution\docs\hikvision-comedor\probar-isapi.ps1
```

## 6. Verificación remota (todavía no activarla)

Está en Access Control > Parameter Settings > Terminal Parameters. **No activarla hasta tener lista la prueba en Laravel**: mientras nadie
responda, el terminal podría rechazar a todos.

| Ajuste del manual | Para qué sirve en el comedor |
|---|---|
| Remote Verification | El terminal pregunta antes de aceptar |
| Timeout Duration of Remote Verification | Cuánto espera la respuesta de Laravel |
| Offline Remote Verifying Unlocking | Si acepta o no cuando está sin conexión |
| Verify Credential Locally | El terminal también revisa los permisos de la persona |
| Verifying Person Type Remotely | A qué tipo de personas se aplica |

Además, System and Maintenance > Preference > Custom Prompt permite cargar una voz propia (WAV, máximo 512 KB), por ejemplo "Ya consumió".

## Fuentes oficiales

- [Manual del DS-K1T342 (2026)](https://enpinfo.hikvision.com/hkwsen/unzip/20260415170733_50405_doc/), base de los menús de esta guía. Corresponde a firmware reciente.
- [Notas de versión V4.48.0](https://assets.hikvision.com/prd/normal/all/files/202603/releasenote%5CDS-K1T342_Series_MinMoe_Terminal_Release_Note_V4.48.0_build260212.pdf).
- [Notas de versión V4.48.40](https://assets.hikvision.com/prd/normal/all/files/202607/releasenote%5CDS-K1T342_Series_MinMoe_Terminal_Release_Note_V4.48.40_build260629.pdf): no pude leerlas; conviene revisarlas antes de actualizar.
