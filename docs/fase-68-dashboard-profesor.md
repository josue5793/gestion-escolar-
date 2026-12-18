# Fase 68 — Dashboard del profesor (issue #2, Fase 1)

Estado: **publicada v3.2.88** en producción (17 dic 2026).
Construcción del desarrollador B en la rama
`feature/issue-2-dashboard-profesor`, commit `e4d37b2`, integrada sobre
la fuente local v3.2.87 (Fase 67). Propuesta y maqueta en
`propuesta-issue-2-dashboard-profesor.md` y
`propuesta-issue-2-maqueta.html`; las fases 2-5 siguen sin construir y
el issue #2 sigue abierto.

## Qué trae

- **Inicio útil**: botón «Tomar asistencia · nivel grupo» en la tarjeta
  de clase actual, visible solo cuando hay clase activa con nivel y
  grupo (`inicioMostrarBotonAsistencia_` en `js/app-inicio.js`, datos de
  `api/inicio.php`). Un clic deja la preselección (nivel, grupo y fecha
  de hoy) en `sessionStorage` (`f2_asis_pre`) y abre Asistencia con la
  lista precargada. Sin clase activa, Inicio queda como antes.
- **Acciones rápidas diarias antes del resumen**: Asistencia, Tareas,
  Calificaciones y Mensajes; el resumen general (KPIs) baja después,
  bajo «Resumen del día», y el estado del sistema sigue al final.
- **Preselección siempre que se pide**: en Asistencia, la preselección
  pedida desde Inicio se aplica aunque la vista ya se hubiera visitado
  en la sesión, y pone la fecha de hoy antes de cargar la lista.
- **Barra fija de guardado en Asistencia**: marcados/faltantes y botón
  «Guardar asistencia» siempre visibles (`position: sticky`), solo con
  lista cargada; en celular el botón ocupa todo el ancho.

## Archivos

- `index.php` — botón en clase actual, orden de Inicio, barra fija y
  versión v3.2.88 con recursos `?v=88`.
- `js/app-inicio.js` — mostrar/ocultar el botón y el clic a Asistencia.
- `js/app-asistencia.js` — preselección pedida, fecha y resumen de barra.
- `styles.css` — estilos Fase 68 al final.
- Docs: este archivo, propuesta/maqueta issue #2, `README.md` y
  `docs/README.md`.

Sin cambios de base de datos, permisos, endpoints ni datos de alumnos.
No se tocó `config.php`.

## Publicación

Publicada en producción el 17 dic 2026 como v3.2.88 (recursos
`?v=88`), y seguida por la Fase 69 v3.2.89. El issue #2 sigue
abierto: quedan las fases 2-5 de la propuesta.
