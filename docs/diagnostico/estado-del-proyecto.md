# Estado del proyecto Micro desacad

Este documento conserva el diagnóstico de la revisión `5827ae3`. Las correcciones y la verificación posterior están en la [bitácora de cambios](../remediacion/bitacora-de-cambios.md).

Micro desacad usa CodeIgniter 4.7.6, Dompdf 3.1.6 y dos grupos MySQL. El recorrido nominal de ambos módulos funciona en Apache local con la cuenta de desarrollo. Existen brechas de autorización, validación e integridad que deben resolverse antes de considerar completo el flujo de todos los perfiles. [Rutas de la aplicación](../../app/Config/Routes.php#L38) · [Resultados de pruebas](../pruebas/resultados-y-cobertura.md)

## Flujos del sistema

| Área | Función y alcance |
| --- | --- |
| Sesión y roles | El login compara la contraseña con el hash y guarda el usuario y su puesto en sesión. PHP-RBAC comprueba permisos asociados al puesto. [Login](../../app/Controllers/Login.php#L22) · [Filtro de sesión](../../app/Filters/SessionFilter.php#L12) |
| Actualización Docente | El administrador gestiona usuarios, periodos, cursos, inscripciones, acreditación y constancias. El docente consulta cursos y responde encuestas. El instructor registra planeación, sesiones, reportes y evidencias. [Rutas del módulo](../../app/Config/Routes_DA.php#L9) |
| Tutorías | Registra periodos escolares, tutores, grupos y alumnos. Gestiona tutorías grupales e individuales, asistencia, acreditación, canalizaciones e informes de seguimiento. [Rutas del módulo](../../app/Config/Routes_TA.php#L13) |

## Reglas de negocio observadas

| Regla presente en el código | Estado y brecha |
| --- | --- |
| La contraseña se verifica contra su hash y el menú requiere un puesto en sesión. | Verificado con una cuenta ficticia. Falta comprobar los permisos de una cuenta recién creada cuando el ID del usuario y el ID del puesto sean distintos. [Validación](../../app/Models/Actualizacion/UsuarioModel.php#L253) · [Alta](../../app/Controllers/Actualizacion/Usuario.php#L123) |
| La ficha admite un usuario sin grado o puesto. La edición rechaza campos inválidos. | Verificados los casos negativos del perfil y la navegación en la ficha. El guardado de puesto y grado sigue siendo un recorrido distinto con problemas. [Consulta de cuenta](../../app/Models/Actualizacion/UsuarioModel.php#L327) · [Edición del perfil](../../app/Controllers/Actualizacion/Usuario.php#L273) |
| Un curso incluye fechas ordenadas, capacidad y campos descriptivos. | La edición exige duración numérica positiva. El alta acepta duración alfanumérica. Ambas validan capacidad numérica sin exigir un entero positivo. [Alta](../../app/Controllers/Actualizacion/Curso.php#L102) · [Edición](../../app/Controllers/Actualizacion/Curso.php#L183) |
| La interfaz presenta el cupo y el estado de bloqueo de los cursos. | El controlador de inscripción guarda sin comprobar cupo, bloqueo, conclusión o duplicados. La existencia de restricciones equivalentes en el esquema institucional queda por confirmar. [Cupo](../../app/Models/Actualizacion/CursoModel.php#L404) · [Inscripción administrativa](../../app/Controllers/Actualizacion/Curso.php#L252) · [Inscripción desde el curso](../../app/Controllers/Actualizacion/Curso.php#L629) |
| La acreditación marca la inscripción y crea una constancia con consecutivo anual. | Se comprueba la pertenencia al curso indicado en el formulario y se omiten inscripciones ya acreditadas. El cambio de estado y la creación de la constancia son escrituras separadas. Falta verificar reintentos y concurrencia del consecutivo. [Acreditación](../../app/Controllers/Actualizacion/Curso.php#L309) |
| Las preguntas de encuesta son obligatorias y las respuestas tienen un rango de 1 a 5. | La regla numérica admite decimales. El controlador comprueba la encuesta completada con el ID de ruta y guarda el ID del formulario. La encuesta y las respuestas se insertan por separado. [Encuesta](../../app/Controllers/Actualizacion/Curso.php#L535) · [Persistencia](../../app/Models/Actualizacion/EncuestaModel.php#L38) |
| Una tutoría grupal registra grupo, actividad, horas y fecha. La asistencia y la acreditación se guardan por tutorado. | Verificados el guardado de cada integrante del lote y el rechazo de lotes vacíos en el modelo. Los controladores validan campos individuales. Queda pendiente aplicar los controles de pertenencia al grupo, vigencia del periodo, horas positivas y duplicados. [Registro](../../app/Controllers/Tutorias/Tutorado.php#L180) · [Asistencia](../../app/Controllers/Tutorias/Tutorado.php#L436) · [Acreditación](../../app/Controllers/Tutorias/Tutorado.php#L502) |
| Un periodo escolar contiene nombre, fecha inicial y fecha final. | El alta comprueba las fechas individualmente. La edición comprueba el orden y exige un nombre numérico. [Alta](../../app/Controllers/Tutorias/Periodo.php#L70) · [Edición](../../app/Controllers/Tutorias/Periodo.php#L103) |
| Una canalización registra tutoría, departamento, diagnóstico, actividades y fecha. | Hay reglas de presencia y longitud. La validación de relaciones y el acceso por tutor y expediente requieren corrección. [Canalización](../../app/Controllers/Tutorias/Canalizacion.php#L185) |

El equipo debe confirmar qué condición habilita una inscripción o una constancia, si la encuesta admite decimales, cuál es la asistencia mínima para acreditar y si se permiten periodos solapados. También debe confirmar quién puede consultar y descargar una canalización. Estas decisiones determinan los resultados esperados de las pruebas de negocio.

## Formularios y rutas por corregir

| Recorrido | Problema y resultado esperado |
| --- | --- |
| Actualizar puesto | El formulario envía un puesto a un controlador que exige campos académicos y usa el modelo de usuario para guardar. El formulario también carece de campo CSRF. El cambio debe persistir en la entidad de puesto y reflejarse en los permisos esperados. [Formulario](../../app/Views/Actualizacion/usuario/usuario_update.php#L24) · [Controlador](../../app/Controllers/Actualizacion/Usuario.php#L202) |
| Agregar grado | El formulario carece de campo CSRF, el controlador lee un campo ausente y delega en un método que falta. El grado debe guardarse para el usuario indicado con validación de los campos académicos. [Formulario](../../app/Views/Actualizacion/usuario/usuario_grado.php#L25) · [Controlador](../../app/Controllers/Actualizacion/Usuario.php#L302) |
| Alta de usuario y rol | El alta guarda usuario, grado y puesto en pasos separados. Asigna el rol con el ID del usuario, mientras la sesión lo consulta con el ID del puesto. Un alta completa debe incluir las relaciones correctas y conservar la consistencia si falla una escritura. [Alta](../../app/Controllers/Actualizacion/Usuario.php#L123) · [Login](../../app/Controllers/Login.php#L42) |
| Sesión y plan | El plan valida campos de la primera fase y guarda tres fases por separado. El formulario y la redirección requieren revisión de los parámetros exigidos por la ruta. El guardado debe validar y conservar las tres fases como una unidad. [Ruta](../../app/Config/Routes_DA.php#L82) · [Controlador](../../app/Controllers/Actualizacion/Curso.php#L747) |
| Selección de alumnos por lote | El formulario envía una colección cuya forma y pertenencia al grupo deben comprobarse en el servidor. El guardado debe validar la selección antes de escribir y aplicar la regla acordada para duplicados. [Agregar tutorados](../../app/Controllers/Tutorias/Tutorado.php#L236) |
| Grupo y periodo escolar | `Semestre` acepta texto con mínimo de tres caracteres. El formulario debe aplicar el catálogo o rango acordado y usar las mismas reglas de nombre y fechas al crear y editar periodos. [Grupo](../../app/Controllers/Tutorias/Grupo.php#L124) · [Periodo](../../app/Controllers/Tutorias/Periodo.php#L103) |
| Destinos sin implementación | Cuatro destinos de las 120 rutas revisadas carecen de método. Son `Curso::usuarioConstancia`, `Curso::cursoConstancia`, `Curso::saveAcreditacion` y `Usuario::delete`. Verificar qué recorridos requiere el equipo e implementar o retirar las rutas correspondientes. [Rutas](../../app/Config/Routes_DA.php#L21) |

## Prácticas de código

Las rutas explícitas con autorouting deshabilitado, los modelos separados por módulo, el hash de contraseñas y las consultas con parámetros en operaciones como la consulta de perfil son una base para ampliar la cobertura. Las vistas usan escape en varios recorridos y las pruebas pueden sembrar datos ficticios. [Enrutamiento](../../app/Config/Routes.php#L18) · [Modelo de usuario](../../app/Models/Actualizacion/UsuarioModel.php#L253) · [Semilla](../../app/Database/Seeds/DesarrolloLocal.php)

El orden de trabajo es cerrar los controles pendientes de seguridad, unificar validaciones de alta y edición y aplicar transacciones en las operaciones que escriben varias filas o archivos. Las migraciones versionadas deben documentar las restricciones efectivas y permitir repetir las pruebas sobre un MySQL aislado. [Hallazgos de seguridad](hallazgos-de-seguridad.md) · [Pruebas pendientes](../pruebas/resultados-y-cobertura.md)
