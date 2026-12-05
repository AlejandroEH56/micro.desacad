"""Verifica las cuentas y los permisos que genera DatosRbacPruebas."""

import re
from urllib.parse import urlsplit

from smoke_remediacion import sign_in


def require_denied(app, path):
    status, headers, _ = app.request(path)
    assert status in (302, 303) and urlsplit(headers["Location"]).path == "/menu_principal", (path, status)


def fixture_link(page, pattern):
    return next(link for link in page.links if re.fullmatch(pattern, link))


def main():
    profiles = ("admin", "docente-a", "docente-b", "instructor-a", "instructor-b", "empleado", "direccion")
    apps = {profile: sign_in(f"qa-rbac-{profile}@desacad.test") for profile in profiles}
    users_path = "/da/rol/usuario/mostrar"
    periods_path = "/ta/rol/periodos/agregar"
    tutoring_path = "/ta/rol/tutorado/inicio"
    apps["admin"].get(users_path).require_text("qa-rbac-direccion@desacad.test")
    apps["admin"].get(periods_path).require_text("Crear un nuevo periodo")

    for profile in profiles[1:]:
        require_denied(apps[profile], users_path)
        require_denied(apps[profile], periods_path)

    for profile in ("instructor-a", "instructor-b", "empleado", "direccion"):
        require_denied(apps[profile], tutoring_path)

    for letter in ("a", "b"):
        teacher = apps[f"docente-{letter}"]
        dashboard = teacher.get(tutoring_path)
        groups = teacher.get(fixture_link(dashboard, r"/ta/rol/tutorado/tutor/grupos/\d+"))
        group = teacher.get(fixture_link(groups, r"/ta/rol/tutorado/tutor/grupos/menu/\d+/\d+"))
        group.require_text(f"RBACQA00{letter.upper()}")

        instructor = apps[f"instructor-{letter}"]
        home = instructor.get("/menu_principal")
        courses = instructor.get(fixture_link(home, r"/da/rol/curso/imparte/\d+"))
        courses.require_text(f"Curso RBAC QA {letter.upper()}")

    print("RBAC QA: siete inicios de sesión, perfiles administrativos, dos grupos y dos cursos verificados.")


if __name__ == "__main__":
    main()
