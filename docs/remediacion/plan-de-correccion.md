# Plan de corrección de Micro desacad

El plan parte de la revisión `5827ae3` de `develop` del 29 de noviembre de 2026. Cubre los ocho [hallazgos de seguridad](../diagnostico/hallazgos-de-seguridad.md) y los [problemas de formularios, rutas y reglas de negocio](../diagnostico/estado-del-proyecto.md). La [bitácora de cambios](bitacora-de-cambios.md) registra la implementación, los resultados y las comprobaciones institucionales pendientes.

## Orden de ejecución

| Etapa | Entrega | Condición para avanzar |
| --- | --- | --- |
| 1. Contención y preparación | Retirar el diagnóstico público, configurar las credenciales fuera del código y preparar una copia MySQL de prueba con datos ficticios. | La aplicación arranca con configuración externa y los registros de prueba permiten distinguir roles y propietarios. |
| 2. Acceso y evidencias | Proteger Tutorías, escapar nombres y restringir operaciones de instructor y evidencias. | Pasan las pruebas de acceso legítimo y de denegación sin exposición ni escrituras. Las descargas autorizadas siguen disponibles. |
| 3. Operaciones y formularios | Migrar escrituras GET, corregir la encuesta y reparar el alta de usuario, puesto, grado, periodos y plan de sesión. | Formularios, controladores y rutas coinciden. Los errores se muestran y las entradas inválidas se rechazan antes de escribir. |
| 4. Integridad y cierre | Aplicar reglas confirmadas de cupo, asistencia, acreditación y constancias. Resolver las rutas sin implementación. | Pasan los casos MySQL de concurrencia y fallo parcial, la suite PHP y el recorrido HTTP de ambos módulos. |

Antes de cambiar permisos, confirmar quién administra cada catálogo, qué puede ver un tutor de su grupo y quién puede consultar o descargar canalizaciones. Mantener explícitas las asignaciones instructor–curso. Para probarlas, preparar al menos dos tutores, dos instructores y registros separados. La semilla administrativa actual cubre el recorrido nominal. [Flujos y roles](../diagnostico/estado-del-proyecto.md#flujos-del-sistema) · [Cobertura actual](../pruebas/resultados-y-cobertura.md#verificación-posterior-a-la-remediación)

## Corrección de los hallazgos de seguridad

### Diagnóstico PHP en el directorio público

Retirar el diagnóstico de `public/` y revisar los archivos auxiliares del artefacto de despliegue. Revisar el inventario de evidencias antes de mover archivos históricos. Cerrar el hallazgo cuando una instalación limpia sirva el punto de entrada y los recursos previstos, y el paquete de despliegue excluya diagnósticos, bases de datos y respaldos del directorio web. [Hallazgo](../diagnostico/hallazgos-de-seguridad.md#diagnóstico-php-en-el-directorio-público)

### Credenciales MySQL en el código versionado

Identificar con el administrador las credenciales vigentes y los permisos necesarios sobre `Desarrollo` y `tutorias`, incluidas las consultas entre esquemas. Preparar las credenciales nuevas en la configuración privada, retirar los valores literales versionados y rotar cualquier credencial todavía vigente. Validar primero la conexión con ambas bases en un entorno autorizado. El cierre requiere arranque con variables de entorno, verificación de privilegios y retiro de las credenciales anteriores cuando corresponda. La bitácora registra el resultado sin incluir valores de acceso. [Hallazgo](../diagnostico/hallazgos-de-seguridad.md#credenciales-mysql-en-el-código-versionado)

### Acceso a expedientes y escrituras de Tutorías

Aplicar un filtro común de sesión a las rutas del módulo. En controladores y consultas, comprobar el permiso sobre la acción y el alcance sobre el grupo, alumno o expediente antes de leer o escribir. Aplicar la misma política a formulario, guardado y PDF. Para asistencia y acreditación por lote, verificar todos los elementos antes de persistir. Cerrar con pruebas de administrador autorizado, tutor asignado, tutor de otro grupo y persona sin sesión. Una denegación debe conservar los datos y omitir el expediente de la respuesta. [Hallazgo](../diagnostico/hallazgos-de-seguridad.md#acceso-a-expedientes-y-escrituras-de-tutorías)

### Nombres del alumnado sin escape de salida

Aplicar escape según el contexto a los selectores, asistencia y acreditación. Revisar las vistas hermanas que muestran el mismo dato. Cerrar con una prueba de renderizado que conserve nombres con comillas, signos de puntuación y acentos como texto y mantenga la estructura del formulario. [Hallazgo](../diagnostico/hallazgos-de-seguridad.md#nombres-del-alumnado-sin-escape-de-salida)

### Autorización de instructores por curso

Reutilizar una comprobación de asignación instructor–curso en lectura, planeación, sesión, reporte y evidencias. Resolver el curso a partir de la sesión o de la evidencia cuando la operación se dirige a esos registros. Mantener el permiso administrativo explícito según la política acordada. Cerrar con dos instructores y dos cursos. Cada instructor conserva el acceso a su curso y el rechazo sobre registros ajenos deja intactos archivos y filas. [Hallazgo](../diagnostico/hallazgos-de-seguridad.md#autorización-de-instructores-por-curso)

### Carga de evidencias sin validación efectiva

Aplicar al campo `Imagen` las reglas de tipo por contenido, tamaño y dimensiones. Guardar en almacenamiento privado y entregar desde un controlador que compruebe el acceso al curso. Inventariar las evidencias existentes, respaldar archivo y referencia, y migrar los archivos válidos antes de retirar su acceso directo. Mantener coherentes el archivo y la fila si falla el guardado o el borrado. Cerrar con cargas y descargas válidas, rechazos por tipo y tamaño, y pruebas de fallo parcial. [Hallazgo](../diagnostico/hallazgos-de-seguridad.md#carga-de-evidencias-sin-validación-efectiva)

### Cambios de estado mediante GET

Inventariar las bajas, bloqueos, inscripciones y conclusiones que usan GET. Cambiar conjuntamente rutas y formularios a métodos de escritura con CSRF y el permiso correspondiente. Actualizar enlaces y redirecciones del mismo recorrido en la misma entrega. Cerrar con pruebas que comprueben que GET conserva el estado, que la escritura autorizada funciona y que una solicitud denegada deja los datos intactos. [Hallazgo](../diagnostico/hallazgos-de-seguridad.md#cambios-de-estado-mediante-get)

### Titularidad de la encuesta

Resolver una sola inscripción, comprobar titularidad y aplicar la elegibilidad acordada antes de validar o guardar las respuestas. Cambiar el formulario y la ruta de consulta en la misma entrega para mantener el recorrido docente. Guardar encuesta y respuestas en una transacción. Revisar datos existentes antes de imponer unicidad por inscripción. Cerrar con una encuesta elegible, una denegación por titularidad, reintentos y fallo parcial sin respuestas incompletas. [Hallazgo](../diagnostico/hallazgos-de-seguridad.md#titularidad-de-la-encuesta)

## Corrección de los recorridos funcionales

| Recorrido | Cambio previsto | Criterio de aceptación |
| --- | --- | --- |
| Alta de usuario y rol | Hacer que el alta y el login utilicen el mismo ID de puesto en PHP-RBAC. Agrupar las escrituras MySQL que pertenecen al alta. Definir cómo reintentar o compensar la asignación de rol si el almacén de permisos falla. | Una cuenta cuyos IDs de usuario y puesto difieren recibe el rol correcto. Un fallo de asignación deja un estado recuperable y evita habilitar permisos incompletos. |
| Actualizar puesto y agregar grado | Separar los formularios, validadores y modelos de puesto y grado. Incluir el campo CSRF y reflejar la vigencia y el permiso del puesto después del cambio. | Puesto y grado se guardan en sus entidades. Los errores se muestran sin cambiar el perfil y el usuario recibe el permiso esperado tras actualizar la sesión. |
| Alta y edición de curso | Unificar duración, capacidad, fechas y campo de requerimiento. Acordar unidad de duración y capacidad permitida. | Alta y edición aplican la misma regla. Los casos límite muestran el error antes de persistir. |
| Inscripción y cupo | Definir la elegibilidad según estado, vigencia y cupo. Aplicar la decisión desde ambos formularios de inscripción. Proteger el último cupo frente a solicitudes simultáneas con una operación atómica. | Se cubren último cupo, curso bloqueado, concluido o fuera de vigencia y reinscripción. Dos registros concurrentes respetan el límite. |
| Acreditación y constancia | Verificar el estado elegible del curso. Guardar acreditación y constancia en una transacción y proteger la unicidad del consecutivo anual. | Reintentar conserva una sola constancia. Un fallo revierte el conjunto y dos altas simultáneas obtienen consecutivos distintos. |
| Sesión y plan | Corregir los parámetros de rutas, formulario y redirección. Validar y guardar las tres fases del plan como una unidad. | Guardar una sesión abre el plan correspondiente. Cualquier error de fase impide el guardado parcial. |
| Grupos y periodos | Acordar el catálogo de semestre y si se permiten periodos solapados. Aplicar las mismas reglas de nombre, fechas y vigencia en alta y edición. | Un nombre textual válido se conserva y se rechazan fechas invertidas y semestres fuera del rango acordado. |
| Tutorados, asistencia y acreditación | Validar colección, pertenencia, periodo, horas positivas y duplicados según la operación. Acordar el mínimo de asistencia y revisar las relaciones de tutoría, alumno y departamento al canalizar. | El lote se guarda completo cuando todos los registros son válidos. Las selecciones vacías, duplicadas o de otro grupo siguen la regla acordada sin escrituras parciales. |
| Rutas sin implementación | Revisar `Curso::usuarioConstancia`, `Curso::cursoConstancia`, `Curso::saveAcreditacion` y `Usuario::delete` con el equipo. Implementar los recorridos necesarios y retirar los duplicados junto con sus enlaces. | Cada ruta publicada apunta a un método existente y funciona desde su enlace o formulario con el permiso previsto. |

Las decisiones de elegibilidad, mínimo de asistencia, escala de encuesta, vigencia y consecutivos deben basarse en las reglas institucionales. Los criterios de acceso a grupos y expedientes requieren una matriz acordada de roles y operaciones. [Reglas observadas](../diagnostico/estado-del-proyecto.md#reglas-de-negocio-observadas) · [Formularios y rutas](../diagnostico/estado-del-proyecto.md#formularios-y-rutas-por-corregir)

## Verificación y registro de cada entrega

1. Confirmar la revisión de partida y reproducir la línea base funcional sobre datos ficticios. Añadir cobertura para el comportamiento corregido.
2. Ejecutar las pruebas específicas, la suite PHPUnit y el recorrido HTTP cuando cambien rutas, roles o formularios. Para transacciones, restricciones y concurrencia, usar MySQL aislado. Reservar SQLite para los casos de lógica aislada. [Resultados de referencia](../pruebas/resultados-y-cobertura.md)
3. Para cambios de esquema o almacenamiento, preparar una migración versionada, respaldar los datos afectados y verificar el impacto en una copia autorizada. Incorporar restricciones explícitas después de revisar los registros existentes que puedan incumplirlas. Si una entrega debe revertirse, conservar la restricción de acceso durante la recuperación.
4. Registrar en la bitácora el hallazgo, la revisión o PR, el cambio, la prueba ejecutada y su resultado. Marcar una corrección como verificada cuando cumpla el criterio de aceptación correspondiente. [Bitácora de cambios](bitacora-de-cambios.md)
