"""Crea datos ficticios para smoke_remediacion.py en una instancia desechable."""

import argparse
from pathlib import Path
from os import environ
import re
import sqlite3
import subprocess

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("lab", type=Path, help="Directorio temporal que contiene mysql.sock y la copia app/")
parser.add_argument("--desarrollo", default="Desarrollo", help="Esquema MySQL de Actualización Docente")
parser.add_argument("--tutorias", default="tutorias", help="Esquema MySQL de Tutorías")
args = parser.parse_args()
if not all(re.fullmatch(r"[A-Za-z_][A-Za-z0-9_]*", name) for name in (args.desarrollo, args.tutorias)):
    parser.error("Usa nombres de esquema válidos.")

lab = args.lab.resolve()
socket = lab / 'mysql.sock'
if not str(lab).startswith('/tmp/desacad-') or not socket.is_socket():
    parser.error('Prepara un laboratorio desechable en /tmp/desacad-* con mysql.sock.')
mysql = ['mysql', '--no-defaults', f'--socket={socket}', '--user=root', '--batch', '--skip-column-names']

def sql(statement):
    statement = statement.replace("USE Desarrollo;", f"USE `{args.desarrollo}`;").replace("USE tutorias;", f"USE `{args.tutorias}`;")
    result = subprocess.run(mysql, input=statement, text=True, capture_output=True, check=True)
    return result.stdout.strip()

password = environ['DESACAD_LOCAL_PASSWORD']
password_hash = subprocess.check_output(['php', '-r', 'echo password_hash($argv[1], PASSWORD_DEFAULT);', password], text=True)

sql("USE Desarrollo; INSERT INTO organigrama (Id,Nombre,Cargo_H,Cargo_M,Izq,Der) VALUES "
    + ','.join(f"({i},'QA {description}','{description}','{description}',2,3)" for i, description in [(3, 'Empleado'), (4, 'Administrador'), (28, 'Docente'), (35, 'Instructor')])
    + ';')
with sqlite3.connect(lab / 'app/vendor/owasp/phprbac/PhpRbac/database/phprbac.sqlite3') as db:
    for role, title, permission in [(3, 'Docente QA', 'Docente'), (4, 'Instructor QA', 'Invitado'), (5, 'Empleado QA', None), (6, 'Dirección QA', None)]:
        right, = db.execute('SELECT Rght FROM phprbac_roles WHERE ID=1').fetchone()
        db.execute('UPDATE phprbac_roles SET Rght=Rght+2 WHERE ID=1')
        db.execute('INSERT INTO phprbac_roles (ID,Lft,Rght,Title,Description) VALUES (?,?,?,?,?)', (role, right, right + 1, title, title))
        if permission:
            db.execute('INSERT INTO phprbac_rolepermissions (RoleID,PermissionID,AssignmentDate) SELECT ?, ID, 0 FROM phprbac_permissions WHERE Title=?', (role, permission))

    for offset, kind, org, role in [(1, 'tutora-a', 28, 3), (2, 'tutor-b', 28, 3), (3, 'instructora-a', 35, 4), (4, 'instructor-b', 35, 4), (5, 'docente-sin-tutor', 28, 3)]:
        uid, pid = 200 + offset, 300 + offset
        sql(f"""USE Desarrollo;
        INSERT INTO usuario (Id,Nombre,Primer_Apellido,Segundo_Apellido,Curp,Rfc,Email,Sexo,Password)
        VALUES ({uid},'Persona','QA','Número{offset}','QAXX00010{offset}HZZZZZ00','QAXX00010{offset}000','qa-{kind}@desacad.test','H','{password_hash}');
        INSERT INTO usuario_puesto (Id,Id_Usuario,Id_Organigrama,Inicia) VALUES ({pid},{uid},{org},CURRENT_DATE);
        INSERT INTO grado (Id_Usuario,Nivel,Carrera,Nombre,Siglas,Fecha) VALUES ({uid},'Licenciatura','Carrera QA','Título QA','LIC',CURRENT_DATE);""")
        db.execute('INSERT INTO phprbac_userroles (UserID,RoleID,AssignmentDate) VALUES (?,?,0)', (pid, role))

kind = [('DA-A', 1, 0, 0), ('DA-B', 2, 0, 0), ('Encuesta-A', 2, 0, 1), ('Encuesta-B', 2, 0, 1), ('Límite', 1, 0, 0), ('Concurrencia-A', 2, 0, 1), ('Concurrencia-B', 2, 0, 1)]
sql("USE Desarrollo; INSERT INTO curso (Id,Id_Periodo,Capacidad,Nombre,Inicia,Termina,Objetivo,Lugar,Requerimiento,Perfil,Duracion,Horario,Clave,Bloqueado,Concluido) VALUES " +
    ','.join(f"({401+idx},1,{capacity},'QA {label}',CURRENT_DATE+INTERVAL 4 DAY,CURRENT_DATE+INTERVAL 5 DAY,'Objetivo QA','Aula QA','Material QA','Docentes QA','2','09:00 a 13:00','QA-{idx}',{blocked},{done})"
    for idx,(label,capacity,blocked,done) in enumerate(kind)) + ';')
sql("""USE Desarrollo;
INSERT INTO imparte_curso (Id_Curso,Id_Usuario) VALUES (401,203),(402,204);
INSERT INTO inscripcion (Id,Id_Curso,Id_Usuario) VALUES (501,403,201),(502,404,202),(506,406,201),(507,407,202);
INSERT INTO encuesta_preguntas (Id,Seccion,Pregunta) VALUES (501,'Sección QA','Pregunta QA');
USE tutorias;
INSERT INTO tutor (Id,Id_Usuario,Inicia) VALUES (601,201,CURRENT_DATE),(602,202,CURRENT_DATE);
INSERT INTO grupo (Id,Id_Periodo,Id_Tutor,Id_Programa,Nombre,Fecha,Semestre)
 VALUES (701,1,601,1,'Grupo QA A',CURRENT_DATE,2),(702,1,602,1,'Grupo QA B',CURRENT_DATE,3);
INSERT INTO alumno (Id,Nombre,Primer_Apellido,Segundo_Apellido,Curp,Nc,Sexo) VALUES
 (801,'Ana "Sol" & Paz','QA','A','QAAA000101MZZZZZ00','QA0000801','M'),
 (802,'Alumno B','QA','B','QABB000101HZZZZZ00','QA0000802','H');
INSERT INTO tutorado (Id,Id_Alumno,Id_Grupo) VALUES (901,801,701),(902,802,702);
INSERT INTO tutoria_grupal (Id,Id_Grupo,Id_Actividades,Horas,Fecha)
 VALUES (1001,701,1,2,CURRENT_DATE),(1002,702,1,2,CURRENT_DATE);
INSERT INTO tutoria_individual (Id,Id_Tutorado,Horas,Fecha)
 VALUES (1101,901,1,CURRENT_DATE),(1102,902,1,CURRENT_DATE);
INSERT INTO departamento (Id,Nombre) VALUES (1101,'Departamento QA');
INSERT INTO canalizacion (Id,Id_Departamento,Id_Tutoria,Fecha,Diagnostico,Actividades)
 VALUES (1201,1101,1101,CURRENT_DATE,'Diagnóstico ficticio A','Actividad QA'),
        (1202,1101,1102,CURRENT_DATE,'Diagnóstico ficticio B','Actividad QA');""")
print('Datos ficticios de cinco perfiles, siete cursos y dos grupos preparados.')
