<?php

use App\Controllers\Actualizacion\Usuario;
?>
<div class="card mt-n10">
    <div class="card-header">
        <div class="row justify-content-between align-items-center">
            <span class="col-sm-2"><?= esc($title) ?></span>
            <a class="col-sm-auto" href="<?= url_to('\\' . Usuario::class . '::create') ?>" data-bs-toggle="tooltip" data-bs-title="Agregar Usuario"><i class="fa-solid fa-circle-plus" style="font-size: 2em;"></i></a>
        </div>
    </div>
    <div class="card-body">
        <table class="TablaBonita">
            <thead>
                <tr>
                    <th>Nombre</th>
                    <th>Curp</th>
                    <th>RFC</th>
                    <th>Email</th>
                    <th>Sexo</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($usuarios as $usuario): ?>
                    <tr>
                        <td><?= esc($usuario->Nombre) ?></td>
                        <td><?= esc($usuario->Curp) ?></td>
                        <td><?= esc($usuario->Rfc) ?></td>
                        <td><?= esc($usuario->Email) ?></td>
                        <td><?= esc($usuario->Sexo) ?></td>
                        <td>
                            <a href="<?= url_to('\\' . Usuario::class . '::userShow', $usuario->Id) ?>" class="btn btn-datatable btn-icon btn-transparent-dark" data-bs-toggle="tooltip" data-bs-title="Editar cuenta"><i class="fa-solid fa-circle-user"></i></a>
                        </td>

                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>