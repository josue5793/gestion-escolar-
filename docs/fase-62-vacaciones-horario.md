# Fase 62 — Vacaciones + Horario ilustrativo (v3.2.82, recursos ?v=82)

Sin publicar. No incluye Bóveda de alumnos.

## Cambios
- **Vacaciones**: tabla aditiva autoasegurada `mensajes_vacaciones` (fila id=1, semilla 21 dic 2026–7 ene 2027, mensaje «¡Felices vacaciones! Nos vemos el 8 de enero»). Control en Mensajes → Control (profesor): guardar fechas/mensaje, activar ahora, terminar ahora. Reactivación automática el 8 ene o manual. Auditoría `vacaciones_on/off` en `mensajes_audit`.
- **Bloqueo en servidor**: alumno→compañero y chat grupal alumno reciben 403 en vacaciones. Sí puede leer mensajes/chat viejos y escribir al maestro. Maestro sí envía 1 a 1, masivo y chat. Bloqueos previos Fase 36 siguen mandando aparte.
- **Horario ilustrativo**: Inicio alumno muestra semana desde tabla `horarios` existente, solo Informática/Computación/Cultura Digital de su nivel+grupo; hoy resaltado; nota ilustrativo. Columnas aditivas autoaseguradas `horarios.materia` e `horarios.ilustrativo`. **No siembra, borra ni duplica filas.** Si materia viene vacía se infiere por nivel; si no hay filas/tabla, tarjeta oculta sin romper dashboard. Bachillerato solo Cultura Digital 1/1er semestre.

## Archivos del parcial
`index.php`, `styles.css`, `api/mensajes.php`, `api/cuentas-alumno.php`, `js/app-alumno.js`, `js/app-mensajes.js`, `README.md`, `prueba-fase62.js`. Sin `config.php` ni secretos.

## Publicación (cuando Josué apruebe)
1. Subir `fase-62-parcial.zip` a `/gestionescolarcev.infinityfreeapp.com/htdocs`, verificar tamaño y extraer ahí.
2. Mover fuera de `htdocs` README.md y prueba-fase62.js; no dejar ZIP en htdocs. No tocar `config.php`.
3. Verificar login carga, recursos `?v=82`, pie v3.2.82.
4. Profesor: Mensajes → Control → bloque Vacaciones con fechas 2026-12-21 a 2027-01-07.
5. Alumno: Inicio muestra horario semanal ilustrativo o sin tarjeta si su grupo no tiene filas; Mensajes/Chat leen normal fuera de vacaciones.
6. Prueba controlada: activar vacaciones, alumno→compañero/chat 403, alumno→maestro OK, maestro→alumno/chat OK; terminar vacaciones y confirmar reactivación.

## Pruebas locales
- `node prueba-fase62.js` → 22 ok, 0 fallos.
- `php -l` index/mensajes/cuentas-alumno OK. `node --check` app-alumno/app-mensajes OK.
- Sin prueba MySQL/producción/teléfono.

## Riesgos
- Si `horarios` producción trae otras materias con `materia` vacía, se inferirán como Sala de Cómputo; revisar filas antes/después de publicar y llenar `materia` donde aplique.
- Reloj servidor adelantado ~6–7 min: vacaciones usa fecha America/Mexico_City por día completo.
- Activar vacaciones no borra mensajes; solo bloquea envío alumno→compañero/chat.
