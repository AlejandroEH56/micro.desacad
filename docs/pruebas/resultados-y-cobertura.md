# Resultados y cobertura de Micro desacad

La línea base del 29 de noviembre de 2026 registró **20 pruebas y 51 aserciones** en PHPUnit y un recorrido HTTP en Apache local sobre `develop`, revisión `5827ae3`. Tras la remediación pasaron **28 pruebas y 91 aserciones**, los dos recorridos HTTP y la prueba de concurrencia de MySQL con datos ficticios.

## Verificación posterior a la remediación

Entorno de prueba del 29 de noviembre de 2026 con PHP 8.5.4, CodeIgniter 4.7.6, PHPUnit 9.6.39, MySQL 8.4.13 y PHP-RBAC en SQLite. Se creó una base nueva con los esquemas `Desarrollo` y `tutorias` y se ejecutó `php spark migrate`. La suite también se repitió en PHP 8.4.28. Para HTTP se usó el servidor PHP de desarrollo en loopback con el directorio `public/` de la copia. [Bitácora](../remediacion/bitacora-de-cambios.md)

| Verificación | Resultado |
| --- | --- |
| PHPUnit | **28 pruebas, 91 aserciones.** Se conservó la línea base y se agregaron pruebas de cupo, duplicados, titularidad y reintentos de encuesta, consecutivos, reversión de acreditación, fases y evidencia cuando falla una escritura. [Pruebas de integridad](../../tests/database/RemediacionIntegridadTest.php) |
| HTTP nominal | **Pasó.** Login en `127.0.0.1` y `localhost`, ficha y formularios de cuenta, curso, tutoría, asistencia y un PDF de cada módulo. [Prueba HTTP nominal](../../tests/smoke_local.py) |
| HTTP por roles | **Pasó.** Dos tutores y dos instructores accedieron a sus registros. Se denegaron grupos, cursos, encuestas, expedientes y evidencias ajenos. También pasó la entrada de un docente sin tutor asignado, el cambio de puesto y la invalidación de su sesión previa. [Prueba HTTP de remediación](../../tests/smoke_remediacion.py) |
| HTTP de operaciones | **Pasó.** Sesión, tres fases, reporte y PDF, asistencia y acreditación de Tutorías, periodos, grupos, grado, inscripción y constancia. La baja por GET y el POST sin CSRF se rechazaron y la baja por POST con CSRF funcionó. Se verificaron los límites de tipo y tamaño de evidencias y la carga administrativa de logos. [Prueba HTTP de remediación](../../tests/smoke_remediacion.py) |
| MySQL con dos conexiones | **Pasó.** Dos solicitudes simultáneas para el último cupo dejaron una inscripción. Dos acreditaciones simultáneas de cursos distintos emitieron consecutivos anuales diferentes. [Prueba de concurrencia](../../tests/mysql_remediacion.php) |
| Migración versionada | **Pasó.** La migración creó la clave única anual sobre una base nueva. [Migración](../../app/Database/Migrations/2026-11-29-052500_ConsecutivoAnual.php) |
| Rutas y archivos públicos | Se revisaron 117 rutas de aplicación y todos sus destinos apuntan a métodos públicos existentes. Los recorridos HTTP confirmaron el retiro del diagnóstico y del acceso directo a las evidencias históricas. |

## Repetir las pruebas

Ejecuta la suite desde la raíz del repositorio con PHP, las extensiones del proyecto y PHPUnit 9.6.

```sh
php writable/local/phpunit-9.phar --no-coverage --do-not-cache-result
```

El recorrido nominal funciona sobre la semilla `DesarrolloLocal`. Cada ejecución crea un curso, una tutoría y una asistencia de prueba. Configura `app.baseURL` con el puerto que vayas a usar.

```sh
DESACAD_TEST_PORT=8081 python3 -B tests/smoke_local.py
```

### Repetir la integración y la concurrencia en un laboratorio

1. Prepara un directorio desechable en `/tmp/desacad-*` con una instancia MySQL que escuche únicamente en el socket `mysql.sock` de ese directorio. Carga el esquema local `app/Database/schema.mysql.sql` mediante ese socket.
2. Prepara la copia del proyecto en la subcarpeta `app/`. Crea su propio `.env` con entorno `development`, URL de loopback y ambas conexiones MySQL con `.hostname` igual a la ruta absoluta del socket. La copia debe tener sus directorios `writable/` y una base PHP-RBAC de prueba independiente. Puedes crearla con el archivo `vendor/owasp/phprbac/PhpRbac/database/sqlite.sql`, usando el prefijo `phprbac_` que espera la configuración de la librería.
3. En la copia, configura `DESACAD_LOCAL_PASSWORD` con una contraseña de prueba de al menos 12 caracteres. Ejecuta `php spark db:seed DesarrolloLocal` y `php spark migrate`. Inicia la copia con `php spark serve --host 127.0.0.1 --port 18984`.
4. Desde el repositorio, usa las variables de la copia y prepara los registros reservados. Los recorridos modifican los datos ficticios y el primer logo de la copia. Para repetirlos, inicializa un laboratorio limpio.

```sh
export DESACAD_LOCAL_PASSWORD='<contraseña de la semilla del laboratorio>'
export DESACAD_TEST_PORT=18984
desacad_lab='/tmp/desacad-<identificador>'
python3 -B tests/fixtures_remediacion.py "$desacad_lab"
php tests/mysql_remediacion.php "$desacad_lab/app"
python3 -B tests/smoke_local.py
python3 -B tests/smoke_remediacion.py
```

## Verificaciones pendientes en el entorno institucional

- Aplicar la migración sobre una copia del esquema real y revisar duplicados históricos, asignaciones vigentes y acceso a evidencias trasladadas.
- Verificar la matriz institucional de roles, el mínimo de asistencia y los periodos solapados con el área responsable. La suite comprueba las decisiones anotadas en la bitácora.
- Verificar la compensación al perder PHP-RBAC durante el alta, la rotación de credenciales antiguas y la presentación de los PDF con las fuentes institucionales.

[Aplicación en un entorno existente](../remediacion/aplicacion-en-un-entorno-existente.md)
