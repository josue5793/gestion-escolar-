# Fase 69 — Emoticones en mensajes del alumno (issue #8)

Estado: **publicada v3.2.89** en producción (17 dic 2026), sobre la
Fase 68 v3.2.88. Recursos `?v=89`.

## Qué trae

- Selector **«😊 Emoticones»** en los dos lugares donde escribe el
  alumno: mensaje individual («Nuevo mensaje»/Responder) y chat grupal.
- 64 emoticones estándar Unicode en 4 grupos: Caritas, Gestos y
  corazón, Escuela y Naturaleza y más. Sin imágenes, stickers,
  archivos externos ni endpoints nuevos.
- Al tocar uno se inserta como texto en la posición del cursor (o
  reemplaza la selección), respeta el máximo de 2000 caracteres,
  actualiza el contador y deja el cursor listo para seguir escribiendo.
- Panel en flujo, usable en celular y PC: botones táctiles de al menos
  44 px, rejilla de 6 columnas en celular y 8 en pantallas anchas,
  cierre con Escape o tocando fuera y `aria-expanded`/etiquetas.
- Si el envío está bloqueado, el botón se deshabilita igual que el
  cuadro de texto; en vacaciones también se deshabilita en el chat
  grupal. En mensaje individual sigue disponible para escribir al
  maestro durante vacaciones.
- Como el emoticono viaja dentro del mismo texto, destinatario,
  docente y Supervisión lo ven igual. La moderación existente no se
  tocó: clasifica el mensaje completo como antes.

## Archivos

- `index.php` — botones/paneles en mensaje individual y chat grupal;
  versión v3.2.89 con recursos `?v=89`.
- `js/app-mensajes.js` — catálogo, apertura/cierre, inserción en el
  cursor, límite/contador y sincronización con bloqueos.
- `styles.css` — barra, panel y rejilla responsiva Fase 69.
- Docs: este archivo, `README.md` y `docs/README.md`.

Sin cambios de base de datos, permisos, endpoints, moderación ni
datos de alumnos. No se tocó `config.php`.

## Publicación

Publicada en producción el 17 dic 2026 como v3.2.89 (recursos
`?v=89`). Issue #8 cerrado con esta fase.
