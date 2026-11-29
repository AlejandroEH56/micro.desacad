# Aplicación en un entorno existente

Los pasos se validaron sobre una copia local con datos ficticios. Para un entorno existente, aplica primero los cambios en una restauración de prueba, con el esquema y archivos que correspondan a ese entorno.

## Configuración y permisos

1. Conserva fuera del repositorio los valores de `database.default.*` para `Desarrollo` y `database.tutorias.*` para `tutorias`. Comprueba con el usuario de ejecución las consultas entre esquemas y los permisos de lectura y escritura que requiere cada módulo. Coordina la rotación o revocación de las credenciales anteriores que sigan activas.
2. Mantén `public/` como `DocumentRoot`. Apache requiere que las reglas de reescritura de la raíz pública se apliquen, incluida la regla que deniega `/evidencias/`. En otros servidores y con `spark serve`, retira físicamente los archivos históricos del directorio público antes de iniciar el servicio.
3. Verifica que el usuario de PHP pueda escribir en `writable/uploads/`, acceder al archivo SQLite y a su directorio cuando PHP-RBAC tenga que escribir y, si se actualizan logos, escribir en `public/logos/`. Para la carga de logos activa GD. Conserva el respaldo de las asignaciones de PHP-RBAC junto con el respaldo de MySQL.

## Evidencias históricas

1. Haz un inventario de las referencias `evidencias.Imagen` por curso y respalda el directorio histórico. Comprueba nombres, tipo real y que cada archivo permanezca dentro del directorio previsto.
2. Traslada cada imagen vinculada desde `public/evidencias/` a `writable/uploads/evidencias/` usando el mismo nombre. La aplicación también puede leer las imágenes versionadas trasladadas a `storage/evidencias/`. Si un nombre ya existe, compara el contenido y conserva ambas copias privadas hasta resolver cuál corresponde a la fila.
3. Valida las descargas con el instructor asignado. Conserva respaldos de bases de datos y archivos no admitidos en una ubicación privada y sin una ruta HTTP de descarga. Los archivos trasladados al archivo histórico versionado conservan la copia privada si se retira su referencia desde la aplicación.

## Migración de constancias

Con una cuenta de despliegue autorizada para crear índices, aplica la migración después de cargar el esquema y antes de abrir el servicio.

```sh
php spark migrate
php spark migrate:status
```

La migración revisa duplicados de `Anio` y `Consecutivo` y se detiene si hay conflictos. Revisa esos registros con el área que emite constancias antes de corregirlos. La migración crea la clave única anual y conserva los registros existentes. La reversión de la migración elimina esa clave. Evita reactivar el directorio público de evidencias durante una recuperación.

## Pruebas de aceptación del entorno

Usa cuentas representativas con dos tutores de grupos distintos, dos instructores de cursos distintos y un administrador. Comprueba acceso vigente, descarga de evidencia migrada, encuesta propia, última plaza y emisión de constancias. Revisa que las plantillas se vean correctamente con las fuentes y los logos de ese entorno. [Casos y comandos](../pruebas/resultados-y-cobertura.md)
