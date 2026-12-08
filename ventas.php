<?php
/* ============================================================
   VENTAS.PHP — ventas generadas al aprobar cotizaciones
   Lo ven el vendedor y el administrador. Filtro por fechas y detalle por venta.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Vendedor", "Administrador"]);

$errores = [];
$desde = trim($_GET["fecha_desde"] ?? date("Y-m-01"));
$hasta = trim($_GET["fecha_hasta"] ?? date("Y-m-d"));

$formato = "/^\d{4}-\d{2}-\d{2}$/";
if (!preg_match($formato, $desde) || !preg_match($formato, $hasta)) {
    $errores[] = "Escribe las fechas completas.";
} elseif ($desde > $hasta) {
    $errores[] = "La fecha inicial no puede ser mayor a la final.";
}

$ventas      = [];
$totalVentas = 0;

if (count($errores) === 0) {
    $stmt = $pdo->prepare("SELECT v.id_venta, v.fecha, v.total, v.id_cotizacion,
                                  cl.nombre AS cliente, ve.nombre AS vendedor
                           FROM Venta v
                           JOIN Cotizacion c ON c.id_cotizacion = v.id_cotizacion
                           JOIN Usuario cl ON cl.id_usuario = c.id_usuario
                           JOIN Usuario ve ON ve.id_usuario = v.id_usuario
                           WHERE v.fecha BETWEEN :desde AND :hasta
                           ORDER BY v.id_venta DESC");
    $stmt->execute([":desde" => $desde, ":hasta" => $hasta]);
    $ventas = $stmt->fetchAll();

    foreach ($ventas as $v) {
        $totalVentas = $totalVentas + $v["total"];
    }
}

/* ---------- DETALLE DE UNA VENTA ---------- */
$idVenta   = (int) ($_GET["id"] ?? 0);
$renglones = [];
if ($idVenta > 0) {
    $stmt = $pdo->prepare("SELECT d.cantidad_piezas, d.precio_unitario, p.tipo_madera, p.dimensiones
                           FROM DetalleVenta d
                           JOIN ProductoMadera p ON p.id_producto = d.id_producto
                           WHERE d.id_venta = :id");
    $stmt->execute([":id" => $idVenta]);
    $renglones = $stmt->fetchAll();
}

$titulo = "Ventas";
require "includes/encabezado.php";
?>

<div class="row">
  <?php require "includes/menu_admin.php"; ?>

  <section class="col-md-10">
    <h1 class="h4">Ventas</h1>

    <form method="get" class="row g-2 mb-3">
      <div class="col-md-3">
        <label for="fecha_desde" class="form-label mb-0">Desde</label>
        <input type="date" id="fecha_desde" name="fecha_desde" class="form-control" value="<?= htmlspecialchars($desde) ?>" required>
      </div>
      <div class="col-md-3">
        <label for="fecha_hasta" class="form-label mb-0">Hasta</label>
        <input type="date" id="fecha_hasta" name="fecha_hasta" class="form-control" value="<?= htmlspecialchars($hasta) ?>" required>
      </div>
      <div class="col-md-3 d-flex align-items-end">
        <button type="submit" class="btn btn-madera">Filtrar</button>
      </div>
    </form>

    <?php if (count($errores) > 0): ?>
      <ul class="text-danger">
        <?php foreach ($errores as $error): ?><li><?= htmlspecialchars($error) ?></li><?php endforeach; ?>
      </ul>
    <?php else: ?>

      <div class="caja table-responsive">
        <?php if (count($ventas) === 0): ?>
          <p class="mb-0">No hay ventas en este periodo.</p>
        <?php else: ?>
          <table class="table align-middle mb-2">
            <thead><tr><th>Venta</th><th>Fecha</th><th>Cliente</th><th>Cotización</th><th>Aprobó</th><th>Total</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($ventas as $v): ?>
                <tr>
                  <td>#<?= (int) $v["id_venta"] ?></td>
                  <td><?= htmlspecialchars($v["fecha"]) ?></td>
                  <td><?= htmlspecialchars($v["cliente"]) ?></td>
                  <td>#<?= (int) $v["id_cotizacion"] ?></td>
                  <td><?= htmlspecialchars($v["vendedor"]) ?></td>
                  <td>$<?= number_format($v["total"], 2) ?></td>
                  <td><a class="btn btn-sm btn-outline-dark"
                         href="ventas.php?fecha_desde=<?= urlencode($desde) ?>&fecha_hasta=<?= urlencode($hasta) ?>&id=<?= (int) $v["id_venta"] ?>">Ver detalle</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <p class="mb-0">Total vendido: <strong>$<?= number_format($totalVentas, 2) ?></strong> en <?= count($ventas) ?> venta(s).</p>
        <?php endif; ?>
      </div>

      <?php if ($idVenta > 0): ?>
        <div class="caja table-responsive">
          <h2 class="h5">Detalle de la venta #<?= $idVenta ?></h2>
          <?php if (count($renglones) === 0): ?>
            <p class="mb-0">No se encontró esa venta.</p>
          <?php else: ?>
            <table class="table table-sm mb-0">
              <thead><tr><th>Producto</th><th>Cantidad</th><th>Precio</th><th>Importe</th></tr></thead>
              <tbody>
                <?php foreach ($renglones as $r): ?>
                  <tr>
                    <td><?= htmlspecialchars($r["tipo_madera"] . " " . $r["dimensiones"]) ?></td>
                    <td><?= (int) $r["cantidad_piezas"] ?></td>
                    <td>$<?= number_format($r["precio_unitario"], 2) ?></td>
                    <td>$<?= number_format(calcularImporte($r["precio_unitario"], $r["cantidad_piezas"]), 2) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      <?php endif; ?>

    <?php endif; ?>
  </section>
</div>

<?php require "includes/pie.php"; ?>
