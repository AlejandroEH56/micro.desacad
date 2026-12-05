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

## Validación de RBAC con esquemas de prueba

El 5 de diciembre de 2026 se verificó `update/rbac-integration` en una instancia MySQL aislada que contenía `db_desarrollo_test` y `db_tutorias_test`. La aplicación usó una cuenta con permisos sobre esos esquemas y una copia independiente del almacén SQLite de PHP-RBAC. La semilla y las consultas entre módulos toman los nombres de esquema de la configuración de cada conexión.

- PHPUnit completó **28 pruebas y 91 aserciones** tanto en PHP 8.4 como en PHP 8.5.
- Pasaron la semilla, la migración, los dos recorridos HTTP y las pruebas de concurrencia de MySQL.
- Los recorridos comprobaron acceso administrativo, denegaciones por rol, alcance por tutor y por curso, asignación de rol al puesto vigente e invalidación de la sesión anterior tras un cambio de puesto.

Para repetirlo, prepara un laboratorio como el de la sección anterior. En la copia del esquema SQL, ajusta el nombre de las bases en `CREATE DATABASE`, `USE` y las claves foráneas entre esquemas. Usa estos valores en el `.env` de la copia.

```dotenv
database.default.database = db_desarrollo_test
database.tutorias.database = db_tutorias_test
```

Después de la semilla y la migración, usa los nombres de prueba al cargar los datos ficticios.

```sh
python3 -B tests/fixtures_remediacion.py "$desacad_lab" --desarrollo db_desarrollo_test --tutorias db_tutorias_test
```

El resultado verifica la integración con perfiles ficticios. La correspondencia entre los IDs de roles de PHP-RBAC y los puestos del catálogo institucional requiere contrastarse en una copia autorizada.

### Registros de `DesarrolloLocal` en MySQL local

El 5 de diciembre de 2026 se consultaron los dos esquemas de prueba del servidor local en transacciones de solo lectura. Se encontraron los 16 registros esperados de la carga inicial y se verificaron las relaciones de la cuenta, el puesto, el tutor y el alumno. [Seeder `DesarrolloLocal`](../../app/Database/Seeds/DesarrolloLocal.php)

| Esquema | Filas de la semilla verificadas |
| --- | --- |
| `db_desarrollo_test` | 8. Cuenta `admin@desacad.test` con contraseña almacenada como hash, puesto vigente `Docente de prueba` vinculado a la cuenta, entrada de organigrama, periodo de curso, fases `Apertura`, `Desarrollo` y `Cierre`, y una pregunta de encuesta. |
| `db_tutorias_test` | 8. Periodo escolar, programa, actividad, departamento, tutor vinculado a la cuenta, grupo de primer semestre, alumna ficticia y su asignación al grupo. |

El seeder configura los permisos `SuperUsuario`, `Docente`, `Invitado` y `asesor` en el SQLite de PHP-RBAC. Vincula `SuperUsuario` a `AdministradorLocal` y asigna ese rol al puesto vigente de la cuenta. En `db_desarrollo_test` también se encontró la copia de las cuatro tablas RBAC con 11 filas, incluida la relación entre `AdministradorLocal`, el puesto ficticio y `SuperUsuario`. La copia se carga con `ImportarRbacMysql`.

Si la cuenta ya existe, el seeder vuelve a aplicar su rol y termina antes de insertar los demás registros o actualizar su contraseña. El `.env` local apunta a `Desarrollo` y `tutorias`. Para una carga en los esquemas de prueba se requieren los nombres de prueba en la configuración de la copia.

### SQLite para la suite de pruebas

PHPUnit usa el entorno `testing` y el grupo `tests`, con SQLite en memoria. Las conexiones de aplicación de Actualización Docente y Tutorías también se resuelven a ese grupo durante la suite. Para abrir la aplicación local en el navegador, usa `development` y las conexiones habituales de cada módulo.

La suite pasó en PHP 8.4 y PHP 8.5 con 29 pruebas y 99 aserciones en cada versión.

### Servicio PHP-RBAC y autorización por puesto

El login conserva en sesión el identificador de `usuario_puesto.Id`. Los filtros verifican que ese puesto siga vigente y consultan los permisos con ese identificador. El alta y el cambio de puesto asignan el rol al nuevo registro de `usuario_puesto` según su puesto en el organigrama. [Filtro de sesión](../../app/Filters/SessionFilter.php) · [Alta y cambio de puesto](../../app/Controllers/Actualizacion/Usuario.php)

La prueba directa pasó en PHP 8.4 y PHP 8.5. Con datos ficticios, el servicio abrió el archivo SQLite de la copia y aplicó los permisos de `AdministradorLocal`, Docente e Instructor. La prueba del rol administrativo usó un identificador aislado del rol `root`. Se comprobó que asignar y retirar un rol cambia el permiso del puesto y que vincular y desvincular un permiso modifica el acceso mientras el puesto conserva su rol. [Prueba directa del servicio](../../tests/rbac_servicio.php)

Los dos recorridos HTTP pasaron en PHP 8.5. El administrador accedió a usuarios y periodos, el docente a sus tutorías y el instructor a sus cursos. Los filtros denegaron el acceso administrativo a docentes e instructores. Tras cambiar un puesto de Docente a Empleado, la sesión anterior se invalidó y el nuevo inicio de sesión dejó de conceder acceso a Tutorías. [Prueba HTTP](../../tests/smoke_remediacion.py)

Para repetir la prueba del servicio y la autorización HTTP, ejecuta estos comandos después de cargar los datos ficticios en el laboratorio y arrancar la copia.

```sh
php tests/rbac_servicio.php "$desacad_lab/app"
python3 -B tests/smoke_remediacion.py
```

En una revisión de solo lectura del catálogo local, figuraron los permisos `SuperUsuario`, `Docente`, `Invitado` y `asesor`. De los cinco roles que espera el alta, solo existía el ID `2` (`AdministradorLocal`). Faltaban los IDs `3` (Docente), `4` (Instructor), `5` (Empleado) y `6` (Dirección). El controlador exige que exista el rol correspondiente antes de asignar el puesto. También se observó un puesto con `AdministradorLocal` y `root` simultáneamente. La validación institucional requiere confirmar la correspondencia de puestos y roles, sus permisos y la necesidad de esa asignación raíz.

### Cuentas y roles ficticios para pruebas de RBAC

[`CatalogoRbacPruebas`](../../app/Database/Seeds/CatalogoRbacPruebas.php) agrega los cuatro roles faltantes al SQLite de QA. [`DatosRbacPruebas`](../../app/Database/Seeds/DatosRbacPruebas.php) ejecuta esa semilla y prepara siete cuentas con puestos vigentes, dos cursos con su instructor y dos grupos con su tutor y alumna. Se pueden repetir las semillas para completar la carga sin duplicar registros. Los perfiles usan la contraseña `DESACAD_LOCAL_PASSWORD` del `.env` de la copia.

| Cuentas con dominio `@desacad.test` | Rol | Permiso de prueba |
| --- | --- | --- |
| `qa-rbac-admin` | `AdministradorLocal` (2) | `SuperUsuario` |
| `qa-rbac-docente-a` y `qa-rbac-docente-b` | `Docente QA` (3) | `Docente` |
| `qa-rbac-instructor-a` y `qa-rbac-instructor-b` | `Instructor QA` (4) | `Invitado` |
| `qa-rbac-empleado` | `Empleado QA` (5) | Inicio de sesión |
| `qa-rbac-direccion` | `Dirección QA` (6) | Inicio de sesión |

Para armar una copia nueva, instala las dependencias y carga primero la estructura de los dos esquemas MySQL. Para un laboratorio limpio, ejecuta desde la raíz del proyecto con una cuenta local que pueda crear los esquemas. El archivo `app/Database/schema.mysql.sql` es un insumo local ignorado por Git.

```sh
sed -E \
  -e 's/^(CREATE DATABASE IF NOT EXISTS|USE) Desarrollo\b/\1 db_desarrollo_test/' \
  -e 's/^(CREATE DATABASE IF NOT EXISTS|USE) tutorias\b/\1 db_tutorias_test/' \
  -e 's/REFERENCES Desarrollo\./REFERENCES db_desarrollo_test./g' \
  app/Database/schema.mysql.sql | mysql --user=root --password
```

La cuenta MySQL que usará la aplicación debe tener permisos sobre ambos esquemas. La migración de CodeIgniter completa la estructura que usan las pruebas y las semillas agregan los registros.

`db_tutorias_test.tutor.Id_Usuario` debe referenciar `db_desarrollo_test.usuario.Id`. Al crear los esquemas, ajusta esa referencia en una copia del SQL. En el MySQL local se encontró que la tabla de prueba apuntaba a `Desarrollo.usuario`. Se verificó que el tutor existente tuviera su usuario en `db_desarrollo_test`, se creó la nueva clave foránea y se retiró la anterior.

```sh
qa_app="$PWD/writable/local/rbac-pruebas"
mkdir -p "$PWD/writable/local"
mkdir "$qa_app"
cp -R app public storage vendor spark "$qa_app/"
mkdir -p "$qa_app/writable"/{cache,debugbar,logs,session,uploads}
qa_env=.env.example
if [ -f .env ]; then qa_env=.env; fi
(umask 077; cp "$qa_env" "$qa_app/.env")
```

Configura estos valores en el `.env` de la copia, junto con las credenciales MySQL locales y una `DESACAD_LOCAL_PASSWORD` de al menos 12 caracteres. El preparador apunta PHP-RBAC al archivo `writable/rbac-pruebas.sqlite3` de la copia. El archivo se inicializa con la estructura y el rol raíz de la librería, sin asignar ese rol a cuentas ficticias.

```dotenv
CI_ENVIRONMENT = development
app.baseURL = 'http://127.0.0.1:8085/'
database.default.database = db_desarrollo_test
database.tutorias.database = db_tutorias_test
```

```sh
php tests/preparar_sqlite_rbac_pruebas.php "$qa_app"
(
  cd "$qa_app"
  php spark migrate
  php spark db:seed DesarrolloLocal
  php spark db:seed DatosRbacPruebas
  php spark serve --host 127.0.0.1 --port 8085
)
```

Con el servidor de la copia activo, ejecuta la verificación desde otra terminal abierta en la raíz del repositorio. Si elegiste otra contraseña para QA, configura `DESACAD_LOCAL_PASSWORD` en esa terminal con el valor de la copia.

```sh
DESACAD_TEST_PORT=8085 python3 -B tests/smoke_rbac_pruebas.py
DESACAD_TEST_PORT=8085 python3 -B tests/smoke_local.py --qa
```

El segundo recorrido crea y consulta un curso con la cuenta administrativa y registra una tutoría y su asistencia con `qa-rbac-docente-a@desacad.test`. También genera un PDF de cada módulo.

El 5 de diciembre de 2026, los dos recorridos pasaron en dos instalaciones limpias independientes con MySQL 8.4.13, una con PHP 8.4.28 y otra con PHP 8.5.4. Cada instalación partió con las tablas MySQL vacías y un SQLite recién inicializado. Se verificaron siete cuentas con su rol y permiso esperado, dos cursos, dos grupos y dos alumnas asignadas. La segunda carga conservó esos recuentos. El catálogo SQLite registró seis roles y cinco permisos, incluyendo el nodo raíz sin asignación a ninguna cuenta. Empleado y Dirección iniciaron sesión con acceso restringido. Sus permisos institucionales siguen pendientes de definición.

PHPUnit pasó con 29 pruebas y 99 aserciones en cada versión de PHP. También pasó el recorrido original `smoke_local.py` sin `--qa` en una copia con `DesarrolloLocal`.

### Exportar el catálogo de PHP-RBAC a MySQL

Para repetir la exportación manual en un laboratorio, usa `CI_ENVIRONMENT = development` y configura la conexión `database.default` de la copia para `db_desarrollo_test`. Ejecuta la migración y el seeder desde la raíz de esa copia.

```sh
php spark migrate -n 'App\RbacIntegration'
php spark db:seed ImportarRbacMysql
```

La migración crea las cuatro tablas de PHP-RBAC en `db_desarrollo_test`. El seeder lee el SQLite activo y preserva IDs, jerarquías, permisos, asignaciones y fechas. Comprueba que cada `UserID` corresponda a un `usuario_puesto.Id` en el destino. Al usar una copia distinta de la base, comprueba que esos IDs representen los mismos puestos antes de exportar.

| Tabla MySQL | Filas copiadas y verificadas |
| --- | ---: |
| `phprbac_permissions` | 5 |
| `phprbac_roles` | 2 |
| `phprbac_rolepermissions` | 2 |
| `phprbac_userroles` | 2 |

Se compararon los cuatro conjuntos de filas con el origen. En el laboratorio, una segunda ejecución insertó cero filas y un conflicto provocó la reversión de la transacción. El catálogo de prueba queda en MySQL y la aplicación consulta permisos en el SQLite activo de PHP-RBAC.

## Verificaciones pendientes en el entorno institucional

- Aplicar la migración sobre una copia del esquema real y revisar duplicados históricos, asignaciones vigentes y acceso a evidencias trasladadas.
- Verificar la matriz institucional de roles, el mínimo de asistencia y los periodos solapados con el área responsable. La suite comprueba las decisiones anotadas en la bitácora.
- Verificar la compensación al perder PHP-RBAC durante el alta, la rotación de credenciales antiguas y la presentación de los PDF con las fuentes institucionales.

[Aplicación en un entorno existente](../remediacion/aplicacion-en-un-entorno-existente.md)
