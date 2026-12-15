<?php
// Información de coberturas (Responsabilidad civil, Terceros completo y Todo riesgo) para comparar antes de contratar.
// Lo usan los formularios de póliza (modal «Ver detalle de coberturas») y la pantalla coberturas.php.
// Los alcances son orientativos: el detalle y las exclusiones figuran en las condiciones de la póliza.
// Requiere $conn y h() (admin_helper.php).

const COBERTURAS_ORDEN = ['Responsabilidad civil', 'Terceros completo', 'Todo riesgo'];

// Los bienes personales tienen sus propias coberturas
function coberturasOrden(string $tipo): array {
    return $tipo === 'Bienes personales' ? COBERTURAS_BIENES : COBERTURAS_ORDEN;
}

function coberturasInfo(string $tipo): array {
    if ($tipo === 'Bienes personales') {
        return ['resumen' => [
            'Robo y hurto' => ['Cubre la pérdida del bien por robo, hurto o asalto (con denuncia policial).', 'Quien busca proteger un bien portátil frente al robo.'],
            'Daño accidental' => ['Cubre roturas y daños accidentales del bien: caídas, golpes y líquidos derramados.', 'Quien busca cubrir los accidentes cotidianos.'],
            'Todo riesgo' => ['Reúne robo, hurto y daño accidental, e incluye incendio y daños por agua.', 'Quien busca la máxima protección para su bien.'],
        ], 'filas' => [
            ['Robo o hurto del bien (con denuncia policial)', true, false, true],
            ['Robo con violencia (asalto)', true, false, true],
            ['Rotura o daño accidental (caídas, golpes)', false, true, true],
            ['Daños por líquidos derramados', false, true, true],
            ['Incendio y daños por agua', false, false, true],
        ]];
    }
    $resumen = [
        'Responsabilidad civil' => ['Es la cobertura básica: te protege cuando causás un daño a otras personas o a sus bienes.',
                                    'Quien busca cumplir con la protección mínima al menor costo.'],
        'Terceros completo'     => ['Suma a la responsabilidad civil la protección de tu bien frente a robo e incendio total.',
                                    'Quien busca un equilibrio entre costo y protección.'],
        'Todo riesgo'           => ['Es la cobertura más completa: además de lo anterior, repara los daños que sufra tu propio bien.',
                                    'Quien busca la máxima protección y quiere cubrir también los daños propios.'],
    ];
    // [alcance, Responsabilidad civil, Terceros completo, Todo riesgo]
    $comun = [
        ['Daños materiales a bienes de terceros', true, true, true],
        ['Lesiones a terceros', true, true, true],
        ['Gastos de defensa legal ante reclamos de terceros', true, true, true],
    ];
    switch ($tipo) {
        case 'Moto':
            $filas = array_merge($comun, [
                ['Robo o hurto total de la moto', false, true, true],
                ['Incendio total', false, true, true],
                ['Daños propios por caída, choque o vuelco', false, false, true],
                ['Robo o hurto parcial (partes y accesorios)', false, false, true],
            ]);
            break;
        case 'Bicicleta':
            $filas = [
                ['Daños a terceros (peatones, otros ciclistas)', true, true, true],
                ['Gastos de defensa legal ante reclamos de terceros', true, true, true],
                ['Robo total de la bicicleta (con denuncia policial)', false, true, true],
                ['Daños propios por caída o accidente', false, false, true],
                ['Robo de componentes y accesorios', false, false, true],
            ];
            break;
        default: // Auto
            $filas = array_merge($comun, [
                ['Robo o hurto total del vehículo', false, true, true],
                ['Incendio total', false, true, true],
                ['Daños propios por choque, vuelco o accidente (parcial o total)', false, false, true],
                ['Robo o hurto parcial (partes y accesorios)', false, false, true],
                ['Daños por fenómenos climáticos (granizo, inundación)', false, false, true],
            ]);
    }
    return ['resumen' => $resumen, 'filas' => $filas];
}

// Tarjetas + tabla comparativa de un tipo de póliza (HTML)
function coberturasContenido(mysqli $conn, string $tipo): string {
    $info = coberturasInfo($tipo);
    $orden = coberturasOrden($tipo);
    $o = '<div class="cob-tarjetas">';
    foreach ($orden as $c) {
        $o .= '<div class="cob-tarjeta' . ($c === 'Todo riesgo' ? ' destacada' : '') . '"><h4>' . h($c) . '</h4>'
            . '<div>' . h($info['resumen'][$c][0]) . '</div><div class="para">Ideal para: ' . h($info['resumen'][$c][1]) . '</div></div>';
    }
    $o .= '</div><div class="tabla-wrap" style="margin-bottom:8px;"><table class="tabla-grid tabla-cob"><thead><tr><th>Alcance</th>';
    foreach ($orden as $c) $o .= '<th>' . h($c) . '</th>';
    $o .= '</tr></thead><tbody>';
    foreach ($info['filas'] as $f) {
        $o .= '<tr class="fila-dato"><td>' . h($f[0]) . '</td>';
        for ($i = 1; $i <= 3; $i++) {
            $o .= $f[$i] ? '<td class="si" aria-label="Incluye" title="Incluye">✔</td>' : '<td class="no" aria-label="No incluye" title="No incluye">—</td>';
        }
        $o .= '</tr>';
    }
    $o .= '</tbody></table></div>'
        . '<div class="nota-cob">Los alcances son orientativos. El detalle completo, los límites y las exclusiones figuran en las condiciones de la póliza. '
        . 'Si tenés dudas, consultá a un asesor por el chat.</div>';
    return $o;
}

// Botón + ventana (modal) con el detalle de las coberturas. Se dibuja dentro del formulario, junto al campo COBERTURA.
function renderCoberturasInfo(mysqli $conn, string $tipo): void {
    static $scriptListo = false;
    $id = 'modal-cob-' . substr(md5($tipo), 0, 6);
    ?>
    <button type="button" class="btn-cancel" style="width:100%;height:auto;padding:10px 14px;font-size:12px;"
            onclick="var d=document.getElementById('<?= $id ?>'); if (d.showModal) d.showModal(); else d.setAttribute('open','');">
        VER DETALLE Y COMPARAR COBERTURAS
    </button>
    <dialog id="<?= $id ?>" class="modal-cob" aria-labelledby="<?= $id ?>-t">
        <div class="modal-cab">
            <h3 id="<?= $id ?>-t">Coberturas disponibles: póliza de <?= h(mb_strtolower($tipo)) ?></h3>
            <button type="button" onclick="var d=this.closest('dialog'); if (d.close) d.close(); else d.removeAttribute('open');">CERRAR</button>
        </div>
        <div class="modal-cuerpo"><?= coberturasContenido($conn, $tipo) ?></div>
    </dialog>
    <?php if (!$scriptListo): $scriptListo = true; ?>
    <script>
        // Un clic fuera de la ventana la cierra
        document.querySelectorAll('dialog.modal-cob').forEach(function (d) {
            d.addEventListener('click', function (e) { if (e.target === d && d.close) d.close(); });
        });
    </script>
    <?php endif;
}
