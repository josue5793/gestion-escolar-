# Fase 67 — Límite de intentos login alumno (issue #4)

Estado: **publicada en producción v3.2.87** (17 dic 2026).

- Login web alumno: intentos por IP + identificador cifrado con SHA-256.
- Fallos 1 y 2: mensaje claro con conteo.
- Tercer fallo: aviso en campana del profesor identificando alumno/grupo, sin contraseña intentada; espera 1 minuto.
- Espera progresiva: 4.º fallo 5 min, 5.º 15 min, 6.º o más 30 min.
- Éxito limpia intentos. Ventana de conteo 1 hora; limpieza diaria.
- Tablas aditivas `cuentas_alumno_login_intentos` y `cuentas_alumno_login_avisos`.
- Auditoría `login_intentos_aviso` sin secretos.
- Tocar aviso en campana lo marca visto y abre Administrar alumnos.

Publicada y verificada en producción; issue #4 cerrado.
