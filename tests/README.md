# Pruebas y estado de Micro desacad

Línea base del código revisado el 29 de noviembre de 2026 en `develop`, revisión `5827ae3`. Los estados de esta página describen lo observado en el código y el entorno local. Las reglas institucionales y la configuración de producción requieren confirmación del equipo.

La remediación elevó la suite a **28 pruebas y 91 aserciones**. Para los resultados actuales y la preparación del laboratorio HTTP y MySQL, consulta [los resultados posteriores a la remediación](../docs/pruebas/resultados-y-cobertura.md). Las tablas de línea base que siguen conservan el diagnóstico de la revisión inicial.

## Ejecutar las pruebas

La suite PHP usa PHPUnit 9.6, CodeIgniter 4.7 y SQLite en memoria para los casos de modelos. Los casos de formularios invocan los controladores con modelos simulados y verifican que los datos inválidos se rechazan antes de escribir.

```sh
php writable/local/phpunit-9.phar --no-coverage --do-not-cache-result
```

Si PHPUnit 9.6 está disponible en `PATH`, ejecuta `phpunit --no-coverage` desde la raíz. Activa `gd`, `mysqli`, `dom`, `sqlite3`, `pdo_sqlite`, `intl` y `mbstring` en el PHP que ejecutes.

La prueba HTTP usa la semilla `DesarrolloLocal` y la contraseña de prueba configurada en `.env`. Cada ejecución crea un curso, una tutoría y una asistencia ficticios. Usa una base local de desarrollo preparada con esa semilla.

```sh
DESACAD_TEST_PORT=8081 python3 -B tests/smoke_local.py
```

Con `spark serve` en `8080`, omite `DESACAD_TEST_PORT`. Mantén `app.baseURL` en el mismo puerto que el servidor que se va a probar.

## Línea base y cobertura

| Verificación | Resultado |
| --- | --- |
| Suite original de plantilla | 5 pruebas y 7 aserciones. Cubre arranque, sesión y un modelo de ejemplo. |
| Suite con las pruebas nuevas | 20 pruebas y 51 aserciones con PHP 8.5.4. |
| Integración HTTP en Apache local | Pasó el inicio de sesión en `127.0.0.1` y `localhost`, acceso administrativo, ficha y formularios, alta y consulta de curso, registro de tutoría y asistencia, y un PDF de cada módulo. |
| Inventario de rutas | Se revisaron 120 registros de rutas de aplicación. Cuatro apuntan a métodos que faltan. |

[Modelos y persistencia](database/ModelosNegocioTest.php) comprueba el hash de contraseña, el registro de asistencia por tutorado, el estado de acreditación y los lotes vacíos. [Validación de formularios](unit/ValidacionFormulariosTest.php) cubre identificadores, nombre, apellido, CURP, RFC y sexo del perfil, además del orden de fechas, duración, capacidad y requerimiento del curso. [Prueba HTTP](smoke_local.py) cubre el recorrido local con datos de ejemplo.

Las pruebas de modelos en SQLite comprueban la lógica de persistencia del código. El esquema completo, las restricciones MySQL, los flujos por rol, la concurrencia y la compatibilidad con datos históricos requieren casos adicionales. La prueba HTTP administra un usuario de semilla, así que sus resultados no establecen los permisos de todos los perfiles.

## Qué hace el sistema

| Área | Flujo observado | Puntos de entrada |
| --- | --- | --- |
| Sesión y permisos | Valida correo y contraseña, guarda el usuario y su puesto en sesión y consulta permisos con PHP-RBAC. | [Login](../app/Controllers/Login.php#L14), [filtro por puesto](../app/Filters/SessionFilter.php#L12) |
| Actualización Docente | Administración de periodos, usuarios, cursos, inscripciones y constancias. Consultas y encuestas para docentes. Planeación, evidencias e informes para instructores. | [Rutas de Actualización](../app/Config/Routes_DA.php#L9) |
| Tutorías | Gestión de tutores, grupos y alumnos, tutorías grupales e individuales, asistencia, acreditación y canalización. Exportación de seguimiento y resultados. | [Rutas de Tutorías](../app/Config/Routes_TA.php#L13) |

## Reglas de negocio observadas

| Regla en el código | Estado | Evidencia y próxima prueba |
| --- | --- | --- |
| El inicio de sesión compara la contraseña con el hash del usuario. El menú exige un puesto en sesión. | Verificado el hash y el recorrido de la cuenta de desarrollo. | [UsuarioModel](../app/Models/Actualizacion/UsuarioModel.php#L253), [Principal](../app/Controllers/Principal.php#L11). Probar los permisos de una cuenta recién creada. |
| El perfil admite usuarios sin grado o puesto. Los campos inválidos se rechazan al editar. | Verificado en controladores y en la navegación local. | [Consulta de cuenta](../app/Models/Actualizacion/UsuarioModel.php#L327), [validación del perfil](../app/Controllers/Actualizacion/Usuario.php#L273). |
| El curso exige fechas ordenadas y campos mínimos. | Parcial. La edición exige duración numérica positiva y el alta acepta texto alfanumérico. La capacidad se valida como número, sin exigir entero positivo. | [Alta](../app/Controllers/Actualizacion/Curso.php#L102), [edición](../app/Controllers/Actualizacion/Curso.php#L183). Confirmar si la duración admite unidades y probar la misma regla en endpoints de alta y edición. |
| La interfaz presenta cupo y bloqueo para las inscripciones. | Parcial. Las escrituras registran la inscripción sin comprobar cupo, estado o duplicados en el controlador. | [Listado y alta](../app/Controllers/Actualizacion/Curso.php#L219), [modelo de cupo](../app/Models/Actualizacion/CursoModel.php#L404). Confirmar restricciones MySQL y probar último cupo, curso bloqueado y concurrencia. |
| La acreditación de un curso marca la inscripción y crea una constancia. | Parcial. El controlador comprueba que la inscripción pertenezca al curso indicado en el formulario y que aún no esté acreditada. La escritura de constancia y el consecutivo quedan fuera de una transacción. | [Acreditación](../app/Controllers/Actualizacion/Curso.php#L309). Probar reintento, error de escritura y concurrencia del consecutivo anual. Confirmar si solo se acredita un curso concluido. |
| Las respuestas de encuesta son obligatorias y tienen un rango de 1 a 5. | Parcial. La regla es numérica, admite decimales dentro del rango y la comprobación de encuesta completada usa el ID de la ruta. El guardado usa el ID del formulario. | [Controlador](../app/Controllers/Actualizacion/Curso.php#L535), [guardado](../app/Models/Actualizacion/EncuestaModel.php#L38). Confirmar si la escala exige enteros, comprobar pertenencia y asegurar el lote. |
| Una tutoría grupal registra grupo, actividad, horas y fecha. La asistencia y la acreditación se guardan por tutorado. | Verificada la persistencia nominal y el rechazo de lotes vacíos en el modelo. Falta comprobar pertenencia al grupo, horas positivas, periodo vigente y duplicados antes de escribir. | [Alta](../app/Controllers/Tutorias/Tutorado.php#L180), [asistencia](../app/Controllers/Tutorias/Tutorado.php#L436), [acreditación](../app/Controllers/Tutorias/Tutorado.php#L502). Confirmar si la acreditación requiere un mínimo de asistencia. |
| Los periodos de Tutorías tienen un nombre y dos fechas. | Inconsistente. El alta valida las fechas individualmente y la edición comprueba su orden. La edición también exige un nombre numérico. | [Alta y edición](../app/Controllers/Tutorias/Periodo.php#L70). Probar nombre textual, fechas invertidas y límites del periodo. Confirmar si los periodos pueden solaparse. |
| La canalización registra tutoría, departamento, diagnóstico, actividades y fecha. | Parcial. Hay reglas de presencia y longitud; queda por verificar que los registros pertenecen al tutor y que su acceso procede. | [Alta de canalización](../app/Controllers/Tutorias/Canalizacion.php#L185). Confirmar quién puede crear, consultar y descargar el seguimiento. |

## Formularios y recorridos a corregir

| Prioridad | Flujo | Qué corregir y verificar |
| --- | --- | --- |
| 1 | Tutorías, acceso y autorización | Autenticar todo el módulo y aplicar permisos equivalentes al abrir y guardar formularios. Comprobar el acceso por tutor, grupo y expediente, incluidos los PDF y las escrituras en lote. [Rutas](../app/Config/Routes_TA.php#L13) |
| 1 | Evidencias de cursos | Ejecutar realmente las reglas de archivo sobre el campo `Imagen`, limitar tipo, tamaño y dimensiones, almacenar fuera de `public/` y servir archivos mediante un controlador autorizado. Verificar también la asignación instructor–curso. [Carga](../app/Controllers/Actualizacion/Curso.php#L952) |
| 1 | Selección y asistencia de alumnado | Escapar nombres en texto y atributos HTML. Validar en el servidor el arreglo de seleccionados, sus enteros, su unicidad, la pertenencia al grupo y la relación con la tutoría. [Selección](../app/Views/Tutorias/tutorado/tutorado_addTutorados.php#L19), [guardado](../app/Controllers/Tutorias/Tutorado.php#L236) |
| 1 | Cambios de estado y encuesta | Reservar GET para consultas. Exigir CSRF en las escrituras y autorización por registro en encuestas y las operaciones de instructor. [Rutas](../app/Config/Routes_DA.php#L9), [filtros](../app/Config/Filters.php#L104) |
| 2 | Actualizar cuenta y agregar grado | Los formularios de puesto y grado carecen del campo CSRF. El primero envía un puesto a un controlador que exige campos académicos y llama al modelo de usuarios. El segundo lee un campo ausente y llama a un método que falta. Separar puesto y grado, mostrar errores y probar el guardado y los permisos posteriores. [Cuenta](../app/Controllers/Actualizacion/Usuario.php#L202), [grado](../app/Controllers/Actualizacion/Usuario.php#L302) |
| 2 | Alta de usuario y asignación de rol | El alta guarda usuario, grado y puesto por separado y asigna el rol con el ID de usuario. El login consulta el rol con el ID del puesto. Probar una cuenta donde los dos IDs sean distintos y un fallo de asignación. [Alta](../app/Controllers/Actualizacion/Usuario.php#L123), [sesión](../app/Controllers/Login.php#L42) |
| 2 | Sesión y plan de curso | El plan guarda tres fases, pero valida campos solo de la primera. Revisar también los dos parámetros de ruta que requiere el formulario y asegurar el guardado completo de las tres fases. [Captura y guardado](../app/Controllers/Actualizacion/Curso.php#L747) |
| 2 | Grupo y periodo escolar | Validar `Semestre` con el catálogo o rango acordado. La regla actual acepta texto y exige tres caracteres. Alinear nombre y fechas de periodo entre alta y edición. [Grupo](../app/Controllers/Tutorias/Grupo.php#L124), [periodo](../app/Controllers/Tutorias/Periodo.php#L103) |
| 2 | Rutas sin implementación | Resolver los destinos `Curso::usuarioConstancia`, `Curso::cursoConstancia`, `Curso::saveAcreditacion` y `Usuario::delete`. Confirmar primero si hay rutas que deban retirarse por duplicar otro flujo. [Registro de rutas](../app/Config/Routes_DA.php#L17) |

La revisión de seguridad también identificó credenciales MySQL incorporadas al código y un diagnóstico PHP bajo el directorio público. Retira y rota las credenciales si siguen vigentes, y excluye el diagnóstico del servicio web. El estado de esas credenciales y la exposición del servidor institucional quedan por verificar.

## Prácticas de código

El proyecto usa rutas explícitas, modelos separados por módulo, consultas con parámetros en operaciones como la búsqueda de la cuenta, hashes de contraseña, validación de campos en distintos controladores y escape de salida en vistas como la ficha de usuario. La semilla de desarrollo y las pruebas aisladas permiten ampliar la cobertura con datos ficticios.

Conviene compartir las reglas entre alta y edición, separar reglas de negocio de la presentación y usar transacciones para operaciones de varias escrituras. También quedan pendientes migraciones reproducibles y versionadas para el esquema que se distribuye por separado. Las pruebas futuras deben cubrir filas relacionadas, permisos por registro, entradas inválidas sin escrituras y reintentos en operaciones con efectos secundarios.
