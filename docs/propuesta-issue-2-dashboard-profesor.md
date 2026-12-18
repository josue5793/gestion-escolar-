# Propuesta issue #2 — Dashboard del profesor

**Estado:** propuesta aprobada por Josué el 17 de diciembre de 2026.
La **Fase 1** se construyó en esta rama y Josué la llevó a
producción. La **Fase 2** (correcciones de confianza, rápidos 4-6)
quedó construida en esta misma rama el 17 de diciembre de 2026
esperando su revisión y publicación. La **Fase 3** (Pendientes de
hoy, menú reagrupado con contadores y asistencia precargada al
entrar) quedó construida en esta misma rama el 17 de diciembre de
2026 esperando su revisión y publicación; las fases 4-5 siguen sin
construir. Nota: «Pendientes de hoy» es la Fase 3 de esta propuesta,
no la Fase 2. En Horarios, Editar/Eliminar y el CRUD ya se ocultaban
a usuarios no master en el código (en la prueba en vivo se vieron
porque la cuenta era master); se verificó sin cambio.
**Base:** código en `main` v3.2.86, prueba en vivo de solo lectura del
17 de diciembre de 2026 y dirección aprobada por Josué ese día con maqueta.
**Maqueta acompañante:** `docs/propuesta-issue-2-maqueta.html`
(datos de ejemplo inventados; abrir en el navegador).

## Resumen

El sistema ya tiene casi todas las piezas: Inicio trae reloj, clase actual,
agenda del día y KPIs con datos vivos (`index.php:935-1026`,
`js/app-inicio.js`); el menú ya está agrupado (`index.php:871-923`); la
búsqueda global Ctrl+K y la campana existen (`index.php:836-868`).

El problema no es falta de funciones, es **orden y foco**: Inicio se lee
como panel de administrador (conteos generales, estado del sistema) y no
responde la pregunta del profesor al entrar: **«¿qué me toca hacer ahorita?»**.
La acción más frecuente del día —tomar asistencia de la clase actual— exige
salir de Inicio, entrar a Asistencia y elegir nivel, grado, periodo y fecha
(`index.php:1141-1161`), aunque el sistema ya sabe qué clase es.

Dirección aprobada (no se reabre): dashboard alrededor del día del profesor.

1. **Clase actual y siguiente**, con botón directo a asistencia de ese grupo.
2. **Pendientes de hoy**: asistencia sin tomar, tareas por calificar,
   mensajes sin leer, avisos.
3. **Accesos rápidos**: Asistencia, Tareas, Calificaciones, Mensajes.
4. **Resumen general al final** (KPIs y estado del sistema bajan, no desaparecen).
5. **Menú agrupado** Mi clase / Mis alumnos / Planeación y evaluación /
   Sistema, con lo administrativo menos prominente. **Sin cambiar permisos**:
   el alcance total del docente es diseño intencional de Josué; esconder no
   es prohibir.

Reglas del issue que la propuesta respeta: acción principal visible al
principio, colores CEV (`styles.css:8-35`), uso real en clase con celular
y PC, pocos clics, sin romper funciones, IDs ni flujos.

## Auditoría por zona

### Inicio (`index.php:935-1026`)
- **Qué se ve primero:** saludo, tarjeta de clase actual con reloj y agenda,
  etapa del ciclo. Bien encaminado.
- **Acción principal:** «Ver en Ahora» (`index.php:961`). Es informativa,
  no operativa: lleva a mirar, no a hacer. Tomar asistencia de esa clase
  cuesta 5+ pasos (salir, Asistencia, nivel, grado, periodo, fecha, cargar).
- **Falta:** pendientes accionables. No hay tareas por calificar ni mensajes
  sin leer como lista de trabajo (la campana los cuenta, pero no los lista
  como pendientes del día).
- **Sobra arriba:** KPIs de conteo general (Grupos Activos, Planeaciones)
  y «Estado del sistema» (MySQL) ocupan la mitad de la pantalla; son de
  consulta/administración, no de clase. En celular empujan todo hacia abajo.
- **Acciones rápidas** (`index.php:989-1016`) duplican el menú y no coinciden
  con lo frecuente: faltan Tareas, Calificaciones y Mensajes; sobran Horarios
  y Reportes como acceso diario.

### Menú lateral (`index.php:871-923`)
- Ya agrupado (Hoy / Alumnos / Planeación y evaluación / Sistema), con
  iconos y `aria-label`. Buena base.
- 16 destinos con el mismo peso visual. Lo administrativo (Administrar
  alumnos, Promoción, Configuración, Bóvedas) compite con lo diario.
- Sin indicadores de pendiente en el menú (mensajes sin leer, tareas por
  calificar solo se ven en la campana).
- En celular es hamburguesa (`index.php:836`): cada cambio de módulo son
  2 toques. Para lo frecuente conviene barra inferior o accesos en Inicio.

### Ahora (`index.php:1404-1425`, `js/app-ahora.js`)
- Reloj, etapa, clase activa con su planeación y clases de hoy. Útil, pero
  duplica la tarjeta de clase de Inicio: dos pantallas para «qué clase es».
- Sin acción directa desde la clase activa (asistencia, observación, tarea
  de ese grupo). Es una vista de lectura en el momento de más prisa.

### Asistencia (`index.php:1126-1214`, `js/app-asistencia.js`)
- Flujo correcto y con «Todos presentes/ausentes» (`index.php:1167-1168`),
  pero arranca en blanco: hay que elegir nivel, grado, periodo y fecha y
  pulsar «Cargar lista» aunque el horario ya dice el grupo de ahora.
- «Guardar asistencia» queda al final de la lista (`index.php:1171`): con
  22-30 alumnos en celular es scroll largo para confirmar; sin barra fija.
- Sin resumen visible de marcados/faltantes mientras se marca (el resumen
  existe, `index.php:1164`, pero no acompaña el scroll).

### Alumnos (`index.php:1027-1125`, `js/app-alumnos.js`)
- Buscador sin acentos y filtros funcionales (verificado en vivo).
- Descripción larga al inicio (`index.php:1029`) empuja la lista hacia
  abajo en cada visita; es ayuda de primera vez, no de uso diario.
- Acciones por alumno numerosas (Ver como alumno, Reporte, Editar, Cambiar
  grupo, Dar de baja) con peso parecido: la frecuente (Reporte) no destaca
  y la peligrosa (Dar de baja) no se distingue lo suficiente.
- Contador superior no refleja la búsqueda activa (hallazgo en vivo).
- Tabla ancha en celular: scroll horizontal para acciones.

### Calificaciones (`index.php:1570-1807`, `js/app-calificaciones.js`)
- Cinco pestañas (Classroom, Captura manual, Lote, Esquemas, Tabla): la
  pantalla más densa del sistema (238 líneas de vista, JS de 1,162).
- Arranca en Sincronizar con Classroom; la captura frecuente queda detrás.
- «Guardar esquema» activo sin nivel elegido (hallazgo en vivo): permite
  un error evitable.
- Tabla con scroll horizontal en celular; rasgos/temas en 11px
  (`styles.css:1635-1637`), difíciles de leer en clase.

### Tareas (`index.php:1808-1900`, `js/app-tareas.js`)
- Crear tarea y «Por calificar» existen, pero el pendiente (entregas sin
  calificar) no se anuncia ni en Inicio ni en el menú: hay que entrar a ver.
- Formulario de nueva tarea largo en una sola columna; en celular, crear
  una tarea rápida entre clases cuesta scroll y campos.

### Mensajes (`index.php:2373-2503`, `js/app-mensajes.js` 2,864 líneas)
- La zona más pesada: chats grupales, por alumno (112 en vivo), nuevo
  mensaje, Supervisión (últimos 200, carga lenta) y Control.
- «Nuevo mensaje» se anexa bajo la lista de Supervisión en vez de
  reemplazarla (hallazgo en vivo): parece que no pasó nada al tocarlo.
- Listas largas sin paginación; en celular, llegar a un chat concreto es
  scroll largo. Sin atajo «sin leer primero» visible al entrar.

### Horarios (`index.php:1338-1403`)
- Parrilla de todos los profesores con filtros; útil de consulta.
- Editar/Eliminar visibles junto al aviso de solo-master (hallazgo en
  vivo): botones que prometen y luego niegan.
- En celular la parrilla colapsa a 1 columna (`styles.css:656`): se pierde
  la lectura semanal; mejor «mi día / mi semana» por defecto.

### Planeación (`index.php:2021-2282`, `js/app-planeacion.js`)
- Muy completa (secuencias, mensual, sesiones, Drive, Gemini) y por eso
  mismo intimidante: 262 líneas de vista, muchos botones con peso parecido
  (Generar, Guardar, Importar, Subir, Imprimir).
- Lo frecuente —ver la planeación de la clase de hoy— no está al principio;
  ya existe en Ahora, pero no se enlaza desde aquí.

### Exámenes (`index.php:1901-2020`)
- Crear, Mis exámenes, Resultados, Calificados, Exportar: flujo claro.
- Inconsistencia en vivo: la tabla interna marca 0 registros mientras
  «Mis exámenes» sí lista formularios; genera desconfianza en el dato.

### Reportes (`index.php:1467-1569`, `js/app-reporte-alumno.js`)
- Por alumno, por grupo y asistencia diaria, con imprimir/exportar.
- Tres formularios parecidos apilados: hay que leer para saber cuál es
  cuál. La búsqueda global ya resuelve el caso frecuente (alumno), pero
  Reportes no lo aprovecha como entrada principal.

### Configuración (`index.php:2569-2865`, `js/app-configuracion.js`)
- 297 líneas: perfil, escuela, periodos, esquemas, Gemini, base de datos,
  usuarios. Es administración, no clase; hoy tiene el mismo peso en el
  menú que Asistencia.
- Mezcla lo personal (Mi perfil/foto, lo único que un profesor toca) con
  lo crítico (BD, usuarios) sin separación visual de riesgo.

### Transversal
- **Celular:** hay media queries abundantes, pero varias tablas dependen de
  scroll horizontal y hay textos de 11-12px en datos de trabajo.
- **Estados vacíos:** existen («sin calificaciones» correcto en vivo), pero
  no siempre dicen el siguiente paso.
- **Confirmaciones:** acciones destructivas (baja, eliminar, vaciar bandeja)
  deben distinguirse siempre con color y confirmación explícita.
- **Rendimiento percibido:** listas sin paginación (Supervisión 200,
  Administrar alumnos ~250 filas) y cargas sin esqueleto: la pantalla
  «Cargando…» sin indicar qué falta.
- **Accesibilidad:** buen uso de `aria-label` y roles; falta revisar foco
  visible, tamaño táctil mínimo (44px) en acciones de fila y contraste de
  textos pequeños `--ink-soft` sobre fondos suaves.

## Lista priorizada

Esfuerzo: S = horas, M = 1-3 días, L = semana+. Impacto: diario = cada
profesor, cada día.

### Rápido de corregir (S, impacto inmediato)
1. Botón «Tomar asistencia» en la tarjeta de clase actual de Inicio,
   precargando grupo/periodo/fecha. (S, diario)
2. Acciones rápidas de Inicio = Asistencia, Tareas, Calificaciones,
   Mensajes. (S, diario)
3. Bajar KPIs generales y Estado del sistema al final de Inicio. (S)
4. Ocultar/desactivar Editar/Eliminar de Horarios si no es master. (S)
5. Desactivar «Guardar esquema» sin nivel; contador de Alumnos que refleje
   la búsqueda; «Nuevo mensaje» reemplaza la lista, no se anexa. (S)
6. Descripción larga de Alumnos colapsable («¿Cómo funciona?»). (S)
7. Barra fija inferior en Asistencia con marcados/faltantes + Guardar. (S-M, diario)

### Impacto alto (M)
8. **Pendientes de hoy** en Inicio: asistencia sin tomar por grupo de hoy,
   tareas por calificar, mensajes sin leer, avisos; cada renglón lleva
   directo a la acción. Requiere un endpoint de pendientes o ampliar
   `api/inicio.php`. (M, diario)
9. Menú reagrupado Mi clase / Mis alumnos / Planeación y evaluación /
   Sistema + contadores de pendiente en Mensajes y Tareas. (M)
10. Asistencia precargada con la clase actual al entrar (sin elegir 4
    campos); selector de grupo como cambio, no como requisito. (M, diario)
11. Ahora con acciones de la clase activa (asistencia, observación, tarea)
    o fusionar su tarjeta en Inicio y dejar Ahora como agenda del día. (M)
12. Mensajes: «Sin leer» primero, paginación o carga por partes en
    Supervisión, buscador fijo arriba. (M)
13. Calificaciones: pestaña inicial = última usada o Captura; tabla
    legible en celular (columnas fijas alumno + scroll solo de rasgos). (M)

### Rediseño mayor (L, solo con aprobación expresa)
14. Barra de navegación inferior en celular (Inicio, Asistencia, Tareas,
    Mensajes, Más) para lo frecuente a un toque.
15. Tablas de trabajo como tarjetas en celular (Alumnos, Administrar
    alumnos, Supervisión) en vez de scroll horizontal.
16. Planeación reordenada por tarea («mi clase de hoy», «crear», «mis
    secuencias») con asistente por pasos para crear.
17. Configuración separada en Mi perfil (profesor) y Administración
    (escuela, BD, usuarios) con señal visual de zona crítica.

## Propuesta visual por zona (antes → después)

- **Inicio:** conteos y estado del sistema arriba → clase actual con
  acción, pendientes de hoy, accesos rápidos, resumen al final.
  Ver maqueta HTML.
- **Menú:** 16 destinos con igual peso → 4 grupos con lo administrativo
  abajo y contadores de pendiente.
- **Ahora:** lectura duplicada → agenda del día con acciones por clase.
- **Asistencia:** 4 selectores antes de ver alumnos → lista precargada de
  la clase actual, Guardar siempre visible.
- **Alumnos:** descripción larga + tabla ancha → buscador y filtros arriba,
  acción principal destacada, baja separada y confirmada.
- **Calificaciones:** 5 pestañas densas → entrada por tarea frecuente,
  tabla legible en celular.
- **Tareas:** pendiente invisible → contador en Inicio/menú y «Por
  calificar» como primera vista si hay entregas.
- **Mensajes:** listas de 200 → sin leer primero, carga por partes,
  nuevo mensaje como pantalla propia.
- **Horarios:** parrilla total → mi día/mi semana por defecto, todos como
  filtro; sin botones que niegan.
- **Planeación:** todo a la vez → hoy primero, crear guiado, archivo después.
- **Exámenes:** conteos que no cuadran → una sola fuente de verdad visible.
- **Reportes:** 3 formularios apilados → buscador de alumno primero
  (reutiliza Ctrl+K), grupo y diario como pestañas.
- **Configuración:** todo mezclado → Mi perfil separado de Administración.

## Plan de construcción por fases (sin romper nada)

- **Fase 1 — Inicio útil (rápidos 1-3, 7):** solo `index.php`,
  `js/app-inicio.js`, `styles.css`. Sin IDs nuevos que rompan; se reutilizan
  los existentes. Verificación: entrar, ver clase, llegar a asistencia
  precargada en 1 clic.
- **Fase 2 — Correcciones de confianza (rápidos 4-6):** Horarios,
  Esquemas, contador Alumnos, Nuevo mensaje, descripción colapsable.
- **Fase 3 — Pendientes y menú (impacto alto 8-10):** endpoint de
  pendientes, menú reagrupado con contadores, asistencia precargada.
- **Fase 4 — Zonas pesadas (11-13):** Ahora, Mensajes, Calificaciones.
- **Fase 5 — Rediseño mayor (14-17):** solo si Josué lo aprueba tras ver
  fases 1-4 en uso real.

Cada fase: rama propia, revisión de Josué, publicación por Josué o con su
aprobación, y subida del contador de versión de recursos al publicar
(convención del proyecto; no se sube en la propuesta).

## Criterios de aceptación

- Desde Inicio, tomar asistencia de la clase actual toma **1 clic** y la
  lista llega precargada.
- Los pendientes del día se ven sin entrar a ningún módulo y cada uno
  lleva a su acción en 1 clic.
- En celular, la acción principal de cada zona se ve sin scroll y los
  botones de trabajo miden al menos 44px de alto.
- Ningún botón visible promete una acción que el servidor va a negar.
- Colores CEV, IDs y flujos existentes intactos; permisos sin cambios.
- Sin datos reales de menores en maquetas ni pruebas.

## Decisión que necesita Josué

Aprobar (o ajustar) esta propuesta y autorizar la **Fase 1** para construir.
Las fases 2-4 pueden aprobarse en bloque o una por una; la Fase 5 requiere
aprobación expresa aparte.
