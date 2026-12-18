# ONBOARDING — Gestión Escolar

Guía corta para quien se suma al proyecto. Léela antes de tocar código.

## Flujo de trabajo

1. Trabajas en el repo, en una rama por issue (ej. `issue-5-configuracion-alumno`).
2. Subes tu código al repo y avisas en el issue qué cambiaste y cómo probarlo.
3. Muse revisa, prueba y prepara el paquete de publicación.
4. Josué aprueba.
5. Muse publica a producción (InfinityFree) y verifica en vivo.

**No publiques a producción tú.** No necesitas acceso a InfinityFree ni a secretos.

## Tu primer issue: #5 — Zona de configuración del alumno

Es fácil y acotado a propósito:

- Pantalla nueva en el portal del alumno: **Configuración**.
- Datos de la cuenta en **solo lectura** (nombre, usuario, grupo/nivel según ya existan en sesión).
- Deja el espacio listo para el cambio de contraseña, pero **no implementes el cambio de contraseña** todavía: eso es el issue #6.
- Reutiliza el estilo y componentes del portal actual; no renombres IDs ni funciones existentes.
- Sin datos inventados: si un dato no existe en sesión/BD, no lo muestres como real.

Al terminar, comenta en el issue #5: archivos tocados, qué se ve en pantalla y cómo lo probaste.

## Reglas que no se rompen

- **Nunca subas `config.php`, llaves, tokens ni contraseñas.** Solo `config.example.php` sin secretos.
- **Datos de menores:** no pruebes con alumnos reales ni subas datos reales al repo.
- **Base de datos:** cambios solo aditivos (tabla/columna nueva). No borres ni modifiques estructura existente sin aprobación de Josué.
- **No borres funciones existentes** aunque parezcan sin uso; pregunta antes.
- **Bóveda de alumnos:** admin solo `josuehl2`, llave fuera del repo. No la toques sin que Josué lo pida.
- **Versión:** producción va en v3.2.83 (`?v=83`). No subas el número de versión por tu cuenta; eso se hace al publicar la fase.
- Una fase/issue a la vez por persona: no toques el issue que otro esté trabajando.

## Issues y urgencia (para ubicarte)

- **Urgente:** #3 repo reconstruible, #4 límite de intentos de login alumno.
- **Alta:** #1 expediente del alumno, #5 configuración del alumno (tuyo), #6 cambio de contraseña.
- **Media:** #2 optimizar dashboard del profesor.
- **Proyecto grande:** #7 API para Android nativo.

No toques #3, #4, #6 ni #7 hasta que Josué lo asigne.
