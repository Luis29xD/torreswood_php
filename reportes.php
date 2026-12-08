<?php
/* ============================================================
   REPORTES.PHP — reportes por periodo (solo administrador)
   Ventas, maderas más cotizadas y productos críticos
   (RF-11, RF-14, HU-21 a HU-25). Se puede exportar a Excel (CSV).
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Administrador"]);

$errores = [];

// Por defecto: del día 1 del mes actual a hoy
$desde = trim($_GET["fecha_desde"] ?? date("Y-m-01"));
$hasta = trim($_GET["fecha_hasta"] ?? date("Y-m-d"));

// Validamos que sean fechas con formato AAAA-MM-DD y que el rango tenga sentido
$formato = "/^\d{4}-\d{2}-\d{2}$/";
if (!preg_match($formato, $desde) || !preg_match($formato, $hasta)) {
    $errores[] = "Escribe las fechas completas.";
} elseif ($desde > $hasta) {
    $errores[] = "La fecha inicial no puede ser mayor a la final.";
}

$ventas      = [];
$cotizados   = [];
$totalVentas = 0;

if (count($errores) === 0) {

    // Ventas del periodo
    $stmt = $pdo->prepare("SELECT v.id_venta, v.fecha, v.total, v.id_cotizacion, u.nombre AS cliente
                           FROM Venta v
                           JOIN Cotizacion c ON c.id_cotizacion = v.id_cotizacion
                           JOIN Usuario u ON u.id_usuario = c.id_usuario
                           WHERE v.fecha BETWEEN :desde AND :hasta
                           ORDER BY v.fecha, v.id_venta");
    $stmt->execute([":desde" => $desde, ":hasta" => $hasta]);
    $ventas = $stmt->fetchAll();

    foreach ($ventas as $v) {
        $totalVentas = $totalVentas + $v["total"];
    }

    // Las 5 maderas más cotizadas del periodo (piezas pedidas)
    $stmt = $pdo->prepare("SELECT p.tipo_madera, p.dimensiones, SUM(d.cantidad_piezas) AS piezas
                           FROM DetalleCotizacion d
                           JOIN Cotizacion c ON c.id_cotizacion = d.id_cotizacion
                           JOIN ProductoMadera p ON p.id_producto = d.id_producto
                           WHERE c.fecha BETWEEN :desde AND :hasta
                           GROUP BY p.id_producto, p.tipo_madera, p.dimensiones
                           ORDER BY piezas DESC
                           LIMIT 5");
    $stmt->execute([":desde" => $desde, ":hasta" => $hasta]);
    $cotizados = $stmt->fetchAll();

    // Ventas sumadas por día (para la gráfica)
    $porDia = [];
    foreach ($ventas as $v) {
        $porDia[$v["fecha"]] = ($porDia[$v["fecha"]] ?? 0) + $v["total"];
    }
    $maximoDia = max(array_merge([1], array_values($porDia)));

    // Cuántas cotizaciones hubo en el periodo, por estado
    $stmt = $pdo->prepare("SELECT estado, COUNT(*) AS n FROM Cotizacion
                           WHERE fecha BETWEEN :desde AND :hasta
                           GROUP BY estado ORDER BY n DESC");
    $stmt->execute([":desde" => $desde, ":hasta" => $hasta]);
    $porEstado = $stmt->fetchAll();
    $totalCotizaciones = 0;
    foreach ($porEstado as $e) {
        $totalCotizaciones = $totalCotizaciones + $e["n"];
    }

    /* ---------- EXPORTAR A EXCEL (CSV) ---------- */
    // Va antes de imprimir cualquier HTML, porque cambia el tipo de archivo que recibe el navegador
    if (isset($_GET["exportar"])) {
        header("Content-Type: text/csv; charset=utf-8");
        header("Content-Disposition: attachment; filename=ventas_" . $desde . "_a_" . $hasta . ".csv");

        $salida = fopen("php://output", "w");
        fwrite($salida, "\xEF\xBB\xBF");          // marca para que Excel entienda los acentos
        fputcsv($salida, ["Folio venta", "Fecha", "Cliente", "Cotizacion", "Total"], ",", "\"", "\\");
        foreach ($ventas as $v) {
            fputcsv($salida, [$v["id_venta"], $v["fecha"], $v["cliente"], $v["id_cotizacion"], $v["total"]], ",", "\"", "\\");
        }
        fclose($salida);
        exit;
    }
}

// Productos críticos: existencias iguales o menores al mínimo
$criticos = $pdo->query("SELECT tipo_madera, dimensiones, stock_piezas, stock_minimo
                         FROM ProductoMadera
                         WHERE estado = 'Activo' AND stock_piezas <= stock_minimo
                         ORDER BY stock_piezas")->fetchAll();

// Para dibujar las barras necesitamos el valor más grande
$maximo = 1;
foreach ($cotizados as $c) {
    if ($c["piezas"] > $maximo) {
        $maximo = $c["piezas"];
    }
}

$titulo = "Reportes";
require "includes/encabezado.php";
?>

<div class="row">
  <?php require "includes/menu_admin.php"; ?>

  <section class="col-md-10">
    <h1 class="h4">Reportes</h1>

    <form method="get" class="row g-2 mb-3">
      <div class="col-md-3">
        <label for="fecha_desde" class="form-label mb-0">Desde</label>
        <input type="date" id="fecha_desde" name="fecha_desde" class="form-control" required value="<?= htmlspecialchars($desde) ?>">
      </div>
      <div class="col-md-3">
        <label for="fecha_hasta" class="form-label mb-0">Hasta</label>
        <input type="date" id="fecha_hasta" name="fecha_hasta" class="form-control" required value="<?= htmlspecialchars($hasta) ?>">
      </div>
      <div class="col-md-6 d-flex align-items-end gap-2 flex-wrap">
        <button type="submit" class="btn btn-madera">Generar</button>
        <button type="submit" name="exportar" value="1" class="btn btn-outline-dark">Exportar a Excel</button>
        <button type="button" class="btn btn-outline-dark" onclick="window.print()">Exportar a PDF</button>
      </div>
    </form>
    <p class="solo-imprimir">Reporte del <?= htmlspecialchars($desde) ?> al <?= htmlspecialchars($hasta) ?> · Aserradero Torres</p>

    <?php if (count($errores) > 0): ?>
      <ul class="text-danger">
        <?php foreach ($errores as $error): ?>
          <li><?= htmlspecialchars($error) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>

      <div class="row g-3">

        <!-- Maderas más cotizadas -->
        <div class="col-lg-6">
          <div class="caja">
            <h2 class="h5">Maderas más cotizadas</h2>
            <?php if (count($cotizados) === 0): ?>
              <p class="mb-0">No hay cotizaciones en este periodo.</p>
            <?php else: ?>
              <?php foreach ($cotizados as $c): ?>
                <div class="mb-2">
                  <?= htmlspecialchars($c["tipo_madera"] . " " . $c["dimensiones"]) ?> · <?= (int) $c["piezas"] ?> piezas
                  <div class="barra" style="width: <?= round($c["piezas"] / $maximo * 100) ?>%"></div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <!-- Productos críticos -->
        <div class="col-lg-6">
          <div class="caja">
            <h2 class="h5">Productos críticos</h2>
            <?php if (count($criticos) === 0): ?>
              <p class="mb-0">Todo el inventario está arriba del mínimo.</p>
            <?php else: ?>
              <table class="table table-sm mb-0">
                <thead><tr><th>Producto</th><th>Existencia</th><th>Mínimo</th></tr></thead>
                <tbody>
                  <?php foreach ($criticos as $p): ?>
                    <tr>
                      <td><?= htmlspecialchars($p["tipo_madera"] . " " . $p["dimensiones"]) ?></td>
                      <td><?= (int) $p["stock_piezas"] ?></td>
                      <td><?= (int) $p["stock_minimo"] ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="row g-3">
        <!-- Ventas por periodo (gráfica por día) -->
        <div class="col-lg-6">
          <div class="caja">
            <h2 class="h5">Ventas por día</h2>
            <?php if (count($porDia) === 0): ?>
              <p class="mb-0">No hay ventas en este periodo.</p>
            <?php else: ?>
              <?php foreach ($porDia as $dia => $monto): ?>
                <div class="mb-2">
                  <?= htmlspecialchars($dia) ?> · $<?= number_format($monto, 2) ?>
                  <div class="barra" style="width: <?= round($monto / $maximoDia * 100) ?>%"></div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>

        <!-- Cotizaciones del periodo -->
        <div class="col-lg-6">
          <div class="caja">
            <h2 class="h5">Cotizaciones del periodo: <?= (int) $totalCotizaciones ?></h2>
            <?php if (count($porEstado) === 0): ?>
              <p class="mb-0">No hay cotizaciones en este periodo.</p>
            <?php else: ?>
              <table class="table table-sm mb-0">
                <thead><tr><th>Estado</th><th>Cantidad</th></tr></thead>
                <tbody>
                  <?php foreach ($porEstado as $e): ?>
                    <tr><td><?= htmlspecialchars($e["estado"]) ?></td><td><?= (int) $e["n"] ?></td></tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Ventas del periodo -->
      <div class="caja table-responsive">
        <h2 class="h5">Ventas del periodo</h2>
        <?php if (count($ventas) === 0): ?>
          <p class="mb-0">No hay ventas en este periodo.</p>
        <?php else: ?>
          <table class="table table-sm mb-2">
            <thead><tr><th>Venta</th><th>Fecha</th><th>Cliente</th><th>Cotización</th><th>Total</th></tr></thead>
            <tbody>
              <?php foreach ($ventas as $v): ?>
                <tr>
                  <td>#<?= (int) $v["id_venta"] ?></td>
                  <td><?= htmlspecialchars($v["fecha"]) ?></td>
                  <td><?= htmlspecialchars($v["cliente"]) ?></td>
                  <td>#<?= (int) $v["id_cotizacion"] ?></td>
                  <td>$<?= number_format($v["total"], 2) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <p class="mb-0">Total vendido: <strong>$<?= number_format($totalVentas, 2) ?></strong> en <?= count($ventas) ?> venta(s).</p>
        <?php endif; ?>
      </div>

    <?php endif; ?>
  </section>
</div>

<?php require "includes/pie.php"; ?>
