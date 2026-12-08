<?php
/* ============================================================
   GESTIONADMIN.PHP — gestión de cotizaciones (RF-03, HU-12, HU-15)
   El vendedor o el administrador revisa una cotización, ajusta
   precios y la aprueba (se genera la venta y se descuenta el stock)
   o la rechaza.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Vendedor", "Administrador"]);

$errores = [];
$idCotizacion = (int) ($_POST["id_cotizacion"] ?? $_GET["id"] ?? 0);

/* ---------- RECHAZAR / APROBAR (POST) ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && $idCotizacion > 0) {

    $accion = $_POST["accion"] ?? "";

    if ($accion === "rechazar") {
        $stmt = $pdo->prepare("UPDATE Cotizacion SET estado = 'Rechazada'
                               WHERE id_cotizacion = :id AND estado = 'Pendiente'");
        $stmt->execute([":id" => $idCotizacion]);

        header("Location: gestionAdmin.php?rechazada=1");
        exit;
    }

    // Pasar una cotización aprobada a "En preparación" y luego a "Lista"
    if ($accion === "avanzar") {
        $siguiente = ["Aprobada" => "En preparación", "En preparación" => "Lista"];

        $stmt = $pdo->prepare("SELECT estado FROM Cotizacion WHERE id_cotizacion = :id");
        $stmt->execute([":id" => $idCotizacion]);
        $actual = $stmt->fetch();

        if ($actual !== false && isset($siguiente[$actual["estado"]])) {
            $stmt = $pdo->prepare("UPDATE Cotizacion SET estado = :nuevo
                                   WHERE id_cotizacion = :id AND estado = :actual");
            $stmt->execute([
                ":nuevo"  => $siguiente[$actual["estado"]],
                ":id"     => $idCotizacion,
                ":actual" => $actual["estado"],
            ]);
        }

        header("Location: gestionAdmin.php?id=" . $idCotizacion . "&avanzado=1&estado=");
        exit;
    }

    if ($accion === "aprobar") {

        // Todo el proceso es UNA transacción: si algo falla, no se guarda nada
        try {
            $pdo->beginTransaction();

            // 1. La cotización debe seguir Pendiente (FOR UPDATE evita que dos vendedores la aprueben a la vez)
            $stmt = $pdo->prepare("SELECT estado, costo_flete FROM Cotizacion
                                   WHERE id_cotizacion = :id FOR UPDATE");
            $stmt->execute([":id" => $idCotizacion]);
            $cot = $stmt->fetch();

            if ($cot === false || $cot["estado"] !== "Pendiente") {
                throw new Exception("Esa cotización ya fue procesada.");
            }

            // 2. Guardamos los precios que ajustó el vendedor
            foreach (($_POST["precio_unitario"] ?? []) as $idDetalle => $precio) {
                if (is_numeric($precio) && $precio >= 0) {
                    $pdo->prepare("UPDATE DetalleCotizacion SET precio_unitario = :precio
                                   WHERE id_detalle = :detalle AND id_cotizacion = :cot")
                        ->execute([":precio" => $precio, ":detalle" => (int) $idDetalle, ":cot" => $idCotizacion]);
                }
            }

            // 3. Leemos los renglones junto con las existencias (y bloqueamos esos productos)
            $stmt = $pdo->prepare("SELECT d.id_producto, d.cantidad_piezas, d.precio_unitario,
                                          p.stock_piezas, p.tipo_madera, p.dimensiones
                                   FROM DetalleCotizacion d
                                   JOIN ProductoMadera p ON p.id_producto = d.id_producto
                                   WHERE d.id_cotizacion = :id FOR UPDATE");
            $stmt->execute([":id" => $idCotizacion]);
            $detalles = $stmt->fetchAll();

            // 4. Verificamos existencias y calculamos el nuevo subtotal
            $subtotal = 0;
            foreach ($detalles as $d) {
                if ($d["cantidad_piezas"] > $d["stock_piezas"]) {
                    throw new Exception("Stock insuficiente de " . $d["tipo_madera"] . " " . $d["dimensiones"] .
                                        " (hay " . $d["stock_piezas"] . ", se piden " . $d["cantidad_piezas"] . ").");
                }
                $subtotal = $subtotal + calcularImporte($d["precio_unitario"], $d["cantidad_piezas"]);
            }
            $total = $subtotal + $cot["costo_flete"];

            // 5. Actualizamos la cotización
            $pdo->prepare("UPDATE Cotizacion SET subtotal = :subtotal, total = :total, estado = 'Aprobada'
                           WHERE id_cotizacion = :id")
                ->execute([":subtotal" => $subtotal, ":total" => $total, ":id" => $idCotizacion]);

            // 6. Creamos la venta (id_cotizacion es UNIQUE: no se puede duplicar)
            $pdo->prepare("INSERT INTO Venta (fecha, total, id_cotizacion, id_usuario)
                           VALUES (CURDATE(), :total, :cot, :usuario)")
                ->execute([":total" => $total, ":cot" => $idCotizacion, ":usuario" => $_SESSION["id_usuario"]]);
            $idVenta = $pdo->lastInsertId();

            // 7. Por cada renglón: detalle de venta, descuento de stock y movimiento de salida
            $stmtDetalle = $pdo->prepare("INSERT INTO DetalleVenta (id_venta, id_producto, cantidad_piezas, precio_unitario)
                                          VALUES (:venta, :producto, :cantidad, :precio)");
            $stmtStock   = $pdo->prepare("UPDATE ProductoMadera SET stock_piezas = stock_piezas - :cantidad
                                          WHERE id_producto = :producto");
            $stmtMov     = $pdo->prepare("INSERT INTO MovimientoInventario (tipo_movimiento, cantidad_piezas, motivo, fecha, id_producto, id_usuario)
                                          VALUES ('Salida', :cantidad, :motivo, NOW(), :producto, :usuario)");

            foreach ($detalles as $d) {
                $stmtDetalle->execute([
                    ":venta"    => $idVenta,
                    ":producto" => $d["id_producto"],
                    ":cantidad" => $d["cantidad_piezas"],
                    ":precio"   => $d["precio_unitario"],
                ]);
                $stmtStock->execute([":cantidad" => $d["cantidad_piezas"], ":producto" => $d["id_producto"]]);
                $stmtMov->execute([
                    ":cantidad" => $d["cantidad_piezas"],
                    ":motivo"   => "Venta #" . $idVenta,
                    ":producto" => $d["id_producto"],
                    ":usuario"  => $_SESSION["id_usuario"],
                ]);
            }

            $pdo->commit();

            header("Location: gestionAdmin.php?aprobada=1");
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error al aprobar cotización: " . $e->getMessage());
            $errores[] = "No se pudo aprobar la cotización. Inténtalo de nuevo.";

        } catch (Exception $e) {
            $pdo->rollBack();
            $errores[] = $e->getMessage();       // mensajes propios, como "Stock insuficiente..."
        }
    }
}

/* ---------- LISTA CON FILTROS (GET) ---------- */
$estadoFiltro = $_GET["estado"] ?? "Pendiente";
if ($estadoFiltro !== "" && !in_array($estadoFiltro, ESTADOS_COTIZACION)) {
    $estadoFiltro = "Pendiente";
}
$buscarCliente = trim($_GET["buscar_cliente"] ?? "");

$sql = "SELECT c.id_cotizacion, c.fecha, c.total, c.estado, u.nombre
        FROM Cotizacion c
        JOIN Usuario u ON u.id_usuario = c.id_usuario
        WHERE 1 = 1";
$parametros = [];

if ($estadoFiltro !== "") {
    $sql .= " AND c.estado = :estado";
    $parametros[":estado"] = $estadoFiltro;
}
if ($buscarCliente !== "") {
    $sql .= " AND u.nombre LIKE :cliente";
    $parametros[":cliente"] = "%" . $buscarCliente . "%";
}
$sql .= " ORDER BY c.id_cotizacion DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);
$cotizaciones = $stmt->fetchAll();

/* ---------- DETALLE DE LA COTIZACIÓN ELEGIDA ---------- */
$cotizacion = false;
$renglones  = [];

if ($idCotizacion > 0) {
    $stmt = $pdo->prepare("SELECT c.*, u.nombre, u.telefono
                           FROM Cotizacion c
                           JOIN Usuario u ON u.id_usuario = c.id_usuario
                           WHERE c.id_cotizacion = :id");
    $stmt->execute([":id" => $idCotizacion]);
    $cotizacion = $stmt->fetch();

    $enlaceWhatsApp = "";
    if ($cotizacion !== false) {
        // Teléfono solo con dígitos; si son 10 le agregamos el 52 de México
        $telefonoCliente = preg_replace("/\\D/", "", $cotizacion["telefono"]);
        if (strlen($telefonoCliente) === 10) {
            $telefonoCliente = "52" . $telefonoCliente;
        }
        $mensaje = "Hola, le escribimos del Aserradero Torres sobre su cotización #" . $cotizacion["id_cotizacion"];
        $enlaceWhatsApp = "https://wa.me/" . $telefonoCliente . "?text=" . urlencode($mensaje);
    }

    if ($cotizacion !== false) {
        $stmt = $pdo->prepare("SELECT d.id_detalle, d.cantidad_piezas, d.precio_unitario,
                                      p.tipo_madera, p.dimensiones, p.stock_piezas
                               FROM DetalleCotizacion d
                               JOIN ProductoMadera p ON p.id_producto = d.id_producto
                               WHERE d.id_cotizacion = :id");
        $stmt->execute([":id" => $idCotizacion]);
        $renglones = $stmt->fetchAll();
    }
}

$titulo = "Cotizaciones";
require "includes/encabezado.php";
?>

<div class="row">
  <?php require "includes/menu_admin.php"; ?>

  <section class="col-md-10">
    <h1 class="h4">Cotizaciones</h1>

    <?php if (isset($_GET["aprobada"])): ?>
      <p class="text-success">Cotización aprobada: se generó la venta y se descontó el stock.</p>
    <?php elseif (isset($_GET["rechazada"])): ?>
      <p class="text-success">Cotización rechazada.</p>
    <?php elseif (isset($_GET["avanzado"])): ?>
      <p class="text-success">Estado de la cotización actualizado.</p>
    <?php endif; ?>

    <?php if (count($errores) > 0): ?>
      <ul class="text-danger">
        <?php foreach ($errores as $error): ?>
          <li><?= htmlspecialchars($error) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <!-- Filtros -->
    <form method="get" class="row g-2 mb-3">
      <div class="col-md-5">
        <input type="text" name="buscar_cliente" class="form-control" placeholder="Buscar cliente"
               value="<?= htmlspecialchars($buscarCliente) ?>">
      </div>
      <div class="col-md-4">
        <select name="estado" class="form-select">
          <option value="">Todos los estados</option>
          <?php foreach (ESTADOS_COTIZACION as $e): ?>
            <option value="<?= $e ?>" <?= ($e === $estadoFiltro) ? "selected" : "" ?>><?= $e ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-madera w-100">Filtrar</button>
      </div>
    </form>

    <!-- Lista -->
    <div class="caja table-responsive">
      <?php if (count($cotizaciones) === 0): ?>
        <p class="mb-0">No hay cotizaciones con ese filtro.</p>
      <?php else: ?>
        <table class="table align-middle mb-0">
          <thead>
            <tr><th>Folio</th><th>Cliente</th><th>Fecha</th><th>Total</th><th>Estado</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($cotizaciones as $c): ?>
              <tr>
                <td>#<?= (int) $c["id_cotizacion"] ?></td>
                <td><?= htmlspecialchars($c["nombre"]) ?></td>
                <td><?= htmlspecialchars($c["fecha"]) ?></td>
                <td>$<?= number_format($c["total"], 2) ?></td>
                <td><?= htmlspecialchars($c["estado"]) ?></td>
                <td><a class="btn btn-sm btn-outline-dark" href="gestionAdmin.php?id=<?= (int) $c["id_cotizacion"] ?>&estado=<?= urlencode($estadoFiltro) ?>">Ver detalle</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>

    <!-- Detalle -->
    <?php if ($cotizacion !== false): ?>
      <div class="caja">
        <h2 class="h5">Detalle de la cotización #<?= (int) $cotizacion["id_cotizacion"] ?></h2>
        <p class="mb-1">Cliente: <?= htmlspecialchars($cotizacion["nombre"]) ?> · Tel. <?= htmlspecialchars($cotizacion["telefono"]) ?></p>
        <p>Entrega: <?= htmlspecialchars($cotizacion["direccion_envio"]) ?> · Estado: <strong><?= htmlspecialchars($cotizacion["estado"]) ?></strong></p>

        <form method="post">
<?= campoCsrf() ?>
          <input type="hidden" name="id_cotizacion" value="<?= (int) $cotizacion["id_cotizacion"] ?>">

          <table class="table align-middle">
            <thead>
              <tr><th>Producto</th><th>Cantidad</th><th>Existencias</th><th>Precio unitario</th></tr>
            </thead>
            <tbody>
              <?php foreach ($renglones as $r): ?>
                <tr>
                  <td><?= htmlspecialchars($r["tipo_madera"] . " " . $r["dimensiones"]) ?></td>
                  <td><?= (int) $r["cantidad_piezas"] ?></td>
                  <td><?= (int) $r["stock_piezas"] ?></td>
                  <td>
                    <?php if ($cotizacion["estado"] === "Pendiente"): ?>
                      <input type="number" step="0.01" min="0" class="form-control form-control-sm" style="width:120px"
                             name="precio_unitario[<?= (int) $r["id_detalle"] ?>]" value="<?= htmlspecialchars($r["precio_unitario"]) ?>">
                    <?php else: ?>
                      $<?= number_format($r["precio_unitario"], 2) ?>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>

          <p>Flete: $<?= number_format($cotizacion["costo_flete"], 2) ?> · Total actual: <strong>$<?= number_format($cotizacion["total"], 2) ?></strong></p>

          <?php if ($cotizacion["estado"] === "Pendiente"): ?>
            <button type="submit" name="accion" value="rechazar" class="btn btn-outline-danger">Rechazar</button>
            <button type="submit" name="accion" value="aprobar" class="btn btn-madera">Aprobar y generar venta</button>
          <?php elseif ($cotizacion["estado"] === "Aprobada"): ?>
            <button type="submit" name="accion" value="avanzar" class="btn btn-madera">Marcar "En preparación"</button>
          <?php elseif ($cotizacion["estado"] === "En preparación"): ?>
            <button type="submit" name="accion" value="avanzar" class="btn btn-madera">Marcar "Lista"</button>
          <?php endif; ?>

          <?php if ($enlaceWhatsApp !== ""): ?>
            <a class="btn btn-outline-success" target="_blank" rel="noopener" href="<?= htmlspecialchars($enlaceWhatsApp) ?>">Contactar por WhatsApp</a>
          <?php endif; ?>
        </form>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php require "includes/pie.php"; ?>
