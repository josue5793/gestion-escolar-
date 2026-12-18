/* ==========================================================================
   app-init.js — Inicialización, Gestión Escolar V 3.0 (Fase 1)
   Adaptación de AppInit.js.html (V 2.5): se ejecuta al cargar la página
   (debe ser el último script incluido). Sin sesión muestra el login y
   no carga nada de la app. Con sesión, muestra la vista inicial según
   el hash (por defecto #inicio).
   ========================================================================== */
(function initApp() {
  /* Control de acceso. Sin sesión, solo el login. */
  if (!sesionActiva_()) { mostrarLogin_(); return; }
  mostrarApp_();
  /* Vista inicial según el hash (por defecto #inicio). */
  mostrarVista(vistaDesdeHash());
})();
