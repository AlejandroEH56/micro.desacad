<?php

use App\Controllers\Tutorias\Tutorado;
?>


<div class="card mt-n10">
    <div class="card-header"><?= esc($title) ?></div>
    <?php foreach ((array) session()->getFlashdata('error') as $error): ?>
        <p class="alert alert-danger"><?= esc($error) ?></p>
    <?php endforeach ?>
    <?= validation_list_errors() ?>
    <div class="card-body">
        <form action="" method="post">
            <input type="hidden" name="Id_Grupo" value="<?= esc($grupo->Id_Grupo) ?>">
            <?= csrf_field() ?>
            <div class="row gx-3 mb-3">
                <div class="col-md-10 ">
                    <label for="Id_Usuario">Alumnos</label>
                    <?php $i = 0; ?>
                    <?php foreach ($alumnos as $alumno): ?>
                        <div class="form-check mb-2">
                            <?= form_checkbox('alumnos[' . ($i++) . ']', $alumno->Id, false, ['class' => 'form-check-input', 'id' => 'alumno_' . $alumno->Id]) ?>
                            <label class="form-check-label" for="alumno_<?= esc($alumno->Id) ?>">
                                <?= esc($alumno->Nombre) ?>
                            </label>
                        </div>
                    <?php endforeach ?>
                </div>
                <br>
                <div class="text-center">
                    <input class="btn btn-outline-blue" type="submit" name="submit" value="Agregar">
                </div>
        </form>
    </div>
</div>