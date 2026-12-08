<?php
/* ============================================================
   PANEL.PHP — resumen para vendedor y administrador
   Contadores del negocio y alertas de stock mínimo.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Vendedor", "Administrador"]);

// Cada consulta devuelve UNA fila con UN dato, por eso usamos ->fetch()
$ventasHoy  = $pdo->query("SELECT COALESCE(SUM(total), 0) AS dato FROM Venta WHERE fecha = CURDATE()")->fetch()["dato"];
$pendientes = $pdo->query("SELECT COUNT(*) AS dato FROM Cotizacion WHERE estado = 'Pendiente'")->fetch()["dato"];
$clientes   = $pdo->query("SELECT COUNT(*) AS dato FROM Usuario u JOIN Rol r ON r.id_rol = u.id_rol WHERE r.nombre = 'Cliente'")->fetch()["dato"];
$enStock    = $pdo->query("SELECT COUNT(*) AS dato FROM ProductoMadera WHERE estado = 'Activo' AND stock_piezas > 0")->fetch()["dato"];

// Productos que llegaron o bajaron del stock mínimo (HU-09)
$alertas = $pdo->query("SELECT tipo_madera, dimensiones, stock_piezas, stock_minimo
                        FROM ProductoMadera
                        WHERE estado = 'Activo' AND stock_piezas <= stock_minimo
                        ORDER BY stock_piezas")->fetchAll();

// Ventas de los últimos 7 días (si un día no hubo ventas, cuenta como $0)
$ventasPorDia = $pdo->query("SELECT fecha, SUM(total) AS dato FROM Venta
                             WHERE fecha >= CURDATE() - INTERVAL 6 DAY
                             GROUP BY fecha")->fetchAll(PDO::FETCH_KEY_PAIR);
$ultimos7 = [];
for ($i = 6; $i >= 0; $i--) {
    $dia = date("Y-m-d", strtotime("-" . $i . " day"));
    $ultimos7[$dia] = (float) ($ventasPorDia[$dia] ?? 0);
}
$maximoDia = max(max($ultimos7), 1);      // evita dividir entre cero

// Las 5 cotizaciones más recientes
$recientes = $pdo->query("SELECT c.id_cotizacion, c.estado, c.total, u.nombre
                          FROM Cotizacion c
                          JOIN Usuario u ON u.id_usuario = c.id_usuario
                          ORDER BY c.id_cotizacion DESC
                          LIMIT 5")->fetchAll();

$titulo = "Panel";
require "includes/encabezado.php";
?>

<div class="row">
  <?php require "includes/menu_admin.php"; ?>

  <section class="col-md-10">
    <h1 class="h4">Resumen general</h1>

    <div class="row g-3 mb-3">
      <div class="col-6 col-lg-3"><div class="caja mb-0">Ventas hoy<br><strong>$<?= number_format($ventasHoy, 2) ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="caja mb-0">Cotizaciones pendientes<br><strong><?= (int) $pendientes ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="caja mb-0">Clientes<br><strong><?= (int) $clientes ?></strong></div></div>
      <div class="col-6 col-lg-3"><div class="caja mb-0">Productos en stock<br><strong><?= (int) $enStock ?></strong></div></div>
    </div>

    <div class="row g-3">
      <div class="col-lg-7">
        <div class="caja">
          <h2 class="h5">Ventas de los últimos 7 días</h2>
          <div class="grafica" role="img" aria-label="Gráfica de ventas de los últimos 7 días">
            <?php foreach ($ultimos7 as $dia => $monto): ?>
              <div class="columna" title="<?= htmlspecialchars($dia) ?>: $<?= number_format($monto, 2) ?>">
                <small>$<?= number_format($monto, 0) ?></small>
                <div class="barra-v" style="height: <?= round($monto / $maximoDia * 100) ?>%"></div>
                <small><?= date("d/m", strtotime($dia)) ?></small>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="caja">
          <h2 class="h5">Cotizaciones recientes</h2>
          <?php if (count($recientes) === 0): ?>
            <p class="mb-0">Todavía no hay cotizaciones.</p>
          <?php else: ?>
            <?php foreach ($recientes as $r): ?>
              <div class="d-flex justify-content-between border-bottom py-1">
                <span>#<?= (int) $r["id_cotizacion"] ?> · <?= htmlspecialchars($r["nombre"]) ?></span>
                <span><?= htmlspecialchars($r["estado"]) ?> · $<?= number_format($r["total"], 2) ?></span>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
          <a class="btn btn-madera btn-sm mt-2" href="gestionAdmin.php">Ver cotizaciones</a>
        </div>
      </div>

      <div class="col-lg-5">
        <div class="caja">
          <h2 class="h5">Accesos rápidos</h2>
          <div class="d-grid gap-2">
            <?php if ($_SESSION["rol"] === "Administrador"): ?>
              <a class="btn btn-madera btn-sm" href="producto.php">Agregar producto</a>
              <a class="btn btn-outline-dark btn-sm" href="producto.php">Modificar precio</a>
            <?php endif; ?>
            <a class="btn btn-outline-dark btn-sm" href="inventario.php">Registrar movimiento de inventario</a>
            <a class="btn btn-outline-dark btn-sm" href="gestionAdmin.php">Revisar cotizaciones pendientes</a>
          </div>
        </div>

        <div class="caja">
          <h2 class="h5">Alertas de stock mínimo</h2>
          <?php if (count($alertas) === 0): ?>
            <p class="mb-0">Todo el inventario está arriba del mínimo.</p>
          <?php else: ?>
            <?php foreach ($alertas as $a): ?>
              <p class="mb-1 text-danger">
                ! <?= htmlspecialchars($a["tipo_madera"] . " " . $a["dimensiones"]) ?>
                (<?= (int) $a["stock_piezas"] ?> piezas, mínimo <?= (int) $a["stock_minimo"] ?>)
              </p>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>
</div>

<?php require "includes/pie.php"; ?>
