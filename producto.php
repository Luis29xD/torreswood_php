<?php
/* ============================================================
   PRODUCTO.PHP — registro y edición de productos (solo administrador)
   Alta, modificación y "quitar" = Ocultar. Los clientes solo ven en
   el catálogo los productos con estado Activo.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Administrador"]);

$errores = [];

/* ---------- OCULTAR / MOSTRAR (POST) ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["accion"] ?? "") === "alternar") {

    $idAlternar = (int) ($_POST["id_producto"] ?? 0);

    // IF de MySQL: si estaba Activo pasa a Oculto, y al revés
    $stmt = $pdo->prepare("UPDATE ProductoMadera
                           SET estado = IF(estado = 'Activo', 'Oculto', 'Activo')
                           WHERE id_producto = :id");
    $stmt->execute([":id" => $idAlternar]);

    header("Location: producto.php?alternado=1");
    exit;
}

/* ---------- VALORES INICIALES DEL FORMULARIO ---------- */
$id          = (int) ($_GET["editar"] ?? 0);    // 0 = producto nuevo
$tipo        = "";
$dimensiones = "";
$precio      = "";
$stock       = "0";
$minimo      = "0";
$estado      = "Activo";
$idCategoria = 0;

// Si viene ?editar=3, llenamos el formulario con los datos de ese producto
if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM ProductoMadera WHERE id_producto = :id");
    $stmt->execute([":id" => $id]);
    $producto = $stmt->fetch();

    if ($producto !== false) {
        $tipo        = $producto["tipo_madera"];
        $dimensiones = $producto["dimensiones"];
        $precio      = $producto["precio"];
        $stock       = (string) $producto["stock_piezas"];
        $minimo      = (string) $producto["stock_minimo"];
        $estado      = $producto["estado"];
        $idCategoria = (int) $producto["id_categoria"];
    } else {
        $id = 0;
    }
}

/* ---------- GUARDAR (POST) ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["accion"] ?? "") === "guardar") {

    $id          = (int) ($_POST["id_producto"] ?? 0);
    $tipo        = trim($_POST["tipo_madera"]  ?? "");
    $dimensiones = trim($_POST["dimensiones"]  ?? "");
    $precio      = trim($_POST["precio"]       ?? "");
    $stock       = trim($_POST["stock_piezas"] ?? "");
    $minimo      = trim($_POST["stock_minimo"] ?? "");
    $estado      = trim($_POST["estado"]       ?? "");
    $idCategoria = (int) ($_POST["id_categoria"] ?? 0);

    $errores = validarProducto($tipo, $dimensiones, $precio, $stock, $minimo, $estado, $idCategoria);

    // La imagen es opcional: solo se revisa si el administrador eligió un archivo
    $hayImagen = isset($_FILES["imagen"]) && $_FILES["imagen"]["error"] !== UPLOAD_ERR_NO_FILE;
    if ($hayImagen) {
        $errores = array_merge($errores, validarImagen($_FILES["imagen"]));
    }

    // Si todo está bien, guardamos el archivo en la carpeta imagenes/
    $nombreImagen = "";     // vacío = no hay imagen nueva
    if (count($errores) === 0 && $hayImagen) {
        $extension    = strtolower(pathinfo($_FILES["imagen"]["name"], PATHINFO_EXTENSION));
        $nombreImagen = uniqid("prod_") . "." . $extension;      // nombre único para no encimar archivos

        if (!move_uploaded_file($_FILES["imagen"]["tmp_name"], "imagenes/" . $nombreImagen)) {
            $errores[] = "No se pudo guardar la imagen en la carpeta imagenes.";
        }
    }

    if (count($errores) === 0) {

        $datos = [
            ":tipo"      => $tipo,
            ":dim"       => $dimensiones,
            ":precio"    => $precio,
            ":stock"     => (int) $stock,
            ":minimo"    => (int) $minimo,
            ":estado"    => $estado,
            ":categoria" => $idCategoria,
        ];

        if ($id > 0) {
            // Ya existe: lo modificamos
            $sql = "UPDATE ProductoMadera
                    SET tipo_madera = :tipo, dimensiones = :dim, precio = :precio,
                        stock_piezas = :stock, stock_minimo = :minimo,
                        estado = :estado, id_categoria = :categoria";
            // Solo cambiamos la imagen si subió una nueva; si no, se queda la que ya tenía
            if ($nombreImagen !== "") {
                $sql .= ", imagen = :imagen";
                $datos[":imagen"] = $nombreImagen;
            }
            $sql .= " WHERE id_producto = :id";
            $datos[":id"] = $id;
        } else {
            // Es nuevo: lo insertamos
            $sql = "INSERT INTO ProductoMadera
                        (tipo_madera, dimensiones, precio, stock_piezas, stock_minimo, estado, imagen, id_categoria)
                    VALUES (:tipo, :dim, :precio, :stock, :minimo, :estado, :imagen, :categoria)";
            $datos[":imagen"] = ($nombreImagen !== "") ? $nombreImagen : null;
        }

        // Transacción: el producto y, si cambió el stock, su movimiento en el historial se guardan juntos
        try {
            $pdo->beginTransaction();

            $stockAnterior = 0;
            if ($id > 0) {
                $stmt = $pdo->prepare("SELECT stock_piezas FROM ProductoMadera WHERE id_producto = :id FOR UPDATE");
                $stmt->execute([":id" => $id]);
                $actual = $stmt->fetch();
                if ($actual === false) {
                    throw new Exception("Ese producto ya no existe.");
                }
                $stockAnterior = (int) $actual["stock_piezas"];
            }

            $pdo->prepare($sql)->execute($datos);
            $idGuardado = ($id > 0) ? $id : (int) $pdo->lastInsertId();

            // Si el stock cambió al editar (o el producto nace con piezas), lo anotamos como movimiento
            $diferencia = (int) $stock - $stockAnterior;
            if ($diferencia !== 0) {
                $pdo->prepare("INSERT INTO MovimientoInventario (tipo_movimiento, cantidad_piezas, motivo, fecha, id_producto, id_usuario)
                               VALUES (:tipo, :cantidad, :motivo, NOW(), :producto, :usuario)")
                    ->execute([
                        ":tipo"     => ($diferencia > 0) ? "Entrada" : "Salida",
                        ":cantidad" => abs($diferencia),
                        ":motivo"   => ($id > 0) ? "Ajuste manual al editar el producto" : "Stock inicial al registrar el producto",
                        ":producto" => $idGuardado,
                        ":usuario"  => $_SESSION["id_usuario"],
                    ]);
            }

            $pdo->commit();

            header("Location: producto.php?guardado=1");
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Error al guardar producto: " . $e->getMessage());
            $errores[] = "No se pudo guardar el producto. Inténtalo de nuevo.";

        } catch (Exception $e) {
            $pdo->rollBack();
            $errores[] = $e->getMessage();
        }
    }
}

/* ---------- DATOS PARA LA PANTALLA ---------- */
$categorias = $pdo->query("SELECT * FROM Categoria ORDER BY nombre")->fetchAll();

$productos = $pdo->query("SELECT p.*, c.nombre AS categoria
                          FROM ProductoMadera p
                          JOIN Categoria c ON c.id_categoria = p.id_categoria
                          ORDER BY p.id_producto DESC")->fetchAll();

$titulo = "Productos";
require "includes/encabezado.php";
?>

<div class="row">
  <?php require "includes/menu_admin.php"; ?>

  <section class="col-md-10">
    <h1 class="h4">Productos</h1>

    <?php if (isset($_GET["guardado"])): ?>
      <p class="text-success">Producto guardado. Ya lo ven los clientes en el catálogo (si está Activo).</p>
    <?php elseif (isset($_GET["alternado"])): ?>
      <p class="text-success">Estado del producto actualizado.</p>
    <?php endif; ?>

    <div class="row g-3">

      <!-- Tabla de productos -->
      <div class="col-lg-7">
        <div class="caja table-responsive">
          <table class="table align-middle mb-0">
            <thead>
              <tr><th>Producto</th><th>Precio</th><th>Stock</th><th>Estado</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($productos as $p): ?>
                <tr class="<?= ($p["estado"] === "Oculto") ? "fila-oculta" : "" ?>">
                  <td>
                    <?= htmlspecialchars($p["categoria"] . " de " . $p["tipo_madera"]) ?><br>
                    <small class="text-muted"><?= htmlspecialchars($p["dimensiones"]) ?></small>
                  </td>
                  <td>$<?= number_format($p["precio"], 2) ?></td>
                  <td><?= (int) $p["stock_piezas"] ?></td>
                  <td><?= htmlspecialchars($p["estado"]) ?></td>
                  <td class="text-nowrap">
                    <a class="btn btn-sm btn-outline-dark" href="producto.php?editar=<?= (int) $p["id_producto"] ?>">Editar</a>
                    <form method="post" class="d-inline">
<?= campoCsrf() ?>
                      <input type="hidden" name="accion" value="alternar">
                      <input type="hidden" name="id_producto" value="<?= (int) $p["id_producto"] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-secondary">
                        <?= ($p["estado"] === "Activo") ? "Ocultar" : "Mostrar" ?>
                      </button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Formulario -->
      <div class="col-lg-5">
        <div class="caja">
          <h2 class="h5"><?= ($id > 0) ? "Editar producto #" . $id : "Registro de producto" ?></h2>

          <?php if (count($errores) > 0): ?>
            <ul class="text-danger">
              <?php foreach ($errores as $error): ?>
                <li><?= $error ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>

          <form method="post" enctype="multipart/form-data">
<?= campoCsrf() ?>
            <input type="hidden" name="accion" value="guardar">
            <input type="hidden" name="id_producto" value="<?= $id ?>">

            <label for="tipo_madera" class="form-label">Tipo de madera</label>
            <input type="text" id="tipo_madera" name="tipo_madera" class="form-control mb-2" value="<?= htmlspecialchars($tipo) ?>" required>

            <label for="id_categoria" class="form-label">Categoría</label>
            <select id="id_categoria" name="id_categoria" class="form-select mb-2">
              <?php foreach ($categorias as $c): ?>
                <option value="<?= (int) $c["id_categoria"] ?>" <?= ($c["id_categoria"] == $idCategoria) ? "selected" : "" ?>>
                  <?= htmlspecialchars($c["nombre"]) ?>
                </option>
              <?php endforeach; ?>
            </select>

            <label for="dimensiones" class="form-label">Dimensiones</label>
            <input type="text" id="dimensiones" name="dimensiones" class="form-control mb-2" value="<?= htmlspecialchars($dimensiones) ?>" placeholder="Ej. 8 pulgadas" required>

            <label for="precio" class="form-label">Precio por pieza</label>
            <input type="number" id="precio" name="precio" min="0" step="0.01" class="form-control mb-2" value="<?= htmlspecialchars($precio) ?>" required>

            <label for="stock_piezas" class="form-label">Stock actual (piezas)</label>
            <input type="number" id="stock_piezas" name="stock_piezas" min="0" class="form-control mb-2" value="<?= htmlspecialchars($stock) ?>" required>

            <label for="stock_minimo" class="form-label">Stock mínimo</label>
            <input type="number" id="stock_minimo" name="stock_minimo" min="0" class="form-control mb-2" value="<?= htmlspecialchars($minimo) ?>" required>

            <label for="estado" class="form-label">Estado</label>
            <select id="estado" name="estado" class="form-select mb-3">
              <?php foreach (ESTADOS_PRODUCTO as $e): ?>
                <option value="<?= $e ?>" <?= ($e === $estado) ? "selected" : "" ?>><?= $e ?></option>
              <?php endforeach; ?>
            </select>

            <label for="imagen" class="form-label">Imagen (JPG, PNG o WEBP, máximo 2 MB)</label>
            <input type="file" id="imagen" name="imagen" accept=".jpg,.jpeg,.png,.webp" class="form-control mb-3">

            <button type="submit" class="btn btn-madera w-100 mb-2">Guardar producto</button>
            <a class="btn btn-outline-secondary w-100" href="producto.php">Cancelar</a>
          </form>
        </div>
      </div>
    </div>
  </section>
</div>

<?php require "includes/pie.php"; ?>
