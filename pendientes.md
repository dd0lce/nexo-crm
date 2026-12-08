# Pendientes

## Derrick: clientes y sistema

1. **Helper de permisos primero.** Va en `includes/config.php`, por ejemplo `requiere_permiso('contactos.editar')`, y usa `rol_permiso`. Taddheo lo necesita, así que tiene que entrar antes que todo lo demás.
2. **Empresas:** CRUD completo (lista, alta, edición y baja) en `empresas.php`.
3. **Contactos:** CRUD con su empresa ligada en `contactos.php`.
4. **Notas y archivos** en el detalle de contacto y de empresa.
5. **Configuración:** usuarios y roles (activar, desactivar, asignar rol) en `configuracion.php`.
6. **Búsqueda global** del topbar, en contactos, empresas y oportunidades.

## Taddheo: ventas y métricas

1. **Oportunidades:** CRUD, pipeline por `etapas` y productos (`productos`, `oportunidad_producto`) en `oportunidades.php`.
2. **Actividades:** llamadas, correos, reuniones y tareas ligadas a contacto u oportunidad, en `actividades.php`.
3. **Dashboard con datos reales:** quitar los números fijos y consultar KPIs, embudo, próximas actividades y la tabla de recientes. El mes también debe salir de la fecha actual.
4. **Reportes y botón "Exportar"** (CSV) en `reportes.php`.
5. **Campana de notificaciones** leyendo la tabla `notificaciones`.
