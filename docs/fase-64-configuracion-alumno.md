# Fase 64 — Configuración del alumno (#5 + #6)

Publicada en producción el 17 dic 2026. Versión v3.2.84,
recursos `?v=84`. Rama origen: `feature/issue-5-configuracion-alumno`.

- Zona **Configuración** en el portal web del alumno: datos mínimos de
  su cuenta en solo lectura y cambio de contraseña con la actual.
- Vista previa del maestro: no recibe correo ni usuario y el
  formulario queda deshabilitado; el servidor también bloquea el
  cambio con 403.
- Límite: 5 intentos fallidos de contraseña actual bloquean el cambio
  15 minutos (`cuentas_alumno_cambio_intentos`, tabla aditiva).
- Auditoría sin secretos en `cuentas_alumno_audit`: cambio correcto y
  bloqueo por intentos; nunca contraseñas ni hashes.
- Sesiones: columna aditiva `cuentas_alumno.sesion_version`. Cambiar o
  restaurar la contraseña la incrementa; otros dispositivos quedan
  fuera en su siguiente petición. La sesión que cambia se regenera y
  sigue abierta. Login web y app guardan la versión vigente.
- `mi_cuenta` minimizado: nombre, nivel, grado, tiene_cuenta, correo,
  usuario, estado, activo y vista_previa. Sin foto, fechas ni hash.

Publicación verificada en producción v3.2.84. Issues #5 y #6 cerrados.
