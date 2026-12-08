<?php
/* ============================================================
   COTIZACION.PHP — el cliente ajusta cantidades, elige la zona
   de entrega y envía su solicitud (RF-02, RF-07 y RF-15)
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Cliente"]);

$errores   = [];
$direccion = "";
$zona      = "Recoger en el aserradero";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $direccion = trim($_POST["direccion_envio"] ?? "");
    $zona      = trim($_POST["zona_flete"] ?? "");

    // 1. Quitar un producto (botón "Quitar")
    if (isset($_POST["quitar"])) {
        unset($_SESSION["cotizacion"][(int) $_POST["quitar"]]);
    }

    // 2. Guardar las cantidades que escribió el cliente
    foreach (($_POST["cantidad"] ?? []) as $idProducto => $cantidad) {
        $existe = isset($_SESSION["cotizacion"][(int) $idProducto]);
        if ($existe && ctype_digit($cantidad) && $cantidad >= 1) {
            $_SESSION["cotizacion"][(int) $idProducto] = (int) $cantidad;
        }
    }
}

// Líneas de la cotización con precios y existencias actuales de la BD
$lineas   = cargarLineas($pdo, $_SESSION["cotizacion"] ?? []);
$subtotal = calcularSubtotal($lineas);
$flete    = (count($lineas) > 0) ? calcularFlete($zona) : 0;
$total    = $subtotal + $flete;

/* ---------- ENVIAR LA SOLICITUD ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["accion"] ?? "") === "enviar") {

    $esRecoger = ($zona === "Recoger en el aserradero");

    if (count($lineas) === 0) {
        $errores[] = "Agrega al menos un producto a tu cotización.";
    }
    if (!array_key_exists($zona, ZONAS)) {
        $errores[] = "Elige una zona de entrega de la lista.";
    }
    if (!$esRecoger && mb_strlen($direccion) < 5) {
        $errores[] = "Escribe la dirección de entrega (calle, localidad y municipio).";
    }
    foreach ($lineas as $l) {
        if ($l["cantidad"] > $l["stock"]) {
            $errores[] = "Solo hay " . $l["stock"] . " piezas de " . htmlspecialchars($l["nombre"]) . ".";
        }
    }

    if (count($errores) === 0) {

        $direccionGuardar = $esRecoger ? "Recoger en el aserradero" : $direccion;

        // Transacción: o se guarda TODO (cotización y detalles) o no se guarda nada
        try {
            $pdo->beginTransaction();

            $sql = "INSERT INTO Cotizacion (fecha, estado, subtotal, costo_flete, direccion_envio, total, id_usuario)
                    VALUES (CURDATE(), 'Pendiente', :subtotal, :flete, :direccion, :total, :id_usuario)";
            $pdo->prepare($sql)->execute([
                ":subtotal"   => $subtotal,
                ":flete"      => $flete,
                ":direccion"  => $direccionGuardar,
                ":total"      => $total,
                ":id_usuario" => $_SESSION["id_usuario"],
            ]);
            $idCotizacion = $pdo->lastInsertId();     // id que MySQL le asignó

            $stmt = $pdo->prepare("INSERT INTO DetalleCotizacion (id_cotizacion, id_producto, cantidad_piezas, precio_unitario)
                                   VALUES (:id_cotizacion, :id_producto, :cantidad, :precio)");
            foreach ($lineas as $l) {
                $stmt->execute([
                    ":id_cotizacion" => $idCotizacion,
                    ":id_producto"   => $l["id_producto"],
                    ":cantidad"      => $l["cantidad"],
                    ":precio"        => $l["precio"],
                ]);
            }

            $pdo->commit();

            unset($_SESSION["cotizacion"]);          // la cotización ya se envió
            header("Location: historial.php?ok=1");
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();                        // deshace lo que alcanzó a guardarse
            error_log("Error al guardar cotización: " . $e->getMessage());
            $errores[] = "No se pudo guardar tu cotización. Inténtalo de nuevo.";
        }
    }
}

$esRecogerActual = ($zona === "Recoger en el aserradero");
$titulo = "Mi cotización";
require "includes/encabezado.php";
?>

<h1 class="h4">Mi cotización</h1>

<?php if (count($errores) > 0): ?>
  <ul class="text-danger">
    <?php foreach ($errores as $error): ?>
      <li><?= $error ?></li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<?php if (count($lineas) === 0): ?>

  <div class="caja">
    <p>Tu cotización está vacía.</p>
    <a class="btn btn-madera" href="catalogo.php">Ir al catálogo</a>
  </div>

<?php else: ?>

  <form method="post">
<?= campoCsrf() ?>

    <!-- Botón oculto: si el cliente presiona Enter, se ejecuta "Actualizar" y no "Quitar" -->
    <button type="submit" name="accion" value="actualizar" formnovalidate class="visually-hidden" tabindex="-1" aria-hidden="true"></button>

    <div class="caja table-responsive">
      <table class="table align-middle mb-0">
        <thead>
          <tr><th>Producto</th><th>Cantidad</th><th>Precio</th><th>Importe</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($lineas as $l): ?>
            <tr>
              <td><?= htmlspecialchars($l["nombre"]) ?></td>
              <td>
                <input type="number" name="cantidad[<?= $l["id_producto"] ?>]" min="1" max="<?= $l["stock"] ?>"
                       value="<?= $l["cantidad"] ?>" class="form-control form-control-sm" style="width:90px">
              </td>
              <td>$<?= number_format($l["precio"], 2) ?></td>
              <td>$<?= number_format(calcularImporte($l["precio"], $l["cantidad"]), 2) ?></td>
              <td>
                <button type="submit" name="quitar" value="<?= $l["id_producto"] ?>"
                        formnovalidate class="btn btn-sm btn-outline-danger">Quitar</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="row g-3">
      <div class="col-md-6">
        <label for="zona_flete" class="form-label">Zona de entrega (flete estimado)</label>
        <select id="zona_flete" name="zona_flete" class="form-select mb-2">
          <?php foreach (ZONAS as $nombreZona => $costo): ?>
            <option value="<?= $nombreZona ?>" <?= ($nombreZona === $zona) ? "selected" : "" ?>>
              <?= $nombreZona ?>: $<?= $costo ?>
            </option>
          <?php endforeach; ?>
        </select>

        <div id="bloque_direccion" class="<?= $esRecogerActual ? "d-none" : "" ?>">
          <label for="direccion_envio" class="form-label">Dirección de entrega</label>
          <input type="text" id="direccion_envio" name="direccion_envio" class="form-control"
                 value="<?= htmlspecialchars($direccion) ?>" placeholder="Calle, localidad, municipio"
                 minlength="5" <?= $esRecogerActual ? "" : "required" ?>>
        </div>
      </div>

      <div class="col-md-6">
        <ul class="list-group mb-2">
          <li class="list-group-item d-flex justify-content-between">Subtotal <span>$<?= number_format($subtotal, 2) ?></span></li>
          <li class="list-group-item d-flex justify-content-between">Flete <span>$<?= number_format($flete, 2) ?></span></li>
          <li class="list-group-item d-flex justify-content-between fw-bold">Total <span>$<?= number_format($total, 2) ?></span></li>
        </ul>
        <p class="small text-muted">Precio sujeto a aprobación del vendedor.</p>

        <button type="submit" name="accion" value="actualizar" formnovalidate class="btn btn-outline-dark w-100 mb-2">Actualizar totales</button>
        <div class="d-flex gap-2">
          <a class="btn btn-outline-dark w-50" href="catalogo.php">Seguir cotizando</a>
          <button type="submit" name="accion" value="enviar" class="btn btn-madera w-50">Enviar solicitud</button>
        </div>
      </div>
    </div>
  </form>

  <script>
    const selectZona = document.getElementById("zona_flete");
    const bloqueDireccion = document.getElementById("bloque_direccion");
    const inputDireccion = document.getElementById("direccion_envio");

    function actualizarCampoDireccion() {
      const esRecoger = selectZona.value === "Recoger en el aserradero";
      bloqueDireccion.classList.toggle("d-none", esRecoger);
      inputDireccion.required = !esRecoger;
    }

    selectZona.addEventListener("change", actualizarCampoDireccion);
    actualizarCampoDireccion();
  </script>

<?php endif; ?>

<?php require "includes/pie.php"; ?>