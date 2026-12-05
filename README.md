# Micro desacad

Aplicación del TecNM Huatusco para Actualización Docente (`/da`) y Tutorías Académicas (`/ta`).

## 1. Instalar PHP y dependencias

El proyecto usa CodeIgniter 4.7.6 y Dompdf 3.1.6. El entorno local admite PHP 8.4 y PHP 8.5 con `mysqli`, `pdo_sqlite`, `dom`, `gd`, `intl` y `mbstring`. PHPUnit también usa `sqlite3`.

Si tienes una instalación de PHP 8.4 aislada en `writable/local/bin`, antepón ese directorio a `PATH` desde la raíz del proyecto en cada terminal nueva.

```sh
export PATH="$PWD/writable/local/bin:$PATH"
```

```sh
php -v
php --ri mysqli
composer install
composer check-platform-reqs
```

En este checkout, `writable/local/bin/php85` carga las extensiones locales de PHP 8.5. Puedes comprobar ese entorno desde la raíz del proyecto.

```sh
./writable/local/bin/php85 -v
./writable/local/bin/php85 "$(command -v composer)" check-platform-reqs
```

## 2. Crear las bases de desarrollo

Coloca una copia local del esquema en `app/Database/schema.mysql.sql`. Git ignora ese archivo. Impórtalo en una instancia MySQL 8.4 local con una cuenta que pueda crear bases y tablas.

```sh
mysql --user=root --password < app/Database/schema.mysql.sql
cp .env.example .env
```

El esquema reconstruido crea las bases `Desarrollo` y `tutorias` por defecto. Las consultas entre módulos usan los nombres configurados en `.env` y requieren que los dos esquemas estén en la misma instancia MySQL. Si creas un laboratorio con otros nombres, usa esos nombres también en las referencias entre esquemas del SQL. Los tipos e índices se infirieron del código. Los datos históricos requieren un respaldo.

En `.env`, configura ambos grupos de conexión con una cuenta MySQL local que tenga permisos de lectura y escritura sobre esas bases. Si usas un socket Unix, coloca su ruta absoluta en ambos campos `hostname`. Elige una contraseña de al menos 12 caracteres para `DESACAD_LOCAL_PASSWORD` y carga los datos ficticios.

```sh
php spark db:seed DesarrolloLocal
```

La semilla crea la cuenta de desarrollo `admin@desacad.test`, su rol en el almacén SQLite de PHP-RBAC y un grupo de prueba con un alumno. Ejecuta la semilla nuevamente si reinstalas el almacén de permisos.

## 3. Arrancar y probar

```sh
php spark serve --host 127.0.0.1 --port 8080 --php "$(command -v php)"
```

Abre [el servidor local](http://127.0.0.1:8080/). Con el servidor activo, ejecuta la prueba de integración desde otra terminal.

```sh
python3 tests/smoke_local.py
```

La prueba comprueba el inicio de sesión, los permisos administrativos, la ficha de usuario, la creación de cursos y tutorías, la asistencia y los PDF de ambos módulos. Cada ejecución agrega un curso y una tutoría de prueba. Para ejecutar también las cinco pruebas de la plantilla, usa PHPUnit 9.6 con `phpunit --no-coverage`.

[Pruebas de RBAC con los esquemas de prueba](docs/pruebas/resultados-y-cobertura.md#validación-de-rbac-con-esquemas-de-prueba)

## 4. Consultar y publicar la documentación

El sitio presenta el [índice de `docs/`](docs/README.md) y los documentos Markdown enlazados en él. La navegación se actualiza al editar ese índice. Los enlaces al código y a las pruebas abren la rama `develop` en GitHub.

Para previsualizarlo desde la raíz del repositorio, ejecuta:

```sh
python3 -m http.server 8082 --bind 127.0.0.1 --directory docs
```

Abre [la documentación local](http://127.0.0.1:8082/). El sitio estático funciona con JavaScript y usa una copia local de [markdown-it 15.0.3](https://github.com/markdown-it/markdown-it/tree/15.0.3), distribuida con su [licencia MIT](docs/assets/markdown-it/LICENSE).

Para publicarlo, revisa primero los documentos de diagnóstico y remediación. La publicación estándar de GitHub Pages deja el contenido disponible públicamente.

1. Sube los archivos del sitio a `develop`.
2. En el repositorio de GitHub, abre **Settings → Pages**.
3. Elige **Deploy from a branch**, selecciona `develop` y la carpeta `/docs`, y guarda.
4. Abre la URL que GitHub muestre en **Settings → Pages** cuando termine el despliegue.

Para esta configuración no hace falta un flujo adicional de GitHub Actions. [Guía de configuración de GitHub Pages](https://docs.github.com/en/pages/getting-started-with-github-pages/configuring-a-publishing-source-for-your-github-pages-site)
