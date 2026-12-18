# Fase 70 — Dashboard del profesor, issue #2 Fases 2+3

**Estado:** integrada y **publicada en producción** el 17 dic 2026.
Versión **v3.2.90**, recursos `?v=90`.

Integración manual (sin merge directo) de la rama
`feature/issue-2-dashboard-profesor`, commits `17d080c` (Fase 2) y
`18a048f` (Fase 3), sobre la fuente local v3.2.89. Se preservan Fase 68
(dashboard Fase 1: asistencia en 1 clic, acciones rápidas, barra fija de
guardado) y Fase 69 (emoticones del alumno, issue #8). Del commit
`17d080c` solo se tomaron los cambios propios de la Fase 2; la
sincronización de issue #3/Fase 67 que también traía ya estaba en la
fuente local y no se duplicó.

## Fase 2 — Correcciones de confianza

- Esquemas de evaluación: «Agregar rasgo» y «Guardar esquema» arrancan
  deshabilitados y solo se activan con nivel elegido (guardar, además,
  solo para master): ningún botón promete una acción que va a fallar.
- Contador de Alumnos: el total superior refleja también la búsqueda
  activa («N resultado(s) para «…» · de M alumno(s) con los filtros»),
  conservando el aviso de dados de baja.
- Mensajes del profesor: al abrir «Nuevo mensaje» la lista de la carpeta
  se oculta (ya no queda visible bajo el formulario).
- Descripción larga de Alumnos colapsable («¿Cómo funciona esta lista?»).
- Verificado sin cambio: en Horarios, Editar/Eliminar y el CRUD ya se
  ocultaban a usuarios no master.

## Fase 3 — Pendientes de hoy y menú reagrupado

- **Pendientes de hoy** en Inicio, con conteos reales de `api/inicio.php`
  (`pendientes`) y próximo evento del calendario; cada renglón lleva a su
  acción en 1 clic. Solo conteos y grupos, sin contenidos de mensajes ni
  datos personales. Si una tabla aún no existe, ese pendiente llega
  `null` y se muestra «Sin datos» sin tumbar los demás.
  - Asistencia sin tomar: solo grupos cuya clase de hoy **ya empezó**
    (inicio ≤ ahora) y aún no tienen asistencia de hoy; las clases que
    aún no tocan no cuentan como pendiente. Tocar precarga nivel, grupo
    y fecha de hoy en Asistencia.
  - Tareas por calificar: entregas en estado `entregada`; tocar entra
    directo a «Por calificar».
  - Mensajes sin leer: los del profesor en **Recibidos**
    (`para_tipo='maestro'`, su propio id), no los de Supervisión, que
    siguen en la campana; tocar abre Mensajes en Recibidos.
  - Avisos: próximo evento del calendario; tocar abre Calendario.
  - Sin pendientes: «Todo al día».
- **Menú reagrupado** sin cambiar permisos: «Hoy» → «Mi clase»,
  «Alumnos» → «Mis alumnos»; Administrar alumnos, Promoción y Bóvedas de
  alumnos bajan a «Sistema» (menos prominentes). Contadores en Tareas y
  Mensajes (ocultos en cero, `99+` como tope).
- **Asistencia precargada al entrar**: al entrar a la vista se precarga
  la clase actual de hoy (el selector queda como cambio, no como
  requisito); cambiar de pestaña interna no reinicia la selección.

## Archivos

- `index.php` — versión v3.2.90 `?v=90`, menú reagrupado con contadores,
  bloque «Pendientes de hoy», descripción de Alumnos colapsable y botones
  de esquema deshabilitados sin nivel.
- `styles.css` — filas de pendientes y contador del menú.
- `api/inicio.php` — conteos `pendientes` con try/catch por conteo.
- `js/app-inicio.js` — render de pendientes y contadores, accesos en 1 clic.
- `js/app-asistencia.js` — precarga de clase actual al entrar.
- `js/app-tareas.js` — entrada directa a «Por calificar» desde pendientes.
- `js/app-alumnos.js` — contador superior con búsqueda activa.
- `js/app-calificaciones.js` — botones de esquema según nivel/master.
- `js/app-mensajes.js` — ocultar lista al abrir «Nuevo mensaje»
  (emoticones de Fase 69 intactos).

Sin BD nueva, sin endpoints nuevos, sin cambios de permisos ni de
`config.php`.

## Pruebas

- `node --check` en los JS tocados.
- Prueba estática Fase 70 (ver paquete): versión/recursos, pendientes,
  decisiones de conteo, menú/contadores, Fase 2 y preservación de
  Fase 68/69.
- Verificación de sintaxis realizada antes de publicar.

## Publicación y pendiente

Publicada en producción como v3.2.90 el 17 dic 2026. Issue #2 sigue
abierto: quedan las fases 4-5 de la propuesta. Pendiente de prueba en uso
real: Inicio con y sin pendientes, contadores, asistencia precargada,
esquemas sin nivel, contador de Alumnos con búsqueda y «Nuevo mensaje».
