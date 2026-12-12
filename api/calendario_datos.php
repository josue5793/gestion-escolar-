<?php
/* =========================================================================
   api/calendario_datos.php — Gestión Escolar V 3.1 (Fase 8, Calendario; Fase 9)
   Datos del calendario escolar oficial 2026-2027 + lógica de etapas.

   FUENTES (verificadas fecha por fecha contra la imagen; no contra la
   primera lectura):
   - BÁSICA (preescolar, primaria y secundaria, 185 días): calendario SEP
     «CALENDARIO ESCOLAR 2026-2027 PARA LA EDUCACIÓN PREESCOLAR, PRIMARIA
     Y SECUNDARIA (185 DÍAS)», vigente para escuelas públicas y
     particulares del Sistema Educativo Nacional.
     Archivo: ~/workspace/user/files/calendario_escolar_2026_2027.pdf
   - BACHILLERATO (DGB Veracruz, modalidad escolarizada): «DIRECCIÓN
     GENERAL DE BACHILLERATO — CALENDARIO ESCOLAR 2026-2027» (SEV /
     SEMSyS / DGB, firmado por la Lic. Raquel Bonilla Herrera).
     Archivo: ~/workspace/user/files/calendario_DGB.pdf

   DOS CORRECCIONES a la primera lectura (verificadas en la imagen):
   1. En marzo NO hay CTE ordinaria: el 26 mar 2027 es vacaciones de
      primavera (gris), no rosa. Las CTE ordinarias son 8 (25 sep, 30 oct,
      27 nov, 29 ene, 26 feb, 30 abr, 28 may, 25 jun). Confirmado por
      detección de color: 0 píxeles rosa en el mes de marzo.
   2. El registro y comunicación de resultados del 3er periodo es 8–9 jul
      2027 (el recuadro punteado cubre el 8 y el 9), no 7–8 jul.

   OTRAS VERIFICACIONES (zoom en la imagen + detección de color):
   - 6 ene 2027 es suspensión (círculo negro relleno), igual que el 1 ene.
   - 7 sep 2026 es jornada (círculo blanco, no relleno).
   - 1 may 2027 NO es negrilla (día conmemorativo); las negrillas son
     15 sep, 20 nov, 5 feb, 24 feb, 21 mar, 29 abr, 4 may y 15 may.
   - Registro de calificaciones (azul): 13 nov 2026, 5 mar 2027, 2 jul 2027.
   - Vacaciones de invierno (gris): 21–24 y 28–31 dic, 4–5 ene.
     Vacaciones de primavera (gris): 22–26 y 29–31 mar, 1–2 abr.
   - DGB: las celdas partidas en diagonal son DOS eventos el mismo día
     (p. ej. 21–25 sep: regularización + campaña; 23 oct y 21 may:
     regularización + jornada de diálogo; 9 nov: evaluación parcial +
     valoración MCCEMS). Las flechas doradas: a la derecha = inicio de
     semestre (31 ago 2026, 8 feb 2027); a la izquierda = término de
     semestre (18 dic 2026, 13 jul 2027). El 13 jul 2027 lleva ADEMÁS la
     etiqueta de fin de ciclo escolar.

   REGLA DE JOSUÉ (22:24): «Cuando un curso llegue a su final el horario
   también acaba». Implementada aquí:
   - Fin de curso por nivel: Básica (Preescolar, Primaria, Secundaria)
     = 9 jul 2027; Bachillerato (DGB) = 13 jul 2027.
   - Pasada esa fecha, cal_etapa() devuelve «Fin de ciclo» y
     cal_curso_activo() devuelve activo=false: esa clase YA NO aparece
     como activa ni próxima en Ahora (ver INTEGRACION.md).
   - En Bachillerato, el periodo entre el término del 1er semestre
     (18 dic 2026) y el inicio del 2.º (8 feb 2027) es «Fin de semestre».

   Los datos van en este archivo, NO en MySQL: el calendario oficial no
   cambia y no es un dato vivo del usuario. Este archivo no tiene
   secretos ni credenciales.
   ========================================================================= */

/* ---------------- Ciclo y periodos ---------------- */

define('CAL_CICLO_NOMBRE', 'Ciclo escolar 2026-2027');
define('CAL_CICLO_INICIO', '2026-08-31');   /* Lunes, inicio de clases */
define('CAL_CICLO_FIN_BASICA', '2027-07-09');   /* Viernes, fin de clases */
define('CAL_CICLO_FIN_DGB', '2027-07-13');      /* Martes, fin de ciclo DGB */
define('CAL_CICLO_DIAS', 185);               /* Días del calendario SEP */

/* Trimestres de Básica (a partir de las fechas de registro y
   comunicación de resultados, como se acordó en la especificación). */
$CAL_TRIMESTRES = [
    ['nombre' => 'Primer Trimestre',  'inicio' => '2026-08-31', 'fin' => '2026-11-26'],
    ['nombre' => 'Segundo Trimestre', 'inicio' => '2026-11-27', 'fin' => '2027-03-19'],
    ['nombre' => 'Tercer Trimestre', 'inicio' => '2027-03-20', 'fin' => '2027-07-09'],
];

/* Semestres de Bachillerato (DGB). */
$CAL_SEMESTRES_DGB = [
    ['nombre' => 'Primer semestre',  'inicio' => '2026-08-31', 'fin' => '2026-12-18'],
    ['nombre' => 'Segundo semestre', 'inicio' => '2027-02-08', 'fin' => '2027-07-13'],
];

/* Fin de curso por nivel (regla «el horario también acaba»). */
$CAL_FIN_CURSO_NIVEL = [
    'Preescolar'    => CAL_CICLO_FIN_BASICA,
    'Primaria'      => CAL_CICLO_FIN_BASICA,
    'Secundaria'    => CAL_CICLO_FIN_BASICA,
    'Bachillerato'  => CAL_CICLO_FIN_DGB,
];

/* Calendario que usa cada nivel. */
$CAL_CALENDARIO_NIVEL = [
    'Preescolar'    => 'basica',
    'Primaria'      => 'basica',
    'Secundaria'    => 'basica',
    'Bachillerato'  => 'dgb',
];

/* ---------------- Tipos de evento ----------------
   color: fondo de la celda (como en el calendario oficial).
   texto: color del número del día sobre ese fondo.
   borde: color del borde cuando el evento es solo un contorno.
   estilo: 'punteado' (recuadro de rayas), 'negrita' (número en negrita),
           'circulo' (círculo alrededor del número), '' (relleno normal).
   hay_clases: false = ese día no hay clases (suspensión, CTE,
           vacaciones, receso, formación/diálogo docente, inscripciones,
           fin de ciclo/semestre, antes del inicio).
   prioridad: para decidir la etapa cuando dos eventos coinciden el mismo
           día (menor número = manda). La suspensión manda sobre
           vacaciones y preinscripción; el fin de clases manda sobre el
           registro y comunicación; el diálogo manda sobre la
           regularización; la evaluación manda sobre la valoración. */
$CAL_TIPOS = [
    /* ---- Básica ---- */
    'receso' => ['cal' => 'basica', 'etiqueta' => 'Receso de clases', 'color' => '#1E6B4A', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => '', 'hay_clases' => false, 'prioridad' => 46],
    'cte_intensiva' => ['cal' => 'basica', 'etiqueta' => 'Consejo Técnico Escolar — Fase Intensiva', 'color' => '#7A1F3D', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => '', 'hay_clases' => false, 'prioridad' => 20],
    'cte_ordinaria' => ['cal' => 'basica', 'etiqueta' => 'Consejo Técnico Escolar — Sesión Ordinaria', 'color' => '#D98A9E', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => '', 'hay_clases' => false, 'prioridad' => 21],
    'suspension' => ['cal' => 'basica', 'etiqueta' => 'Suspensión de labores docentes', 'color' => '#111111', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => 'circulo', 'hay_clases' => false, 'prioridad' => 10],
    'jornada' => ['cal' => 'basica', 'etiqueta' => 'Jornada de concientización sobre la gravedad del abuso sexual y el maltrato infantil', 'color' => '#FFFFFF', 'texto' => '#111111', 'borde' => '#111111', 'estilo' => 'circulo', 'hay_clases' => false, 'prioridad' => 25],
    'registro_calif' => ['cal' => 'basica', 'etiqueta' => 'Registro de calificaciones', 'color' => '#0099D8', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => '', 'hay_clases' => true, 'prioridad' => 30],
    'registro_comunicacion' => ['cal' => 'basica', 'etiqueta' => 'Registro y comunicación de los resultados de la evaluación', 'color' => '#FFFFFF', 'texto' => '#111111', 'borde' => '#111111', 'estilo' => 'punteado', 'hay_clases' => true, 'prioridad' => 31],
    'vacaciones' => ['cal' => 'basica', 'etiqueta' => 'Vacaciones', 'color' => '#9AA0A6', 'texto' => '#111111', 'borde' => '', 'estilo' => '', 'hay_clases' => false, 'prioridad' => 45],
    'preinscripcion' => ['cal' => 'basica', 'etiqueta' => 'Preinscripción a preescolar, 1° de primaria y 1° de secundaria (ciclo 2027-2028)', 'color' => '#FFFFFF', 'texto' => '#111111', 'borde' => '#C00020', 'estilo' => 'recuadro', 'hay_clases' => true, 'prioridad' => 35],
    'conmemorativo' => ['cal' => 'basica', 'etiqueta' => 'Día conmemorativo o de reflexión', 'color' => '', 'texto' => '#111111', 'borde' => '', 'estilo' => 'negrita', 'hay_clases' => true, 'prioridad' => 80],
    'inicio_clases' => ['cal' => 'basica', 'etiqueta' => 'Inicio de clases del ciclo escolar 2026-2027', 'color' => '#111111', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => 'etiqueta', 'hay_clases' => true, 'prioridad' => 16],
    'fin_clases' => ['cal' => 'basica', 'etiqueta' => 'Fin de clases del ciclo escolar 2026-2027', 'color' => '#111111', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => 'etiqueta', 'hay_clases' => true, 'prioridad' => 15],
    /* ---- Bachillerato (DGB) ---- */
    'inicio_ciclo' => ['cal' => 'dgb', 'etiqueta' => 'Inicio de ciclo escolar 2026-2027', 'color' => '#A67C00', 'texto' => '#FFFFFF', 'borde' => '#7A1F3D', 'estilo' => 'etiqueta', 'hay_clases' => true, 'prioridad' => 16],
    'fin_ciclo' => ['cal' => 'dgb', 'etiqueta' => 'Fin de ciclo escolar 2026-2027', 'color' => '#A67C00', 'texto' => '#FFFFFF', 'borde' => '#7A1F3D', 'estilo' => 'etiqueta', 'hay_clases' => true, 'prioridad' => 15],
    'inicio_semestre' => ['cal' => 'dgb', 'etiqueta' => 'Inicio de semestre', 'color' => '#A67C00', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => 'flecha', 'hay_clases' => true, 'prioridad' => 17],
    'termino_semestre' => ['cal' => 'dgb', 'etiqueta' => 'Término de semestre', 'color' => '#A67C00', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => 'flecha', 'hay_clases' => true, 'prioridad' => 17],
    'inscripciones' => ['cal' => 'dgb', 'etiqueta' => 'Inscripciones', 'color' => '#FFFFFF', 'texto' => '#111111', 'borde' => '#D63384', 'estilo' => 'punteado', 'hay_clases' => false, 'prioridad' => 36],
    'dialogo' => ['cal' => 'dgb', 'etiqueta' => 'Jornada de diálogo académico y trabajo colegiado', 'color' => '#7A1F3D', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => '', 'hay_clases' => false, 'prioridad' => 22],
    'formacion' => ['cal' => 'dgb', 'etiqueta' => 'Jornada de formación docente', 'color' => '#F4A7C3', 'texto' => '#111111', 'borde' => '', 'estilo' => '', 'hay_clases' => false, 'prioridad' => 40],
    'diagnostico' => ['cal' => 'dgb', 'etiqueta' => 'Diagnóstico e inducción de aprendizajes', 'color' => '#FFFFFF', 'texto' => '#111111', 'borde' => '#A67C00', 'estilo' => 'recuadro', 'hay_clases' => true, 'prioridad' => 60],
    'campana' => ['cal' => 'dgb', 'etiqueta' => 'Campaña «Te extrañamos en el salón»', 'color' => '#A67C00', 'texto' => '#111111', 'borde' => '', 'estilo' => '', 'hay_clases' => true, 'prioridad' => 65],
    'jornada_dgb' => ['cal' => 'dgb', 'etiqueta' => 'Jornada de concientización sobre la gravedad del abuso sexual y el maltrato de las adolescencias', 'color' => '#A8D5A2', 'texto' => '#111111', 'borde' => '', 'estilo' => '', 'hay_clases' => false, 'prioridad' => 25],
    'evaluacion' => ['cal' => 'dgb', 'etiqueta' => 'Evaluación parcial', 'color' => '#1E7A5A', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => '', 'hay_clases' => true, 'prioridad' => 50],
    'regularizacion' => ['cal' => 'dgb', 'etiqueta' => 'Período de regularización', 'color' => '#7FC4E8', 'texto' => '#111111', 'borde' => '', 'estilo' => '', 'hay_clases' => true, 'prioridad' => 55],
    'suspension_dgb' => ['cal' => 'dgb', 'etiqueta' => 'Suspensión de labores docentes', 'color' => '#111111', 'texto' => '#FFFFFF', 'borde' => '', 'estilo' => 'circulo', 'hay_clases' => false, 'prioridad' => 10],
    'vacaciones_dgb' => ['cal' => 'dgb', 'etiqueta' => 'Vacaciones', 'color' => '#9AA0A6', 'texto' => '#111111', 'borde' => '', 'estilo' => '', 'hay_clases' => false, 'prioridad' => 45],
    'valoracion' => ['cal' => 'dgb', 'etiqueta' => 'Valoración de la implementación del MCCEMS', 'color' => '', 'texto' => '#111111', 'borde' => '#111111', 'estilo' => 'circulo', 'hay_clases' => true, 'prioridad' => 70],
    'conmemorativo_dgb' => ['cal' => 'dgb', 'etiqueta' => 'Día conmemorativo', 'color' => '', 'texto' => '#A67C00', 'borde' => '', 'estilo' => 'negrita', 'hay_clases' => true, 'prioridad' => 80],
];

/* ---------------- Eventos: Básica ----------------
   Cada evento: [inicio, fin, tipo, título, detalle].
   Los rangos incluyen fines de semana y días con otro evento encima
   (p. ej. vacaciones de invierno incluye el 25 dic, 1 y 6 ene, que son
   suspensión; la prioridad decide qué manda ese día). */
$CAL_EVENTOS_BASICA = [
    ['2026-08-01', '2026-08-30', 'receso', 'Receso de clases', ''],
    ['2026-08-24', '2026-08-28', 'cte_intensiva', 'Consejo Técnico Escolar — Fase Intensiva', ''],
    ['2026-08-31', '2026-08-31', 'inicio_clases', 'Inicio de clases del ciclo escolar 2026-2027', '185 días'],
    ['2026-09-07', '2026-09-07', 'jornada', 'Jornada de concientización sobre la gravedad del abuso sexual y el maltrato infantil', ''],
    ['2026-09-15', '2026-09-15', 'conmemorativo', 'Día conmemorativo o de reflexión', ''],
    ['2026-09-16', '2026-09-16', 'suspension', 'Suspensión de labores docentes', ''],
    ['2026-09-25', '2026-09-25', 'cte_ordinaria', 'Consejo Técnico Escolar — Sesión Ordinaria', 'Último viernes del mes'],
    ['2026-10-30', '2026-10-30', 'cte_ordinaria', 'Consejo Técnico Escolar — Sesión Ordinaria', 'Último viernes del mes'],
    ['2026-11-02', '2026-11-02', 'suspension', 'Suspensión de labores docentes', ''],
    ['2026-11-13', '2026-11-13', 'registro_calif', 'Registro de calificaciones', ''],
    ['2026-11-16', '2026-11-16', 'suspension', 'Suspensión de labores docentes', ''],
    ['2026-11-20', '2026-11-20', 'conmemorativo', 'Día conmemorativo o de reflexión', ''],
    ['2026-11-23', '2026-11-26', 'registro_comunicacion', 'Registro y comunicación de los resultados de la evaluación', 'Primer trimestre'],
    ['2026-11-27', '2026-11-27', 'cte_ordinaria', 'Consejo Técnico Escolar — Sesión Ordinaria', 'Último viernes del mes'],
    ['2026-12-21', '2027-01-05', 'vacaciones', 'Vacaciones de invierno', ''],
    ['2026-12-25', '2026-12-25', 'suspension', 'Suspensión de labores docentes', ''],
    ['2027-01-01', '2027-01-01', 'suspension', 'Suspensión de labores docentes', ''],
    ['2027-01-06', '2027-01-06', 'suspension', 'Suspensión de labores docentes', ''],
    ['2027-01-29', '2027-01-29', 'cte_ordinaria', 'Consejo Técnico Escolar — Sesión Ordinaria', 'Último viernes del mes'],
    ['2027-02-01', '2027-02-01', 'suspension', 'Suspensión de labores docentes', ''],
    ['2027-02-01', '2027-02-12', 'preinscripcion', 'Preinscripción a preescolar, 1° de primaria y 1° de secundaria', 'Para el ciclo escolar 2027-2028'],
    ['2027-02-05', '2027-02-05', 'conmemorativo', 'Día conmemorativo o de reflexión', ''],
    ['2027-02-24', '2027-02-24', 'conmemorativo', 'Día conmemorativo o de reflexión', ''],
    ['2027-02-26', '2027-02-26', 'cte_ordinaria', 'Consejo Técnico Escolar — Sesión Ordinaria', 'Último viernes del mes'],
    ['2027-03-05', '2027-03-05', 'registro_calif', 'Registro de calificaciones', ''],
    ['2027-03-15', '2027-03-15', 'suspension', 'Suspensión de labores docentes', ''],
    ['2027-03-16', '2027-03-19', 'registro_comunicacion', 'Registro y comunicación de los resultados de la evaluación', 'Segundo trimestre'],
    ['2027-03-21', '2027-03-21', 'conmemorativo', 'Día conmemorativo o de reflexión', ''],
    ['2027-03-22', '2027-04-02', 'vacaciones', 'Vacaciones de primavera', ''],
    ['2027-04-29', '2027-04-29', 'conmemorativo', 'Día conmemorativo o de reflexión', ''],
    ['2027-04-30', '2027-04-30', 'cte_ordinaria', 'Consejo Técnico Escolar — Sesión Ordinaria', 'Último viernes del mes'],
    ['2027-05-04', '2027-05-04', 'conmemorativo', 'Día conmemorativo o de reflexión', ''],
    ['2027-05-05', '2027-05-05', 'suspension', 'Suspensión de labores docentes', ''],
    ['2027-05-15', '2027-05-15', 'conmemorativo', 'Día conmemorativo o de reflexión', ''],
    ['2027-05-28', '2027-05-28', 'cte_ordinaria', 'Consejo Técnico Escolar — Sesión Ordinaria', 'Último viernes del mes'],
    ['2027-06-25', '2027-06-25', 'cte_ordinaria', 'Consejo Técnico Escolar — Sesión Ordinaria', 'Último viernes del mes'],
    ['2027-07-02', '2027-07-02', 'registro_calif', 'Registro de calificaciones', ''],
    ['2027-07-08', '2027-07-09', 'registro_comunicacion', 'Registro y comunicación de los resultados de la evaluación', 'Tercer trimestre'],
    ['2027-07-09', '2027-07-09', 'fin_clases', 'Fin de clases del ciclo escolar 2026-2027', '185 días'],
    ['2027-07-10', '2027-07-31', 'receso', 'Receso de clases', ''],
];

/* ---------------- Eventos: Bachillerato (DGB) ---------------- */
$CAL_EVENTOS_DGB = [
    ['2026-08-10', '2026-08-14', 'inscripciones', 'Inscripciones', ''],
    ['2026-08-17', '2026-08-21', 'formacion', 'Jornadas de formación docente', ''],
    ['2026-08-24', '2026-08-28', 'dialogo', 'Jornadas de diálogo académico y trabajo colegiado', ''],
    ['2026-08-31', '2026-08-31', 'inicio_ciclo', 'Inicio de ciclo escolar 2026-2027', ''],
    ['2026-08-31', '2026-08-31', 'inicio_semestre', 'Inicio de semestre', 'Primer semestre'],
    ['2026-09-01', '2026-09-04', 'diagnostico', 'Diagnóstico e inducción de aprendizajes', ''],
    ['2026-09-11', '2026-09-11', 'jornada_dgb', 'Jornada de concientización sobre la gravedad del abuso sexual y el maltrato de las adolescencias', ''],
    ['2026-09-14', '2026-09-18', 'regularizacion', 'Período de regularización', ''],
    ['2026-09-15', '2026-09-15', 'conmemorativo_dgb', 'Día conmemorativo', ''],
    ['2026-09-16', '2026-09-16', 'suspension_dgb', 'Suspensión de labores docentes', ''],
    ['2026-09-21', '2026-09-25', 'regularizacion', 'Período de regularización', ''],
    ['2026-09-21', '2026-10-02', 'campana', 'Campaña «Te extrañamos en el salón»', ''],
    ['2026-10-06', '2026-10-09', 'evaluacion', 'Evaluación parcial', ''],
    ['2026-10-12', '2026-10-16', 'evaluacion', 'Evaluación parcial', ''],
    ['2026-10-20', '2026-10-23', 'regularizacion', 'Período de regularización', ''],
    ['2026-10-23', '2026-10-23', 'dialogo', 'Jornada de diálogo académico y trabajo colegiado', ''],
    ['2026-10-26', '2026-10-30', 'regularizacion', 'Período de regularización', ''],
    ['2026-11-02', '2026-11-02', 'suspension_dgb', 'Suspensión de labores docentes', ''],
    ['2026-11-05', '2026-11-06', 'evaluacion', 'Evaluación parcial', ''],
    ['2026-11-09', '2026-11-13', 'evaluacion', 'Evaluación parcial', ''],
    ['2026-11-09', '2026-11-09', 'valoracion', 'Valoración de la implementación del MCCEMS', ''],
    ['2026-11-16', '2026-11-16', 'suspension_dgb', 'Suspensión de labores docentes', ''],
    ['2026-11-17', '2026-11-18', 'evaluacion', 'Evaluación parcial', ''],
    ['2026-11-20', '2026-11-20', 'conmemorativo_dgb', 'Día conmemorativo', ''],
    ['2026-11-25', '2026-11-25', 'dialogo', 'Jornada de diálogo académico y trabajo colegiado', ''],
    ['2026-12-08', '2026-12-11', 'evaluacion', 'Evaluación parcial', ''],
    ['2026-12-14', '2026-12-17', 'evaluacion', 'Evaluación parcial', ''],
    ['2026-12-18', '2026-12-18', 'termino_semestre', 'Término de semestre', 'Primer semestre'],
    ['2026-12-21', '2027-01-05', 'vacaciones_dgb', 'Vacaciones de invierno', ''],
    ['2026-12-25', '2026-12-25', 'suspension_dgb', 'Suspensión de labores docentes', ''],
    ['2027-01-01', '2027-01-01', 'suspension_dgb', 'Suspensión de labores docentes', ''],
    ['2027-01-06', '2027-01-06', 'suspension_dgb', 'Suspensión de labores docentes', ''],
    ['2027-01-08', '2027-01-08', 'dialogo', 'Jornada de diálogo académico y trabajo colegiado', ''],
    ['2027-01-18', '2027-01-22', 'formacion', 'Jornadas de formación docente', ''],
    ['2027-01-25', '2027-01-29', 'dialogo', 'Jornadas de diálogo académico y trabajo colegiado', ''],
    ['2027-02-01', '2027-02-01', 'suspension_dgb', 'Suspensión de labores docentes', ''],
    ['2027-02-02', '2027-02-05', 'inscripciones', 'Inscripciones', ''],
    ['2027-02-08', '2027-02-08', 'inicio_semestre', 'Inicio de semestre', 'Segundo semestre'],
    ['2027-02-22', '2027-02-26', 'regularizacion', 'Período de regularización', ''],
    ['2027-02-22', '2027-03-05', 'campana', 'Campaña «Te extrañamos en el salón»', ''],
    ['2027-03-01', '2027-03-05', 'regularizacion', 'Período de regularización', ''],
    ['2027-03-15', '2027-03-15', 'suspension_dgb', 'Suspensión de labores docentes', ''],
    ['2027-03-16', '2027-03-19', 'evaluacion', 'Evaluación parcial', ''],
    ['2027-03-21', '2027-03-21', 'conmemorativo_dgb', 'Día conmemorativo', ''],
    ['2027-03-22', '2027-04-02', 'vacaciones_dgb', 'Vacaciones de primavera', ''],
    ['2027-04-05', '2027-04-09', 'evaluacion', 'Evaluación parcial', ''],
    ['2027-04-12', '2027-04-15', 'evaluacion', 'Evaluación parcial', ''],
    ['2027-04-16', '2027-04-16', 'dialogo', 'Jornada de diálogo académico y trabajo colegiado', ''],
    ['2027-04-19', '2027-04-23', 'regularizacion', 'Período de regularización', ''],
    ['2027-04-26', '2027-04-30', 'regularizacion', 'Período de regularización', ''],
    ['2027-05-01', '2027-05-01', 'conmemorativo_dgb', 'Día conmemorativo', ''],
    ['2027-05-03', '2027-05-04', 'evaluacion', 'Evaluación parcial', ''],
    ['2027-05-05', '2027-05-05', 'suspension_dgb', 'Suspensión de labores docentes', ''],
    ['2027-05-06', '2027-05-07', 'evaluacion', 'Evaluación parcial', ''],
    ['2027-05-10', '2027-05-14', 'evaluacion', 'Evaluación parcial', ''],
    ['2027-05-15', '2027-05-15', 'conmemorativo_dgb', 'Día conmemorativo', ''],
    ['2027-05-18', '2027-05-21', 'regularizacion', 'Período de regularización', ''],
    ['2027-05-21', '2027-05-21', 'dialogo', 'Jornada de diálogo académico y trabajo colegiado', ''],
    ['2027-05-24', '2027-05-28', 'regularizacion', 'Período de regularización', ''],
    ['2027-06-01', '2027-06-04', 'evaluacion', 'Evaluación parcial', ''],
    ['2027-06-07', '2027-06-11', 'evaluacion', 'Evaluación parcial', ''],
    ['2027-06-28', '2027-06-30', 'formacion', 'Jornadas de formación docente', ''],
    ['2027-07-01', '2027-07-02', 'formacion', 'Jornadas de formación docente', ''],
    ['2027-07-05', '2027-07-09', 'dialogo', 'Jornadas de diálogo académico y trabajo colegiado', ''],
    ['2027-07-12', '2027-07-12', 'dialogo', 'Jornada de diálogo académico y trabajo colegiado', ''],
    ['2027-07-13', '2027-07-13', 'termino_semestre', 'Término de semestre', 'Segundo semestre'],
    ['2027-07-13', '2027-07-13', 'fin_ciclo', 'Fin de ciclo escolar 2026-2027', ''],
    ['2027-07-20', '2027-07-23', 'regularizacion', 'Período de regularización', ''],
    ['2027-07-26', '2027-07-30', 'regularizacion', 'Período de regularización', ''],
];

/* ---------------- Funciones ---------------- */

/* Valida una fecha 'AAAA-MM-DD'. Devuelve la fecha normalizada o ''. */
function cal_validar_fecha($s) {
    $s = trim((string)$s);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return '';
    list($a, $m, $d) = explode('-', $s);
    if (!checkdate((int)$m, (int)$d, (int)$a)) return '';
    return $s;
}

/* Devuelve la lista de eventos de un calendario ('basica' o 'dgb'). */
function cal_eventos_de($cal) {
    global $CAL_EVENTOS_BASICA, $CAL_EVENTOS_DGB;
    return $cal === 'dgb' ? $CAL_EVENTOS_DGB : $CAL_EVENTOS_BASICA;
}

/* Eventos de un calendario que cubren una fecha (ordenados por prioridad).
   Cada uno: ['inicio','fin','tipo','titulo','detalle','etiqueta','color',
   'texto','borde','estilo','hay_clases']. */
function cal_eventos_en_fecha($fecha, $cal) {
    global $CAL_TIPOS;
    $out = [];
    foreach (cal_eventos_de($cal) as $ev) {
        if ($fecha >= $ev[0] && $fecha <= $ev[1]) {
            $t = $CAL_TIPOS[$ev[2]];
            $out[] = [
                'inicio' => $ev[0], 'fin' => $ev[1], 'tipo' => $ev[2],
                'titulo' => $ev[3], 'detalle' => $ev[4],
                'etiqueta' => $t['etiqueta'], 'color' => $t['color'],
                'texto' => $t['texto'], 'borde' => $t['borde'],
                'estilo' => $t['estilo'], 'hay_clases' => $t['hay_clases'],
                'prioridad' => $t['prioridad'],
            ];
        }
    }
    usort($out, function ($a, $b) { return $a['prioridad'] - $b['prioridad']; });
    return $out;
}

/* Fin de curso para un nivel (regla «el horario también acaba»). */
function cal_fin_curso_nivel($nivel) {
    global $CAL_FIN_CURSO_NIVEL;
    return $CAL_FIN_CURSO_NIVEL[$nivel] ?? CAL_CICLO_FIN_BASICA;
}

/* Calendario que usa un nivel. */
function cal_calendario_nivel($nivel) {
    global $CAL_CALENDARIO_NIVEL;
    return $CAL_CALENDARIO_NIVEL[$nivel] ?? 'basica';
}

/* ¿El curso de ese nivel sigue activo en esa fecha?
   Activo = la fecha está dentro del ciclo (desde el inicio de clases
   hasta el fin de curso de ese nivel, incluido). Pasado el fin, el
   horario acabó y la clase ya no aparece en Ahora. */
function cal_curso_activo($nivel, $fecha) {
    $fin = cal_fin_curso_nivel($nivel);
    return ($fecha >= CAL_CICLO_INICIO && $fecha <= $fin);
}

/* Etapa de una fecha en un calendario ('basica' o 'dgb').
   Devuelve ['etapa','tipo_etapa','hay_clases','eventos'].
   tipo_etapa: 'evento' (un evento concreto manda), 'fin_ciclo',
   'fin_semestre', 'antes_inicio' o 'periodo' (trimestre/semestre). */
function cal_etapa($fecha, $cal) {
    global $CAL_TRIMESTRES, $CAL_SEMESTRES_DGB;
    $fin_ciclo = ($cal === 'dgb') ? CAL_CICLO_FIN_DGB : CAL_CICLO_FIN_BASICA;

    /* 1. Pasado el fin del curso, la etapa es «Fin de ciclo» (regla de
       Josué). Manda sobre todo lo demás: en DGB, la regularización del
       20–30 jul ocurre DESPUÉS del fin de ciclo, pero la etapa sigue
       siendo «Fin de ciclo»; el evento del día se sigue listando. */
    if ($fecha > $fin_ciclo) {
        return [
            'etapa' => 'Fin de ciclo',
            'tipo_etapa' => 'fin_ciclo',
            'hay_clases' => false,
            'eventos' => cal_eventos_en_fecha($fecha, $cal),
        ];
    }

    /* 2. Un evento concreto de ese día (el de mayor prioridad manda). */
    $evs = cal_eventos_en_fecha($fecha, $cal);
    if ($evs) {
        $primero = $evs[0];
        return [
            'etapa' => $primero['titulo'],
            'tipo_etapa' => 'evento',
            'hay_clases' => $primero['hay_clases'],
            'eventos' => $evs,
        ];
    }

    /* 3. Bachillerato: entre el término del 1er semestre (18 dic 2026)
       y el inicio del 2.º (8 feb 2027), la etapa es «Fin de semestre». */
    if ($cal === 'dgb' && $fecha > '2026-12-18' && $fecha < '2027-02-08') {
        return [
            'etapa' => 'Fin de semestre',
            'tipo_etapa' => 'fin_semestre',
            'hay_clases' => false,
            'eventos' => [],
        ];
    }

    /* 4. Antes del inicio del ciclo. */
    if ($fecha < CAL_CICLO_INICIO) {
        return [
            'etapa' => 'Antes del inicio del ciclo',
            'tipo_etapa' => 'antes_inicio',
            'hay_clases' => false,
            'eventos' => [],
        ];
    }

    /* 5. Periodo de clases: trimestre (Básica) o semestre (DGB). */
    if ($cal === 'dgb') {
        foreach ($CAL_SEMESTRES_DGB as $s) {
            if ($fecha >= $s['inicio'] && $fecha <= $s['fin']) {
                return [
                    'etapa' => $s['nombre'] . ' — clases',
                    'tipo_etapa' => 'periodo',
                    'hay_clases' => true,
                    'eventos' => [],
                ];
            }
        }
    } else {
        foreach ($CAL_TRIMESTRES as $t) {
            if ($fecha >= $t['inicio'] && $fecha <= $t['fin']) {
                return [
                    'etapa' => $t['nombre'] . ' — clases',
                    'tipo_etapa' => 'periodo',
                    'hay_clases' => true,
                    'eventos' => [],
                ];
            }
        }
    }

    return [
        'etapa' => 'Fuera del ciclo escolar',
        'tipo_etapa' => 'antes_inicio',
        'hay_clases' => false,
        'eventos' => [],
    ];
}

/* Etapa de una fecha para un nivel (usa su calendario y su fin de curso). */
function cal_etapa_nivel($fecha, $nivel) {
    $cal = cal_calendario_nivel($nivel);
    $e = cal_etapa($fecha, $cal);
    $e['calendario'] = $cal;
    $e['curso_activo'] = cal_curso_activo($nivel, $fecha);
    $e['fin_curso'] = cal_fin_curso_nivel($nivel);
    return $e;
}

/* Eventos que empiezan o siguen en curso desde una fecha (ordenados).
   Cada evento aparece una sola vez. */
function cal_proximos($desde, $cal, $limite = 8) {
    $todos = cal_eventos_de($cal);
    $out = [];
    foreach ($todos as $ev) {
        if ($ev[1] < $desde) continue;
        $out[] = $ev;
    }
    usort($out, function ($a, $b) {
        if ($a[0] === $b[0]) return strcmp($a[1], $b[1]);
        return strcmp($a[0], $b[0]);
    });
    /* Quita duplicados exactos (mismo inicio, fin y título). */
    $vistos = [];
    $unicos = [];
    foreach ($out as $ev) {
        $k = $ev[0] . '|' . $ev[1] . '|' . $ev[3];
        if (isset($vistos[$k])) continue;
        $vistos[$k] = true;
        $unicos[] = $ev;
    }
    return array_slice($unicos, 0, max(1, (int)$limite));
}

/* Fechas clave del ciclo (para la lista «Fechas clave» de la vista). */
function cal_fechas_clave($cal) {
    $claves = [];
    foreach (cal_eventos_de($cal) as $ev) {
        /* Solo eventos de un día o el inicio de un rango importante. */
        $claves[] = ['inicio' => $ev[0], 'fin' => $ev[1], 'tipo' => $ev[2], 'titulo' => $ev[3], 'detalle' => $ev[4]];
    }
    usort($claves, function ($a, $b) { return strcmp($a['inicio'], $b['inicio']); });
    return $claves;
}
