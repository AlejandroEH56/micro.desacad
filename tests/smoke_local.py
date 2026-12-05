"""Prueba HTTP con los datos ficticios de la semilla DesarrolloLocal."""

import argparse
import os
import re
from datetime import date, timedelta
from html.parser import HTMLParser
from http.cookiejar import CookieJar
from pathlib import Path
from urllib.error import HTTPError
from urllib.parse import urlencode, urljoin, urlsplit
from urllib.request import HTTPCookieProcessor, HTTPRedirectHandler, build_opener
from uuid import uuid4


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Page(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.html = html
        self.form_action = None
        self.inputs = {}
        self.options = {}
        self.links = []
        self.select = None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == "form" and self.form_action is None:
            self.form_action = attrs.get("action", "")
        if tag == "input" and "name" in attrs:
            self.inputs[attrs["name"]] = attrs.get("value", "")
        if tag == "select":
            self.select = attrs.get("name")
        if tag == "option" and self.select and attrs.get("value"):
            self.options.setdefault(self.select, []).append(attrs["value"])
        if tag == "a" and "href" in attrs:
            self.links.append(urlsplit(attrs["href"]).path)

    def handle_endtag(self, tag):
        if tag == "select":
            self.select = None

    def require_text(self, text):
        if text not in self.html:
            raise AssertionError(f"Texto esperado en la página: {text}")


class LocalApp:
    def __init__(self, host="127.0.0.1"):
        port = int(os.environ.get("DESACAD_TEST_PORT", "8080"))
        self.base_url = f"http://{host}:{port}/"
        self.client = build_opener(NoRedirect(), HTTPCookieProcessor(CookieJar()))

    def request(self, path, data=None):
        try:
            response = self.client.open(urljoin(self.base_url, path), data=data, timeout=15)
        except HTTPError as error:
            response = error

        with response:
            return response.code, response.headers, response.read().decode("utf-8")

    def get(self, path):
        status, _, html = self.request(path)
        if status != 200:
            raise AssertionError(f"GET {path}: se esperaba 200 y se recibió {status}")
        return Page(html)

    def get_pdf(self, path):
        try:
            with self.client.open(urljoin(self.base_url, path), timeout=30) as response:
                document = response.read()
                if (
                    response.headers.get_content_type() != "application/pdf"
                    or not document.startswith(b"%PDF-")
                    or not document.rstrip().endswith(b"%%EOF")
                ):
                    raise AssertionError(f"GET {path}: no devolvió un PDF")
        except HTTPError as error:
            raise AssertionError(f"GET {path}: HTTP {error.code}") from error

    def submit(self, path, form, fields, destination):
        fields["csrf_test_name"] = form.inputs["csrf_test_name"]
        status, headers, _ = self.request(path, urlencode(fields).encode())
        location = urljoin(self.base_url, headers.get("Location", ""))
        if status not in (302, 303) or location != urljoin(self.base_url, destination):
            raise AssertionError(f"POST {path}: HTTP {status}, destino {location!r}")


def local_password():
    password = os.environ.get("DESACAD_LOCAL_PASSWORD")
    if password:
        return password

    config = Path(__file__).resolve().parents[1] / ".env"
    for line in config.read_text().splitlines():
        key, separator, value = line.partition("=")
        if separator and key.strip() == "DESACAD_LOCAL_PASSWORD":
            return value.strip().strip("\"'")
    raise AssertionError("Falta DESACAD_LOCAL_PASSWORD en .env")


def check_login(app, email="admin@desacad.test"):
    login = app.get("/")
    login.require_text("Inicio de Sesión")
    if login.form_action is None or urljoin(app.base_url, login.form_action) != app.base_url:
        raise AssertionError(f"El formulario de {app.base_url} apunta a {login.form_action!r}")

    app.submit(login.form_action, login, {
        "user": email,
        "password": local_password(),
    }, "/menu_principal")
    app.get("/menu_principal").require_text("Menú Principal")
    print(f"Inicio de sesión y menú principal en {app.base_url} OK")


def check_user_account(app):
    users = app.get("/da/rol/usuario/mostrar")
    admin_row = next(
        row for row in re.findall(r"<tr>.*?</tr>", users.html, re.S)
        if "admin@desacad.test" in row
    )
    detail = next(
        path for path in Page(admin_row).links
        if re.fullmatch(r"/da/rol/usuario/mostrar/\d+", path)
    )
    profile = app.get(detail)
    profile.require_text("admin@desacad.test")
    user_id = detail.rsplit("/", 1)[1]
    profile_form = app.get(f"/da/rol/usuario/cuenta/{user_id}")
    account_form = app.get(f"/da/rol/usuario/update/{user_id}")
    assert profile_form.inputs["Id"] == account_form.inputs["Id"] == user_id
    assert app.request("/da/rol/usuario/mostrar/0")[0] == 404
    print("Ficha, formularios y usuario inexistente: OK")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--qa", action="store_true", help="Usa el docente y grupo de DatosRbacPruebas para Tutorías.")
    args = parser.parse_args()

    app = LocalApp()
    status, headers, _ = app.request("/da/rol/usuario/mostrar")
    assert status in (302, 303) and urljoin(app.base_url, headers["Location"]) == app.base_url
    check_login(app)
    check_login(LocalApp("localhost"))
    check_user_account(app)

    create_course = "/da/rol/curso/crear"
    course_list = "/da/rol/curso/mostrar"
    course_form = app.get(create_course)
    tag = uuid4().hex[:8]
    course_name = f"Curso de prueba {tag}"
    requirements = f"Equipo de prueba {tag}"
    today = date.today()
    tomorrow = today + timedelta(days=1)
    app.submit(create_course, course_form, {
        "Id_Periodo": course_form.options["Id_Periodo"][0],
        "Capacidad": "20",
        "Nombre": course_name,
        "Inicia": today.isoformat(),
        "Termina": tomorrow.isoformat(),
        "Objetivo": "Comprobar el alta de un curso",
        "Lugar": "Aula de prueba",
        "Requerimiento": requirements,
        "Perfil": "Personal docente",
        "Duracion": "2",
        "Horario": "09:00 a 11:00",
        "Clave": f"LOCAL-{tag}",
        "Folio": "",
    }, course_list)
    courses = app.get(course_list)
    courses.require_text(course_name)
    row = next(row for row in re.findall(r"<tr>.*?</tr>", courses.html, re.S) if course_name in row)
    detail = next(path for path in Page(row).links if path.startswith(course_list + "/"))
    app.get(detail).require_text(requirements)
    course_id = detail.rsplit("/", 1)[1]
    app.get_pdf(f"/da/rol/curso/lista/{course_id}")
    print("Creación, consulta y PDF de un curso: OK")

    tutoring_app = app
    group_name = "Grupo de prueba"
    student_number = "000000001"
    if args.qa:
        tutoring_app = LocalApp()
        check_login(tutoring_app, "qa-rbac-docente-a@desacad.test")
        group_name = "Grupo RBAC QA A"
        student_number = "RBACQA00A"

    dashboard = tutoring_app.get("/ta/rol/tutorado/inicio")
    groups = next(path for path in dashboard.links if re.fullmatch(r"/ta/rol/tutorado/tutor/grupos/\d+", path))
    group_list = tutoring_app.get(groups)
    group_list.require_text(group_name)
    group_menu = next(path for path in group_list.links if "/grupos/menu/" in path)
    group_id = group_menu.rsplit("/", 1)[1]
    create_tutoring = f"/ta/rol/tutorado/tutoria/{group_id}"
    tutoring_list = f"/ta/rol/tutorado/tutorias/{group_id}"
    prefix = "/ta/rol/tutorado/tutoria/asistencia/"
    before = set(tutoring_app.get(tutoring_list).links)
    tutoring_form = tutoring_app.get(create_tutoring)
    tutoring_app.submit(create_tutoring, tutoring_form, {
        "Id_Grupo": group_id,
        "Id_Actividades": tutoring_form.options["Id_Actividades"][0],
        "Horas": "2",
        "Fecha": today.isoformat(),
    }, tutoring_list)
    tutoring = tutoring_app.get(tutoring_list)
    tutoring.require_text("Tutoria creada exitosmente.")
    attendance = next(path for path in tutoring.links if path.startswith(prefix) and path not in before)
    attendance_form = tutoring_app.get(attendance)
    pupil = next(name for name in attendance_form.inputs if name.startswith("alumnos["))
    tutoring_app.submit(attendance, attendance_form, {
        "Id_Tutoria": attendance_form.inputs["Id_Tutoria"],
        "Fecha": today.isoformat(),
        pupil: attendance_form.inputs[pupil],
    }, attendance)
    saved = tutoring_app.get(attendance)
    saved.require_text("Asistencia del grupo guardada correctamente.")
    saved.require_text(student_number)
    tutoring_app.get_pdf(f"/ta/rol/tutorado/tutorados/Informe/{group_id}")
    print("Creación de tutoría, asistencia y PDF: OK")


if __name__ == "__main__":
    main()
