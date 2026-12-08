<?php
/* ============================================================
   INVENTARIO.PHP — entradas y salidas de madera (HU-06, HU-07, HU-10)
   El vendedor solo registra salidas; el administrador, entradas y salidas.
   Cada movimiento actualiza el stock Y queda en el historial.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Vendedor", "Administrador"]);

// El vendedor solo ve "Salida"; el administrador, Entrada y Salida
$tiposPermitidos = ($_SESSION["rol"] === "Administrador") ? TIPOS_MOVIMIENTO : ["Salida"];

$errores     = [];
$idProducto  = 0;
$tipo        = $tiposPermitidos[0];
$cantidad    = "";
$motivo      = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $idProducto = (int) ($_POST["id_producto"] ?? 0);
    $tipo       = trim($_POST["tipo_movimiento"] ?? "");
    $cantidad   = trim($_POST["cantidad_piezas"] ?? "");
    $motivo     = trim($_POST["motivo"] ?? "");

    $errores = validarMovimiento($idProducto, $tipo, $cantidad, $motivo);

    if ($_SESSION["rol"] === "Vendedor" && $tipo === "Entrada") {
        $errores[] = "Solo el administrador puede registrar entradas.";
    }

    if (count($errores) === 0) {

        // Transacción: el movimiento y el cambio de stock se guardan juntos o no se guardan
        try {
            $pdo->beginTransaction();

            // FOR UPDATE bloquea la fila para que nadie más la cambie mientras tanto
            $stmt = $pdo->prepare("SELECT stock_piezas FROM ProductoMadera WHERE id_producto = :id FOR UPDATE");
            $stmt->execute([":id" => $idProducto]);
            $producto = $stmt->fetch();

            if ($producto === false) {
                throw new Exception("Ese producto no existe.");
            }

            $stockActual = (int) $producto["stock_piezas"];
            $cantidad    = (int) $cantidad;

            if ($tipo === "Entrada") {
                $stockNuevo = $stockActual + $cantidad;
            } else {
                if ($cantidad > $stockActual) {
                    throw new Exception("La salida ($cantidad) es mayor a las existencias ($stockActual).");
                }
                $stockNuevo = $stockActual - $cantidad;
            }

            $sql = "INSERT INTO MovimientoInventario (tipo_movimiento, cantidad_piezas, motivo, fecha, id_producto, id_usuario)
                    VALUES (:tipo, :cantidad, :motivo, NOW(), :id_producto, :id_usuario)";
            $pdo->prepare($sql)->execute([
                ":tipo"        => $tipo,
                ":cantidad"    => $cantidad,
                ":motivo"      => $motivo,
                ":id_producto" => $idProducto,
                ":id_usuario"  => $_SESSION["id_usuario"],
            ]);

            $pdo->prepare("UPDATE ProductoMadera SET stock_piezas = :nuevo WHERE id_producto = :id")
                ->execute([":nuevo" => $stockNuevo, ":id" => $idProducto]);

            $pdo->commit();

            header("Location: inventario.php?ok=1");
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error en inventario: " . $e->getMessage());
            $errores[] = "No se pudo registrar el movimiento. Inténtalo de nuevo.";

        } catch (Exception $e) {
            $pdo->rollBack();
            $errores[] = $e->getMessage();       // mensajes propios, como "stock insuficiente"
        }
    }
}

/* ---------- DATOS PARA LA PANTALLA ---------- */
$productos = $pdo->query("SELECT id_producto, tipo_madera, dimensiones, stock_piezas
                          FROM ProductoMadera ORDER BY tipo_madera, dimensiones")->fetchAll();

$alertas = $pdo->query("SELECT tipo_madera, dimensiones, stock_piezas
                        FROM ProductoMadera
                        WHERE estado = 'Activo' AND stock_piezas <= stock_minimo")->fetchAll();

$movimientos = $pdo->query("SELECT m.fecha, m.tipo_movimiento, m.cantidad_piezas, m.motivo,
                                   p.tipo_madera, p.dimensiones, u.nombre
                            FROM MovimientoInventario m
                            JOIN ProductoMadera p ON p.id_producto = m.id_producto
                            JOIN Usuario u ON u.id_usuario = m.id_usuario
                            ORDER BY m.id_movimiento DESC
                            LIMIT 15")->fetchAll();

$titulo = "Inventario";
require "includes/encabezado.php";
?>

<div class="row">
  <?php require "includes/menu_admin.php"; ?>

  <section class="col-md-10">
    <h1 class="h4">Entradas y salidas de inventario</h1>

    <?php if (isset($_GET["ok"])): ?>
      <p class="text-success">Movimiento registrado y stock actualizado.</p>
    <?php endif; ?>

    <div class="row g-3">

      <div class="col-lg-6">
        <form method="post" class="caja">
<?= campoCsrf() ?>
          <?php if (count($errores) > 0): ?>
            <ul class="text-danger">
              <?php foreach ($errores as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>

          <label for="id_producto" class="form-label">Producto</label>
          <select id="id_producto" name="id_producto" class="form-select mb-2">
            <?php foreach ($productos as $p): ?>
              <option value="<?= (int) $p["id_producto"] ?>" <?= ($p["id_producto"] == $idProducto) ? "selected" : "" ?>>
                <?= htmlspecialchars($p["tipo_madera"] . " " . $p["dimensiones"]) ?> (<?= (int) $p["stock_piezas"] ?> piezas)
              </option>
            <?php endforeach; ?>
          </select>

          <label for="tipo_movimiento" class="form-label">Tipo</label>
          <select id="tipo_movimiento" name="tipo_movimiento" class="form-select mb-2">
            <?php foreach ($tiposPermitidos as $t): ?>
              <option value="<?= $t ?>" <?= ($t === $tipo) ? "selected" : "" ?>><?= $t ?></option>
            <?php endforeach; ?>
          </select>

          <label for="cantidad_piezas" class="form-label">Cantidad de piezas</label>
          <input type="number" id="cantidad_piezas" name="cantidad_piezas" min="1" class="form-control mb-2"
                 value="<?= htmlspecialchars($cantidad) ?>" required>

          <label for="motivo" class="form-label">Motivo</label>
          <input type="text" id="motivo" name="motivo" class="form-control mb-3"
                 value="<?= htmlspecialchars($motivo) ?>" placeholder="Compra, venta, merma, ajuste..." required>

          <button type="submit" class="btn btn-madera w-100">Registrar movimiento</button>
        </form>
      </div>

      <div class="col-lg-6">
        <div class="caja">
          <h2 class="h5">Alertas de stock mínimo</h2>
          <?php if (count($alertas) === 0): ?>
            <p class="mb-0">Sin alertas.</p>
          <?php else: ?>
            <?php foreach ($alertas as $a): ?>
              <p class="mb-1 text-danger">! <?= htmlspecialchars($a["tipo_madera"] . " " . $a["dimensiones"]) ?> (<?= (int) $a["stock_piezas"] ?> piezas)</p>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="caja table-responsive">
      <h2 class="h5">Últimos movimientos</h2>
      <table class="table table-sm mb-0">
        <thead>
          <tr><th>Fecha</th><th>Producto</th><th>Tipo</th><th>Cant.</th><th>Motivo</th><th>Usuario</th></tr>
        </thead>
        <tbody>
          <?php foreach ($movimientos as $m): ?>
            <tr>
              <td><?= htmlspecialchars($m["fecha"]) ?></td>
              <td><?= htmlspecialchars($m["tipo_madera"] . " " . $m["dimensiones"]) ?></td>
              <td><?= htmlspecialchars($m["tipo_movimiento"]) ?></td>
              <td><?= (int) $m["cantidad_piezas"] ?></td>
              <td><?= htmlspecialchars($m["motivo"]) ?></td>
              <td><?= htmlspecialchars($m["nombre"]) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>

<?php require "includes/pie.php"; ?>
