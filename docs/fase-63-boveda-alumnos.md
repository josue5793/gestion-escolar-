# Fase 63 — Bóveda de alumnos (Gestión Escolar web) · v3.2.83

Sin publicar. ZIP parcial: `fase-63-parcial.zip`.

## Qué trae

- Alumno de **Secundaria/Bachillerato**: tarjeta y menú «Mi bóveda» en su
  dashboard web, **sin PIN extra**. Pestañas Códigos de Google (con
  «ya lo usé» y contador «te quedan X»), Contraseñas y Notas. Agregar,
  ver/ocultar, copiar, editar y eliminar.
- Aviso claro y permanente: su maestro Josué puede ver lo guardado para
  ayudarle a recuperar su cuenta; no guardar contraseñas de bancos ni
  de su familia. **Aceptación registrada** antes del primer guardado.
- Admin: vista «Bóvedas de alumnos» solo para el usuario **`josuehl2`**
  (ni `master` ni otros maestros), con **reautenticación** con su
  contraseña de Gestión Escolar y **bloqueo a los 5 minutos** de
  inactividad. Grupos → alumnos → abrir bóveda, ver/copiar/eliminar y
  auditoría reciente.
- **Auditoría sin secretos**: ver, crear, editar, eliminar, copiar,
  marcar usado, aceptar aviso, abrir bóveda y reautenticaciones.
  Nunca guarda el código, la contraseña, el usuario ni la nota.
- **Vista previa «Ver como alumno» sin acceso** a la bóveda (403 en
  servidor, ni siquiera lectura). Primaria/Preescolar: 403 aunque
  pidan el endpoint directo. Un alumno solo toca sus registros.
- **Retención manual**: nada se borra solo al egresar o dar de baja;
  el admin puede incluir alumnos de baja y eliminar registros a mano
  (borrado suave).
- Tablas aditivas auto-aseguradas: `boveda_alumnos_registros` y
  `boveda_alumnos_audit`. Sin tocar estructura existente.

## Cifrado (honesto)

AES-256-GCM por registro, IV aleatorio, datos asociados
(alumno+tipo+id+campo). La llave maestra vive **fuera de la BD**, en
`config.php` del servidor como `BOVEDA_ALUMNOS_LLAVE`. No es
cero-conocimiento: el servidor descifra tras validar sesión y permiso
(el alumno entra sin PIN y el admin debe poder ver). Si se filtra solo
la BD, los secretos no se leen. **Si la llave falta o es inválida, el
módulo se deshabilita con aviso seguro** y el resto de la app sigue.

## Llave: generar y agregar sin mostrarla en chat

1. En tu PC (PowerShell), genera la llave. No la pegues en el chat,
   GitHub ni Drive en texto plano:

   ```powershell
   $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
   $b = New-Object byte[] 32
   $rng.GetBytes($b)
   [Convert]::ToBase64String($b)
   ```

2. Guárdala de inmediato en tu **Bóveda personal** (nuevo registro,
   p. ej. «Llave bóveda alumnos Gestión Escolar»). Sin ella, un
   respaldo de BD restaurado no descifra nada.
3. Antes de editar, descarga una copia de respaldo del `config.php`
   actual del servidor y guárdala fuera de la web (contiene secretos).
4. En el File Manager de InfinityFree, edita
   `/gestionescolarcev.infinityfreeapp.com/htdocs/config.php` y agrega
   una línea con la llave entre comillas simples:

   ```php
   define('BOVEDA_ALUMNOS_LLAVE', 'PEGA_AQUI_LA_LLAVE_GENERADA');
   ```

5. Guarda y verifica que el login sigue cargando. Nunca cambies ni
   regeneres la llave después: los registros ya guardados dejarían de
   leerse (rotarla exigiría una fase de re-cifrado).

El ZIP **no** incluye `config.php` ni ninguna llave real.
`config.example.php` del repo solo trae la constante vacía.

## Publicación (cuando Josué apruebe)

1. Respaldo de BD y agregar la llave (arriba) **antes** de extraer.
2. Subir `fase-63-parcial.zip` a `htdocs` de
   `gestionescolarcev.infinityfreeapp.com`, verificar tamaño y extraer.
3. Mover `README.md` y `prueba-fase63.*` fuera de `htdocs`; el ZIP no
   debe quedar en `htdocs`. No tocar `config.php` al extraer.
4. Verificar: recursos `?v=83`, pie v3.2.83, login normal.
5. Como `josuehl2`: Bóvedas de alumnos pide contraseña; entra, revisa
   grupos y auditoría; deja pasar 5 minutos y confirma el bloqueo.
6. Con alumno de prueba de Secundaria: guarda un código inventado,
   márcalo usado, cópialo y elimínalo. Primaria no ve menú ni tarjeta.
   Vista previa de un alumno de Secundaria no ve la bóveda.
   Como `master`: no aparece la vista y el endpoint responde 403.

## Archivos del ZIP

`index.php`, `styles.css`, `js/app-alumno.js`, `js/app-core.js`,
`js/app-boveda-alumnos.js` (nuevo), `api/boveda-alumnos.php` (nuevo),
`api/boveda-alumnos-lib.php` (nuevo), `README.md`,
`prueba-fase63.php`, `prueba-fase63.js`.

## Pruebas locales (sin publicar)

- `php prueba-fase63.php` — 46 pruebas: cifrado con llave de prueba
  (ida y vuelta, IV aleatorio, AAD por alumno/tipo, llave distinta,
  alteración GCM), niveles, admin solo `josuehl2`, reautenticación,
  validación, auditoría sin secretos y reglas estáticas.
- `node prueba-fase63.js` — 15 pruebas: visibilidad alumno
  (Secundaria/Bachillerato sí, Primaria/vista previa no), admin solo
  `josuehl2`, enganches de navegación.
- `php -l` en PHP tocados y `node --check` en JS tocados: OK.
