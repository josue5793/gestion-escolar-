# Documentación — Gestión Escolar

Índice de documentación del proyecto. Actualizado el 17 dic 2026.

## Estado actual

- **v3.2.82 — Fase 62 publicada y verificada en vivo** (17 dic 2026):
  control de vacaciones (21 dic 2026–7 ene 2027, activación automática,
  bloqueo de mensajes entre compañeros/chat en servidor, sí escribir al
  maestro) y horario ilustrativo de Informática/Computación/Cultura
  Digital en el dashboard del alumno.
- **v3.2.83 — Fase 63 Bóveda de alumnos publicada** (17 dic 2026).
  Bóveda completa (códigos de Google, contraseñas y notas) solo para
  Secundaria/Bachillerato, sin PIN extra para el alumno, visible solo
  para el admin `josuehl2` con reautenticación y auditoría sin secretos.
  Josué ya agregó la llave `BOVEDA_ALUMNOS_LLAVE` en el `config.php` del
  servidor (nunca en este repo ni en el chat). Pendiente: su chequeo
  entrando como `josuehl2` → Bóvedas de alumnos para confirmar que ya no
  aparece el aviso de falta de llave y que pide reautenticación; la
  verificación automática entró como `master`, que no tiene acceso.

- **v3.2.84 — Fase 64 publicada** (17 dic 2026): configuración del alumno y cambio de contraseña (#5+#6), vista previa sin correo/usuario, límite de intentos, auditoría sin secretos e invalidación de sesiones en otros dispositivos. Issues #5 y #6 cerrados.

- **v3.2.87 — Fase 67 publicada** (17 dic 2026): límite intentos login alumno + aviso profesor al tercer fallo (#4 cerrado).
- **v3.2.86 — Fase 66 publicada** (17 dic 2026): rediseño del login como página de escuela (información izquierda, acceso derecha; móvil apilado), con eslogan corregido «Por que tus hijos merecen lo mejor».

- **v3.2.85 — Fase 65 publicada** (17 dic 2026): información institucional pública de Facebook CEV en login (eslogan, niveles, dirección, teléfono y enlace), sin correo personal; Misión/Visión se mantiene.

## Documentos

- [Planeación: bóveda de alumnos + vacaciones + horario](planeacion-boveda-alumnos-vacaciones-horario.md)
  — diseño aprobado, cifrado, permisos, tablas aditivas, endpoints,
  política de vacaciones, horario ilustrativo y pruebas.
- [Fase 62 — Vacaciones y horario ilustrativo](fase-62-vacaciones-horario.md)
  — qué se construyó, archivos, pruebas y publicación.
- [Fase 67 — Límite intentos login alumno](fase-67-login-intentos.md)
- [Fase 66 — Login página de escuela](fase-66-login-escuela.md)
- [Fase 65 — Login institucional Facebook CEV](fase-65-login-facebook.md)
- [Fase 64 — Configuración del alumno](fase-64-configuracion-alumno.md)
- [Fase 63 — Bóveda de alumnos](fase-63-boveda-alumnos.md)
  — qué se construyó, cómo generar/agregar la llave sin mostrarla y
  pasos de publicación/verificación.

## Issues abiertos

- [#1 Expediente del alumno](https://github.com/josue5793/gestion-escolar-/issues/1)
  — reunir en una sola vista toda la información que guarda el sistema
  por alumno (datos, asistencia, calificaciones, observaciones,
  mensajes, horario, documentos, línea de tiempo, PDF). La bóveda solo
  mostraría conteos, nunca secretos. Primero planeación y diseño.
- [#2 Analizar y optimizar el dashboard del profesor](https://github.com/josue5793/gestion-escolar-/issues/2)
  — auditoría por zonas de la interfaz, lista priorizada de mejoras y
  propuesta visual antes de construir.

## Reglas de esta carpeta

- Sin secretos: nunca llaves, contraseñas, tokens ni `config.php` real.
  Solo nombres de constantes y marcadores de ejemplo.
- La documentación se actualiza en cada fase verificada.
