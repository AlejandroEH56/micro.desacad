# Hallazgos de seguridad de Micro desacad

Este documento conserva el diagnóstico de la revisión `5827ae3`. Las correcciones y la verificación posterior están en la [bitácora de cambios](../remediacion/bitacora-de-cambios.md).

La revisión de la aplicación en `develop`, revisión `5827ae3`, identificó **ocho hallazgos**, cuatro de severidad alta y cuatro de severidad media. Se validaron las rutas y los controles por lectura de código. La vigencia de las credenciales, la exposición externa y la configuración institucional quedan por confirmar.

## Severidad alta

### Acceso a expedientes y escrituras de Tutorías

Varias rutas del módulo carecen de comprobación de sesión, rol y pertenencia al grupo. Entre ellas hay operaciones que modifican registros y un informe PDF con nombre, número de control y diagnóstico del alumnado. El filtro CSRF de las escrituras comprueba el origen del formulario, mientras que el permiso sobre cada operación y expediente debe verificarse por separado. [Rutas](../../app/Config/Routes_TA.php#L63) · [Informe de seguimiento](../../app/Controllers/Tutorias/Formatos.php#L73) · [Datos del informe](../../app/Views/Tutorias/Pdf/seguimiento.php#L165)

**Criterio de corrección.** La aplicación exige sesión y permiso para formularios, escrituras e informes. Cada tutor accede únicamente a los registros de su alcance. Un acceso denegado deja las filas sin cambios.

### Carga de evidencias sin validación efectiva

El controlador declara reglas para tipo, tamaño y dimensiones, pero guarda el archivo bajo `public/evidencias/` tras comprobar solo el estado de la transferencia. La posibilidad de ejecutar un archivo depende de cómo el servidor procese PHP dentro de esa carpeta. [Carga de evidencias](../../app/Controllers/Actualizacion/Curso.php#L952) · [Reglas del directorio público](../../public/.htaccess#L29)

**Criterio de corrección.** La carga valida el campo `Imagen` y su contenido, aplica los límites y guarda el archivo fuera del directorio público. Una ruta autorizada entrega la evidencia. Un archivo inválido se rechaza antes de escribirlo.

### Autorización de instructores por curso

El grupo de rutas exige el permiso `Invitado`, pero varias operaciones consultan o modifican el registro seleccionado sin comprobar la asignación del instructor al curso. En la baja de evidencia, el modelo resuelve la fila y el archivo a partir del identificador de evidencia. [Rutas de instructor](../../app/Config/Routes_DA.php#L76) · [Baja de evidencia](../../app/Controllers/Actualizacion/Curso.php#L1020) · [Persistencia](../../app/Models/Actualizacion/EvidenciasModel.php#L33)

**Criterio de corrección.** El servidor comprueba la asignación antes de leer, modificar o borrar. Las pruebas con dos instructores y dos cursos verifican los accesos concedidos y rechazados.

### Nombres del alumnado sin escape de salida

Algunos selectores y tablas de asistencia y acreditación insertan nombres almacenados directamente como texto y en atributos HTML. Ese contenido puede interpretarse como marcado en las vistas que abre el personal. [Selector](../../app/Views/Tutorias/tutorado/tutorado_addTutorados.php#L19) · [Asistencia](../../app/Views/Tutorias/tutorado/tutoria_asistencia.php#L51) · [Acreditación](../../app/Views/Tutorias/tutorado/tutoria_acreditar.php#L55)

**Criterio de corrección.** Cada nombre se escapa según su contexto. Los nombres con comillas y signos de puntuación mantienen el texto y la estructura del formulario.

## Severidad media

### Titularidad de la encuesta

El controlador comprueba si una inscripción ya respondió mediante el ID de la ruta y persiste el ID del formulario. La operación necesita verificar que el docente sea titular de la inscripción y que esta cumpla las condiciones institucionales de encuesta. [Controlador](../../app/Controllers/Actualizacion/Curso.php#L535) · [Guardado](../../app/Models/Actualizacion/EncuestaModel.php#L38)

**Criterio de corrección.** La comprobación y la escritura usan una sola inscripción autorizada. Cada inscripción elegible admite una respuesta completa. Los reintentos y fallos parciales conservan la consistencia.

### Cambios de estado mediante GET

Operaciones como concluir un curso, eliminar una inscripción o borrar una evidencia están registradas como GET. El filtro CSRF se aplica a POST. [Rutas administrativas](../../app/Config/Routes_DA.php#L17) · [Baja de evidencia](../../app/Config/Routes_DA.php#L89) · [Filtros](../../app/Config/Filters.php#L104)

**Criterio de corrección.** GET conserva el estado. Los cambios usan métodos de escritura protegidos por CSRF y por el permiso correspondiente.

### Credenciales MySQL en el código versionado

Los grupos `default` y `tutorias` contienen credenciales literales en su configuración base. Su vigencia y alcance fuera del entorno local quedan por determinar. [Grupo de Actualización Docente](../../app/Config/Database.php#L27) · [Grupo de Tutorías](../../app/Config/Database.php#L50)

**Criterio de corrección.** La configuración versionada usa referencias al entorno. Se rotan las credenciales vigentes y se verifica el acceso requerido para cada grupo MySQL.

### Diagnóstico PHP en el directorio público

Un archivo ejecuta el diagnóstico de PHP desde `public/`. Si se incluye en un despliegue con PHP habilitado, puede mostrar módulos, rutas y configuración del entorno. Ruta histórica `public/test.php` en `5827ae3`. [Reglas Apache](../../public/.htaccess#L29)

**Criterio de corrección.** El artefacto que se despliega excluye scripts de diagnóstico, respaldos y bases de datos del directorio público.
