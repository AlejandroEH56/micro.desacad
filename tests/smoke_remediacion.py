"""Recorrido HTTP de remediación sobre MySQL y PHP-RBAC ficticios."""

import base64
import re
from datetime import date, timedelta
from urllib.error import HTTPError
from urllib.parse import urlencode, urljoin, urlsplit
from urllib.request import Request
from uuid import uuid4

from smoke_local import LocalApp, Page, local_password

PNG = base64.b64decode(
    "iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII="
)


def sign_in(email):
    app = LocalApp()
    form = app.get("/")
    app.submit("/", form, {"user": email, "password": local_password()}, "/menu_principal")
    return app


def reply(app, path, data=None):
    return app.request(path, data)[0]


def upload(app, path, form_page, fields, filename, contents, mime):
    form = app.get(form_page)
    boundary = uuid4().hex
    parts = []
    for field, value in {**fields, "csrf_test_name": form.inputs["csrf_test_name"]}.items():
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"\r\n\r\n{value}\r\n'.encode())
    parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="Imagen"; filename="{filename}"\r\nContent-Type: {mime}\r\n\r\n'.encode())
    parts.extend([contents, f"\r\n--{boundary}--\r\n".encode()])
    request = Request(urljoin(app.base_url, path), data=b"".join(parts), headers={
        "Content-Type": f"multipart/form-data; boundary={boundary}",
    })
    try:
        response = app.client.open(request, timeout=15)
    except HTTPError as error:
        response = error
    with response:
        assert response.code in (302, 303), response.code
        return urlsplit(response.headers["Location"]).path


def check_role_permissions(admin, teacher, instructor):
    admin.get("/da/rol/usuario/mostrar").require_text("Usuarios")
    admin.get("/ta/rol/periodos/agregar").require_text("Crear un nuevo periodo")

    for app, path in (
        (teacher, "/da/rol/usuario/mostrar"),
        (teacher, "/ta/rol/periodos/agregar"),
        (instructor, "/da/rol/usuario/mostrar"),
        (instructor, "/ta/rol/tutorado/inicio"),
    ):
        status, headers, _ = app.request(path)
        assert status in (302, 303) and urlsplit(headers["Location"]).path == "/menu_principal"

    print("RBAC: permisos administrativos, separación entre módulos y denegación por rol.")


def check_tutoring(admin, teacher_a, teacher_b, teacher_without_group):
    group_a = "/ta/rol/tutorado/tutor/grupos/menu/601/701"
    group_b = "/ta/rol/tutorado/tutor/grupos/menu/602/702"
    assert reply(LocalApp(), group_a) in (302, 303)
    admin.get(group_a).require_text("QA0000801")
    teacher_a.get(group_a).require_text("QA0000801")
    teacher_b.get(group_b).require_text("QA0000802")
    assert reply(teacher_a, group_b) == reply(teacher_b, group_a) == 404
    teacher_without_group.get("/ta/rol/tutorado/inicio").require_text("Menu Principal")
    students = teacher_a.get("/ta/rol/alumnos")
    students.require_text("QA0000801")
    assert "QA0000802" not in students.html
    assert "Agregar Alumno" not in students.html

    attendance = "/ta/rol/tutorado/tutoria/asistencia/1001"
    form = teacher_a.get(attendance)
    form.require_text("Ana &quot;Sol&quot; &amp; Paz")
    teacher_a.submit(attendance, form, {
        "Id_Tutoria": "1001", "alumnos[0]": "901", "Fecha": date.today().isoformat(),
    }, attendance)
    teacher_a.get(attendance).require_text("Asistencia del grupo guardada")
    credit = "/ta/rol/tutorado/tutoria/acreditar/701"
    teacher_a.submit(credit, teacher_a.get(credit), {
        "alumnos[0]": "901", "Fecha": date.today().isoformat(),
    }, credit)
    teacher_a.get(credit).require_text("Acreditacion guardada")
    teacher_a.get_pdf("/ta/rol/tutorado/tutorados/Seguimiento/1201")
    assert reply(teacher_b, "/ta/rol/tutorado/tutorados/Seguimiento/1201") == 404
    print("Tutorías: asignación, directorio, nombres, asistencia, acreditación y PDF autorizados.")


def check_instructors(instructor_a, instructor_b):
    own = "/da/rol/curso/actividad/401"
    other = "/da/rol/curso/actividad/402"
    instructor_a.get("/da/rol/curso/imparte/203").require_text("QA DA-A")
    instructor_b.get("/da/rol/curso/imparte/204").require_text("QA DA-B")
    assert "/da/rol/curso/sesion/401" in instructor_a.get(own).links
    assert "/da/rol/curso/sesion/402" in instructor_b.get(other).links
    assert reply(instructor_a, other) == reply(instructor_b, own) == 404

    session = "/da/rol/curso/sesion/401"
    fields = dict.fromkeys(["Tema", "Contenido", "Objetivo", "Tecnicas", "Actividades", "Evaluacion", "Materiales"], "Planeación QA")
    form = instructor_a.get(session)
    fields.update({"Id_Curso": "401", "Duracion": "2", "csrf_test_name": form.inputs["csrf_test_name"]})
    status, headers, _ = instructor_a.request(session, urlencode(fields).encode())
    assert status in (302, 303), status
    plan = urlsplit(headers["Location"]).path
    assert re.fullmatch(r"/da/rol/curso/plan/\d+/401", plan), plan
    assert reply(instructor_b, plan) == 404

    phase_fields = {}
    for suffix in ("", "2", "3"):
        for field in ("Temas", "Objetivos", "Tecnicas", "Actividades", "Evaluacion", "Materiales"):
            phase_fields[field + suffix] = f"Fase QA {suffix}"
        phase_fields["Duracion" + suffix] = "1"
    instructor_a.submit(plan, instructor_a.get(plan), phase_fields, own)
    instructor_a.get_pdf("/da/rol/curso/plan/imp/401")

    report = "/da/rol/curso/reporte/401"
    report_fields = dict.fromkeys([
        "Objetivos", "Comentarios_Obj", "Expectativas", "Comentarios_Exp", "Dinamica", "Areas",
        "Practicas", "Contingencia", "Accion", "Ajustes", "Evaluaciones", "Resultado",
    ], "Reporte ficticio QA")
    report_fields.update({"Id_Curso": "401", "Porcentaje_Obj": "100", "Porcentaje_Exp": "99"})
    instructor_a.submit(report, instructor_a.get(report), report_fields, "/da/rol/curso/imparte/203")
    instructor_a.get_pdf("/da/rol/curso/final/401")
    print("Instructores: asignación, sesión, tres fases, reporte y PDFs autorizados.")


def check_evidence(instructor_a, instructor_b):
    def upload_evidence(name, contents, mime):
        return upload(instructor_a, "/da/rol/curso/img/guardar", "/da/rol/curso/img/401", {"Id_Curso": 401}, name, contents, mime)

    assert upload_evidence("notas.txt", b"Notas de prueba", "text/plain") == "/da/rol/curso/img/401"
    assert upload_evidence("evidencia.png", PNG + b" " * (101 * 1024), "image/png") == "/da/rol/curso/img/401"
    assert upload_evidence("evidencia.png", PNG, "image/png") == "/da/rol/curso/img/ver/401"
    path = "/da/rol/curso/img/ver/401"
    gallery = instructor_a.get(path)
    image = next(link for link in gallery.links if link.startswith("/da/rol/curso/img/archivo/401/"))
    with instructor_a.client.open(urljoin(instructor_a.base_url, image), timeout=15) as response:
        assert response.headers.get_content_type() == "image/png"
        assert response.headers["Cache-Control"] == "private, no-store"
        assert response.read() == PNG
    assert reply(instructor_b, image) == 404
    assert reply(instructor_a, "/evidencias/imagen1_1.jpg") == 404

    remove = f"/da/rol/curso/img/eliminar/{image.split('/')[-1]}/401"
    assert reply(instructor_a, remove) == 404
    instructor_a.submit(remove, gallery, {}, path)
    assert reply(instructor_a, image) == 404
    print("Evidencias: tipo y tamaño, almacenamiento privado, descarga y borrado POST.")


def check_survey(teacher_a, teacher_b):
    view = "/da/rol/curso/encuesta/ver/501"
    save = "/da/rol/curso/encuesta/guardar/501"
    mine = "/da/rol/curso/concluido/201"
    form = teacher_a.get(view)
    form.require_text("Pregunta QA")
    assert reply(teacher_b, view) == 404
    answers = {key: "5" for key in form.inputs if re.fullmatch(r"p\d+", key)}
    teacher_a.submit(save, form, answers, mine)
    teacher_a.submit(save, teacher_a.get(mine), answers, mine)
    teacher_a.get(mine).require_text("QA Encuesta-A")
    print("Encuesta: titularidad, escala del formulario, guardado y reintento.")


def check_logos(admin):
    logos = "/da/rol/curso/logos"
    write = "/da/rol/curso/logo/actualizar/1"
    assert upload(admin, write, logos, {}, "notas.txt", b"Logo de prueba", "text/plain") == logos
    assert upload(admin, write, logos, {}, "logo.png", PNG, "image/png") == logos
    admin.get(logos).require_text("Logo actualizado.")
    with admin.client.open(urljoin(admin.base_url, "/logos/logo1.png"), timeout=15) as response:
        assert response.headers.get_content_type() == "image/png"
        assert response.read().startswith(b"\x89PNG\r\n\x1a\n")
    print("Logos: validación de archivo y guardado PNG.")


def check_catalogs(admin):
    today = date.today().isoformat()
    tomorrow = (date.today() + timedelta(days=1)).isoformat()
    name = "Periodo textual QA " + uuid4().hex[:5]
    index = "/ta/rol/periodos"
    create = index + "/agregar"
    admin.submit(create, admin.get(create), {"Nombre": name, "Inicia": tomorrow, "Termina": today}, create)
    admin.get(create).require_text("La fecha final")
    admin.submit(create, admin.get(create), {"Nombre": name, "Inicia": today, "Termina": tomorrow}, index)
    row = next(row for row in re.findall(r"<tr>.*?</tr>", admin.get(index).html, re.S) if name in row)
    edit = next(link for link in Page(row).links if "/periodos/actualizar/" in link)
    period = edit.rsplit("/", 1)[1]
    admin.submit(index + "/update", admin.get(edit), {
        "Id": period, "Nombre": name + " actualizado", "Inicia": today, "Termina": tomorrow,
    }, index)
    admin.get(index).require_text(name + " actualizado")

    group = "/ta/rol/tutorado/add/grupo"
    payload = {"Id_Periodo": period, "Id_Tutor": "601", "Id_Programa": "1", "Nombre": "Grupo QA", "Fecha": today}
    admin.submit(group, admin.get(group), {**payload, "Semestre": "10"}, group)
    admin.get(group).require_text("Semestre")
    admin.submit(group, admin.get(group), {**payload, "Semestre": "3"}, group)
    admin.get(group).require_text("Grupo creado")
    print("Catálogos: fechas y nombres de periodo, y semestre del grupo.")


def check_enrollment(admin, teacher_a):
    programs = "/da/rol/curso/visualizar/201"
    card = "/da/rol/curso/datos/401/201"
    own_enrollment = "/da/rol/curso/ins/401/201"
    teacher_a.get(programs).require_text("QA DA-A")
    assert reply(teacher_a, own_enrollment) == 404
    teacher_a.submit(own_enrollment, teacher_a.get(card), {}, programs)
    assert "QA DA-A" not in teacher_a.get(programs).html

    participants = "/da/rol/curso/participantes/402"
    admin.submit("/da/rol/curso/agregar", admin.get(participants), {"Id_Curso": "402", "Id_Usuario": "201"}, participants)
    enrollment_page = admin.get(participants)
    remove = re.search(r'action="[^"]*(/da/rol/curso/deleteins/402/\d+)"', enrollment_page.html)[1]
    assert reply(admin, remove) == 404
    assert reply(admin, remove, b"") == 403
    assert remove in admin.get(participants).html
    admin.submit(remove, enrollment_page, {}, participants)
    admin.get(participants).require_text("Inscripción retirada.")
    assert remove not in admin.get(participants).html

    credits = "/da/rol/curso/acreditar/401"
    participants_401 = "/da/rol/curso/participantes/401"
    enrollment = re.search(r'action="[^"]*/da/rol/curso/deleteins/401/(\d+)"', admin.get(participants_401).html)[1]
    admin.submit("/da/rol/curso/concluir/401", admin.get(participants_401), {}, credits)
    admin.submit(credits, admin.get(credits), {"usuarios[0]": enrollment}, participants_401)
    admin.get_pdf("/da/rol/curso/constancias/401")
    print("Cursos: inscripción docente y administrativa, baja POST con CSRF, conclusión y constancia.")


def check_account(admin, teacher_base_url):
    email = f"qa-nueva-{uuid4().hex[:6]}@desacad.test"
    create = "/da/rol/usuario/crear"
    admin.submit(create, admin.get(create), {
        "Nombre": "Persona", "Primer_Apellido": "Prueba", "Segundo_Apellido": "Ficticia", "Curp": "QACC000101HZZZZZ00",
        "Rfc": "QACC000101000", "Sexo": "H", "Email": email, "Id_Organigrama": "28", "Nivel": "Licenciatura",
        "Carrera": "Carrera QA", "Nombre_C": "Título QA", "Siglas": "LIC", "Password": local_password(),
        "pass_confirm": local_password(),
    }, create)
    admin.get(create).require_text("Usuario creado.")
    row = next(row for row in re.findall(r"<tr>.*?</tr>", admin.get("/da/rol/usuario/mostrar").html, re.S) if email in row)
    user_id = next(path.rsplit("/", 1)[1] for path in Page(row).links if "/usuario/mostrar/" in path)
    grade = f"/da/rol/usuario/agregar/grado/{user_id}"
    admin.submit(grade, admin.get(grade), {
        "Nivel": "Maestria", "Carrera": "Carrera QA", "Nombre_C": "Título de maestría QA", "Siglas": "M",
    }, grade)
    admin.get(grade).require_text("Grado registrado.")

    new_teacher = sign_in(email)
    new_teacher.get(teacher_base_url)
    account = f"/da/rol/usuario/update/{user_id}"
    admin.submit("/da/rol/usuario/actualizar/cuenta", admin.get(account), {
        "Id": user_id, "Id_Organigrama": "3",
    }, account)
    admin.get(account).require_text("Puesto actualizado.")
    status, headers, _ = new_teacher.request(teacher_base_url)
    assert status in (302, 303) and urlsplit(headers["Location"]).path == "/"

    employee = sign_in(email)
    status, headers, _ = employee.request(teacher_base_url)
    assert status in (302, 303) and urlsplit(headers["Location"]).path == "/menu_principal"
    print("Cuentas: alta con rol, grado, cambio de puesto, revocación de sesión previa y permisos del nuevo puesto.")


def main():
    admin = sign_in("admin@desacad.test")
    teacher_a = sign_in("qa-tutora-a@desacad.test")
    teacher_b = sign_in("qa-tutor-b@desacad.test")
    instructor_a = sign_in("qa-instructora-a@desacad.test")
    instructor_b = sign_in("qa-instructor-b@desacad.test")
    teacher_without_group = sign_in("qa-docente-sin-tutor@desacad.test")

    check_role_permissions(admin, teacher_a, instructor_a)
    check_tutoring(admin, teacher_a, teacher_b, teacher_without_group)
    check_instructors(instructor_a, instructor_b)
    check_evidence(instructor_a, instructor_b)
    check_survey(teacher_a, teacher_b)
    check_account(admin, "/ta/rol/tutorado/inicio")
    check_catalogs(admin)
    check_enrollment(admin, teacher_a)
    check_logos(admin)
    assert reply(LocalApp(), "/test.php") == 404
    print("Diagnóstico retirado y recorridos HTTP de remediación completos.")


if __name__ == "__main__":
    main()
