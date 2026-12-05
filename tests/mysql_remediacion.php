<?php

declare(strict_types=1);

use App\Models\Actualizacion\InscripcionModel;
use CodeIgniter\Boot;
use Config\Database;
use Config\Paths;

$app = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$app || !str_starts_with($app, '/tmp/desacad-') || !is_file($app . '/app/Config/Paths.php')) {
    fwrite(STDERR, "Usa la copia desechable app/ de un laboratorio /tmp/desacad-*.\n");
    exit(2);
}

define('ENVIRONMENT', 'development');
define('FCPATH', $app . '/public/');
require $app . '/app/Config/Paths.php';
$paths = new Paths();
require $paths->systemDirectory . '/Boot.php';
Boot::bootConsole($paths);

$config = config(Database::class);
if ($config->default['hostname'] !== dirname($app) . '/mysql.sock' || !in_array($config->default['database'], ['Desarrollo', 'db_desarrollo_test'], true)) {
    throw new RuntimeException('Verifica el socket y la base de la instancia de pruebas.');
}

if (isset($argv[2])) {
    [, , $action, $course, $record, $barrier, $worker] = $argv;
    $model = new InscripcionModel();
    touch($barrier . '.' . $worker);
    $deadline = microtime(true) + 15;
    while (!file_exists($barrier)) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('La otra conexión no estuvo lista.');
        }
        usleep(10000);
    }

    $saved = $action === 'enroll'
        ? $model->enroll((int) $course, (int) $record)
        : $model->accredit((int) $course, [(int) $record]);
    echo $saved ? '1' : '0';
    exit;
}

function runTogether(string $app, string $action, array $requests): array
{
    $barrier = tempnam(dirname($app), 'barrera-');
    unlink($barrier);
    $children = [];

    try {
        foreach ($requests as $worker => [$course, $record]) {
            $command = [PHP_BINARY, __FILE__, $app, $action, (string) $course, (string) $record, $barrier, (string) $worker];
            $child = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($child)) {
                throw new RuntimeException('No se pudo iniciar la otra conexión MySQL.');
            }
            $children[] = [$child, $pipes];
        }

        $deadline = microtime(true) + 15;
        while (!file_exists($barrier . '.0') || !file_exists($barrier . '.1')) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Los procesos no alcanzaron la barrera.');
            }
            usleep(10000);
        }
        touch($barrier);

        $results = [];
        foreach ($children as $index => [$child, [1 => $stdout, 2 => $stderr]]) {
            $data = trim(stream_get_contents($stdout));
            $error = trim(stream_get_contents($stderr));
            fclose($stdout);
            fclose($stderr);
            $status = proc_close($child);
            unset($children[$index]);
            if ($status !== 0 || !in_array($data, ['0', '1'], true)) {
                throw new RuntimeException('La operación falló: ' . $error . $data);
            }
            $results[] = $data;
        }

        sort($results);

        return $results;
    } finally {
        foreach ($children as [$child, $pipes]) {
            proc_terminate($child);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($child);
        }
        foreach ([$barrier, $barrier . '.0', $barrier . '.1'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}

$db = Database::connect();
if ($db->table('curso')->whereIn('Id', [405, 406, 407])->like('Nombre', 'QA ', 'after')->countAllResults() !== 3
    || $db->table('inscripcion')->where('Id_Curso', 405)->countAllResults() !== 0
    || $db->table('constancias')->whereIn('Id_Inscripcion', [506, 507])->countAllResults() !== 0) {
    throw new RuntimeException('Carga los registros ficticios en una base recién inicializada.');
}

$results = runTogether($app, 'enroll', [[405, 201], [405, 202]]);
if ($results !== ['0', '1'] || $db->table('inscripcion')->where('Id_Curso', 405)->countAllResults() !== 1) {
    throw new RuntimeException('El curso con un lugar debe aceptar una sola inscripción.');
}
echo "MySQL: dos conexiones disputaron el último cupo y quedó una inscripción.\n";

$results = runTogether($app, 'accredit', [[406, 506], [407, 507]]);
$numbers = array_map('intval', array_column(
    $db->table('constancias')->whereIn('Id_Inscripcion', [506, 507])->get()->getResultArray(),
    'Consecutivo'
));
sort($numbers);
if ($results !== ['1', '1'] || count($numbers) !== 2 || $numbers[1] !== $numbers[0] + 1) {
    throw new RuntimeException('Cada curso debe generar un consecutivo anual diferente.');
}
echo "MySQL: dos acreditaciones simultáneas generaron consecutivos anuales diferentes.\n";
