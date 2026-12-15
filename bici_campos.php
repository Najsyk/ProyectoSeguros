<?php
// Campos de la bicicleta (los usa el alta -poliza_bicicleta.php-).
// Espera: $marcas (marcas del catálogo) y $b (valores previos: marca, id_modelo, modelo, anio, tipo, rodado, material, valor, serie, observaciones, uso).
// El JS (bicicleta_ayuda.js) carga los modelos de la marca elegida, completa tipo/rodado/material y muestra el precio de referencia.
$b = $b ?? [];
$esEmpleadoBici = ($_SESSION['rol'] ?? '') === 'Empleado';   // el cliente informa serie, factura y observaciones recién al contratar
$sel = fn($campo, $op) => (string)($b[$campo] ?? '') === (string)$op ? ' selected' : '';
$tiposBici = ['montaña' => 'MONTAÑA (MTB)', 'urbana' => 'URBANA', 'ruta' => 'RUTA', 'gravel' => 'GRAVEL', 'plegable' => 'PLEGABLE', 'bmx' => 'BMX', 'electrica' => 'ELÉCTRICA',
              'infantil' => 'INFANTIL', 'paseo' => 'PASEO', 'hibrida' => 'HÍBRIDA', 'pista' => 'DE PISTA', 'triatlon' => 'TRIATLÓN'];
?>
<div id="bici-campos" data-id-modelo="<?= h($b['id_modelo'] ?? '') ?>" style="display:flex;flex-direction:column;gap:15px;">

    <div class="form-group">
        <label>MARCA</label>
        <select name="marca" id="bici-marca" required>
            <option value="" disabled <?= empty($b['marca']) ? 'selected' : '' ?>>Seleccionar</option>
            <?php foreach ($marcas as $m): ?><option value="<?= h($m) ?>"<?= $sel('marca', $m) ?>><?= h($m) ?></option><?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>MODELO</label>
        <select name="id_modelo" id="bici-modelo" required>
            <option value="" disabled selected>Seleccione primero la marca</option>
        </select>
        <input type="text" name="modelo" id="bici-modelo-texto" data-mayus maxlength="100" placeholder="Escribí el modelo" value="<?= h($b['modelo'] ?? '') ?>" style="display:none;margin-top:8px;">
    </div>

    <div class="form-group">
        <label>AÑO DE FABRICACIÓN</label>
        <input type="number" name="anio" id="bici-anio" min="1980" max="<?= (int)date('Y') + 1 ?>" placeholder="Ej: 2024" value="<?= h($b['anio'] ?? '') ?>" required>
    </div>

    <div class="form-group">
        <label>TIPO</label>
        <select name="tipo" id="bici-tipo" required>
            <option value="" disabled <?= empty($b['tipo']) ? 'selected' : '' ?>>Seleccione el tipo</option>
            <?php foreach ($tiposBici as $k => $v): ?><option value="<?= h($k) ?>"<?= $sel('tipo', $k) ?>><?= h($v) ?></option><?php endforeach; ?>
        </select>
    </div>

    <div class="form-group">
        <label>RODADO</label>
        <input type="number" name="rodado" id="bici-rodado" placeholder="Ej: 26, 27.5, 29" min="10" max="40" step="0.5" value="<?= h($b['rodado'] ?? '') ?>" required>
    </div>

    <div class="form-group">
        <label>MATERIAL DEL CUADRO</label>
        <select name="material" id="bici-material" required>
            <option value="" disabled <?= empty($b['material']) ? 'selected' : '' ?>>Seleccionar</option>
            <?php foreach (['acero' => 'ACERO', 'aluminio' => 'ALUMINIO', 'carbono' => 'CARBONO', 'otro' => 'OTRO'] as $k => $v): ?><option value="<?= h($k) ?>"<?= $sel('material', $k) ?>><?= h($v) ?></option><?php endforeach; ?>
        </select>
    </div>

    <input type="hidden" name="valor" id="bici-valor" value="<?= h($b['valor'] ?? '') ?>">

<?php if ($esEmpleadoBici): ?>
    <div class="form-group">
        <label>N° CUADRO - SERIE <br> (opcional)</label>
        <input type="text" name="serie" placeholder="Si no lo tenés completo, ingresá lo que figure" maxlength="100" value="<?= h($b['serie'] ?? '') ?>">
    </div>
<?php endif; ?>

    <div class="form-group">
        <label>USO</label>
        <select name="uso" required>
            <option value="" disabled <?= empty($b['uso']) ? 'selected' : '' ?>>Seleccionar</option>
            <option value="particular"<?= $sel('uso', 'particular') ?>>PARTICULAR</option>
            <option value="comercial"<?= $sel('uso', 'comercial') ?>>COMERCIAL</option>
        </select>
    </div>

    <div class="form-group">
        <label>COBERTURA</label>
            <select name="cobertura" required>
                <option value="" selected disabled>Seleccionar</option>
                <option value="Responsabilidad civil">RESPONSABILIDAD CIVIL</option>
                <option value="Terceros completo">TERCEROS COMPLETO</option>
                <option value="Todo riesgo">TODO RIESGO</option>
            </select>
    </div>

<?php if ($esEmpleadoBici): ?>
    <div class="form-group">
        <label>FACTURA DE COMPRA</label>
        <input type="file" name="factura" accept="image/*,.pdf" <?= $archivosPrevios ? '' : 'required' ?>>
            <?php if (!empty($archivosPrevios)): ?><small style="font-size:11px;">Ya hay un archivo cargado: se conserva si no elegís otro.</small><?php endif; ?>
            <?php if ($archivosPrevios): ?><input type="hidden" name="conservar_archivos" value="1"><?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($esEmpleadoBici): ?>
    <div class="form-group">
        <label>OBSERVACIONES (opcional)</label>
        <textarea name="observaciones" rows="3" maxlength="500" placeholder="Accesorios, mejoras, estado general u otro dato útil"
                  style="width:100%;box-sizing:border-box;border-radius:10px;border:none;padding:10px;font-family:inherit;"><?= h($b['observaciones'] ?? '') ?></textarea>
    </div>
<?php endif; ?>

</div>
