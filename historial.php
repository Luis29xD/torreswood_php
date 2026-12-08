<?php
/* ============================================================
   HISTORIAL.PHP — el cliente consulta sus cotizaciones (RF-08)
   Lista con folio, fecha, total y estado; calcula el total de lo
   que ya le aprobaron. "Ver detalle" muestra los productos de una
   cotización y permite descargarla (Imprimir > Guardar como PDF).
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Cliente"]);

// Solo las cotizaciones de ESTE cliente (id_usuario de la sesión)
$stmt = $pdo->prepare("SELECT * FROM Cotizacion WHERE id_usuario = :id ORDER BY id_cotizacion DESC");
$stmt->execute([":id" => $_SESSION["id_usuario"]]);
$cotizaciones = $stmt->fetchAll();

// Total de compras: suma de las cotizaciones que ya no están pendientes ni rechazadas
$totalCompras = 0;
foreach ($cotizaciones as $c) {
    if ($c["estado"] !== "Pendiente" && $c["estado"] !== "Rechazada") {
        $totalCompras = $totalCompras + $c["total"];
    }
}

/* ---------- DETALLE DE UNA COTIZACIÓN (?id=) ---------- */
$detalle   = false;
$renglones = [];
$idVer     = (int) ($_GET["id"] ?? 0);

if ($idVer > 0) {
    // Además del folio pedimos el id_usuario: un cliente no puede ver cotizaciones ajenas
    $stmt = $pdo->prepare("SELECT * FROM Cotizacion WHERE id_cotizacion = :id AND id_usuario = :usuario");
    $stmt->execute([":id" => $idVer, ":usuario" => $_SESSION["id_usuario"]]);
    $detalle = $stmt->fetch();

    if ($detalle !== false) {
        $stmt = $pdo->prepare("SELECT d.cantidad_piezas, d.precio_unitario, p.tipo_madera, p.dimensiones, c.nombre AS categoria
                               FROM DetalleCotizacion d
                               JOIN ProductoMadera p ON p.id_producto = d.id_producto
                               JOIN Categoria c ON c.id_categoria = p.id_categoria
                               WHERE d.id_cotizacion = :id");
        $stmt->execute([":id" => $idVer]);
        $renglones = $stmt->fetchAll();
    }
}

$titulo = "Mis cotizaciones";
require "includes/encabezado.php";
?>

<?php if ($detalle !== false): ?>

  <div class="caja">
    <div class="solo-imprimir"><strong>Aserradero Torres</strong> · <?= NEGOCIO_DOMICILIO ?> · Tel. <?= NEGOCIO_TELEFONO ?></div>
    <h1 class="h4">Cotización #<?= (int) $detalle["id_cotizacion"] ?></h1>
    <p class="mb-1">Fecha: <?= htmlspecialchars($detalle["fecha"]) ?> · Estado: <strong><?= htmlspecialchars($detalle["estado"]) ?></strong></p>
    <p>Entrega en: <?= htmlspecialchars($detalle["direccion_envio"]) ?></p>

    <div class="table-responsive">
      <table class="table align-middle">
        <thead><tr><th>Producto</th><th>Cantidad</th><th>Precio</th><th>Importe</th></tr></thead>
        <tbody>
          <?php foreach ($renglones as $r): ?>
            <tr>
              <td><?= htmlspecialchars($r["categoria"] . " de " . $r["tipo_madera"] . " · " . $r["dimensiones"]) ?></td>
              <td><?= (int) $r["cantidad_piezas"] ?></td>
              <td>$<?= number_format($r["precio_unitario"], 2) ?></td>
              <td>$<?= number_format(calcularImporte($r["precio_unitario"], $r["cantidad_piezas"]), 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <p class="mb-1 text-end">Subtotal: $<?= number_format($detalle["subtotal"], 2) ?></p>
    <p class="mb-1 text-end">Flete: $<?= number_format($detalle["costo_flete"], 2) ?></p>
    <p class="text-end fw-bold">Total: $<?= number_format($detalle["total"], 2) ?></p>
    <p class="small text-muted mb-0">Los precios están sujetos a la aprobación del vendedor.</p>
  </div>

  <div class="d-flex gap-2 no-imprimir">
    <a class="btn btn-outline-dark" href="historial.php">Volver a mis cotizaciones</a>
    <button type="button" class="btn btn-madera" onclick="window.print()">Descargar cotización</button>
  </div>
  <p class="small text-muted mt-2 no-imprimir">En la ventana que se abre elige "Guardar como PDF" como destino.</p>

<?php else: ?>

  <h1 class="h4">Mis cotizaciones</h1>

  <?php if ($idVer > 0): ?>
    <p class="text-danger">No encontramos esa cotización en tu cuenta.</p>
  <?php endif; ?>

  <?php if (isset($_GET["ok"])): ?>
    <p class="text-success">Solicitud enviada. El vendedor revisará tu cotización.</p>
  <?php endif; ?>

  <?php if (count($cotizaciones) === 0): ?>

    <p>Todavía no has enviado ninguna cotización.</p>

  <?php else: ?>

    <div class="caja table-responsive">
      <table class="table align-middle mb-0">
        <thead>
          <tr><th>Folio</th><th>Fecha</th><th>Total</th><th>Estado</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($cotizaciones as $c): ?>
            <tr>
              <td>#<?= (int) $c["id_cotizacion"] ?></td>
              <td><?= htmlspecialchars($c["fecha"]) ?></td>
              <td>$<?= number_format($c["total"], 2) ?></td>
              <td><?= htmlspecialchars($c["estado"]) ?></td>
              <td><a class="btn btn-sm btn-outline-dark" href="historial.php?id=<?= (int) $c["id_cotizacion"] ?>">Ver detalle</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <p>Total de compras aprobadas: <strong>$<?= number_format($totalCompras, 2) ?></strong></p>

  <?php endif; ?>

  <a class="btn btn-madera" href="catalogo.php">Nueva cotización</a>

<?php endif; ?>

<?php require "includes/pie.php"; ?>
