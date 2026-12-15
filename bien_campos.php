<?php
// Categoría, tipo de bien, marca y modelo (catálogo de bienes personales). Lo comparten el alta y la consulta (poliza_bienes.php).
// Espera: $b con valores previos (opcionales): id_categoria, id_tipo_bien, marca, marca_otra, id_modelo, modelo.
// El JS (bienes_ayuda.js) carga en cascada los tipos de la categoría, las marcas del tipo y los modelos de la marca.
// Si la marca o el modelo no figuran, se escriben a mano y queda sin precio de referencia.
$b = $b ?? [];
$categoriasBien = categoriasBien($conn);
?>
<div id="bien-campos" data-id-tipo="<?= h($b['id_tipo_bien'] ?? '') ?>" data-marca="<?= h($b['marca'] ?? '') ?>" data-marca-otra="<?= h($b['marca_otra'] ?? '') ?>"
     data-id-modelo="<?= h($b['id_modelo'] ?? '') ?>" data-modelo="<?= h($b['modelo'] ?? '') ?>" style="display:flex;flex-direction:column;gap:15px;">
    <div class="form-group">
        <label>CATEGORÍA</label>
        <select name="id_categoria" id="bien-categoria" required>
            <option value="" disabled <?= empty($b['id_categoria']) ? 'selected' : '' ?>>Seleccionar categoría</option>
            <?php foreach ($categoriasBien as $c): ?>
            <option value="<?= (int)$c['id_categoria'] ?>" <?= (string)($b['id_categoria'] ?? '') === (string)$c['id_categoria'] ? 'selected' : '' ?>><?= h($c['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>TIPO DE BIEN</label>
        <select name="id_tipo_bien" id="bien-tipo" required>
            <option value="" disabled selected>Seleccione primero la categoría</option>
        </select>
    </div>
    <div class="form-group">
        <label>MARCA</label>
        <select name="marca" id="bien-marca" required>
            <option value="" disabled selected>Seleccione primero el tipo de bien</option>
        </select>
        <input type="text" name="marca_otra" id="bien-marca-otra" data-mayus maxlength="100" placeholder="Escribí la marca" value="<?= h($b['marca_otra'] ?? '') ?>" style="display:none;margin-top:8px;">
    </div>
    <div class="form-group">
        <label>MODELO</label>
        <select name="id_modelo" id="bien-modelo" required>
            <option value="" disabled selected>Seleccione primero la marca</option>
        </select>
        <input type="text" name="modelo" id="bien-modelo-texto" data-mayus maxlength="100" placeholder="Escribí el modelo" value="<?= h($b['modelo'] ?? '') ?>" style="display:none;margin-top:8px;">
        <div id="bien-ref" style="display:none;margin-top:8px;padding:8px 10px;border-radius:10px;background:#e8f4ff;color:#1e5a8e;font-size:12px;text-align:center;"></div>
    </div>
</div>
