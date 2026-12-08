<?php
/* ============================================================
   CATALOGO.PHP — productos de madera (RF-01 y RF-04)
   Lo ve cualquier visitante. Solo el cliente con sesión puede
   agregar piezas a su cotización.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

$rol = $_SESSION["rol"] ?? "";

/* ---------- AGREGAR A LA COTIZACIÓN (POST) ---------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && $rol === "Cliente") {

    $idProducto = (int) ($_POST["id_producto"] ?? 0);

    // Solo se puede agregar un producto activo y con existencias
    $stmt = $pdo->prepare("SELECT stock_piezas FROM ProductoMadera
                           WHERE id_producto = :id AND estado = 'Activo'");
    $stmt->execute([":id" => $idProducto]);
    $producto = $stmt->fetch();

    if ($producto !== false && $producto["stock_piezas"] > 0) {
        // La cotización vive en la sesión: [id_producto => cantidad]
        $actual = $_SESSION["cotizacion"][$idProducto] ?? 0;

        if ($actual < $producto["stock_piezas"]) {     // no pedir más de lo que hay
            $_SESSION["cotizacion"][$idProducto] = $actual + 1;
        }
    }

    header("Location: catalogo.php?agregado=1");
    exit;
}

/* ---------- FILTROS (GET) ---------- */
$buscar    = trim($_GET["buscar"] ?? "");
$categoria = (int) ($_GET["categoria"] ?? 0);
$madera    = trim($_GET["madera"] ?? "");
$soloStock = isset($_GET["solo_stock"]);

// Medidas permitidas en el filtro (4", 8", 10", 12"); lo demás que llegue por la URL se ignora
$medidasValidas = [4, 8, 10, 12];
$medidas = array_values(array_intersect(
    array_map("intval", array_filter((array) ($_GET["medida"] ?? []), "is_scalar")),
    $medidasValidas
));

// Armamos la consulta: empieza con lo básico y le sumamos condiciones
$sql = "SELECT p.*, c.nombre AS categoria
        FROM ProductoMadera p
        JOIN Categoria c ON c.id_categoria = p.id_categoria
        WHERE p.estado = 'Activo'";
$parametros = [];

if ($buscar !== "") {
    $sql .= " AND (p.tipo_madera LIKE :b1 OR p.dimensiones LIKE :b2)";
    $parametros[":b1"] = "%" . $buscar . "%";
    $parametros[":b2"] = "%" . $buscar . "%";
}
if ($categoria > 0) {
    $sql .= " AND p.id_categoria = :categoria";
    $parametros[":categoria"] = $categoria;
}
if ($madera !== "") {
    $sql .= " AND p.tipo_madera = :madera";
    $parametros[":madera"] = $madera;
}
if (count($medidas) > 0) {
    // "4 pulgadas" sí, pero "14 pulgadas" no: por eso la expresión exige que antes del número no haya otro dígito
    $opciones = [];
    foreach ($medidas as $i => $m) {
        $opciones[] = "p.dimensiones REGEXP :m" . $i;
        $parametros[":m" . $i] = "(^|[^0-9])" . $m . " pulgadas";
    }
    $sql .= " AND (" . implode(" OR ", $opciones) . ")";
}
if ($soloStock) {
    $sql .= " AND p.stock_piezas > 0";
}
$sql .= " ORDER BY c.nombre, p.precio";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);
$productos = $stmt->fetchAll();

$categorias   = $pdo->query("SELECT * FROM Categoria ORDER BY nombre")->fetchAll();
$tiposMadera  = $pdo->query("SELECT DISTINCT tipo_madera FROM ProductoMadera WHERE estado = 'Activo' ORDER BY tipo_madera")->fetchAll(PDO::FETCH_COLUMN);

$titulo = "Catálogo";
require "includes/encabezado.php";
?>

<div class="row">

  <!-- Filtros -->
  <aside class="col-md-3 mb-4">
    <form method="get" class="caja">
      <h2 class="h5">Filtrar</h2>

      <label for="buscar" class="form-label">Buscar</label>
      <input type="text" id="buscar" name="buscar" class="form-control mb-2"
             value="<?= htmlspecialchars($buscar) ?>" placeholder="Ej. pino">

      <label for="categoria" class="form-label">Categoría</label>
      <select id="categoria" name="categoria" class="form-select mb-2">
        <option value="0">Todas</option>
        <?php foreach ($categorias as $c): ?>
          <option value="<?= (int) $c["id_categoria"] ?>" <?= ($c["id_categoria"] == $categoria) ? "selected" : "" ?>>
            <?= htmlspecialchars($c["nombre"]) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <label for="madera" class="form-label">Tipo de madera</label>
      <select id="madera" name="madera" class="form-select mb-2">
        <option value="">Todas</option>
        <?php foreach ($tiposMadera as $tm): ?>
          <option value="<?= htmlspecialchars($tm) ?>" <?= ($tm === $madera) ? "selected" : "" ?>>
            <?= htmlspecialchars($tm) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <p class="form-label mb-1">Medidas</p>
      <?php foreach ($medidasValidas as $m): ?>
        <label class="d-block">
          <input type="checkbox" name="medida[]" value="<?= $m ?>" <?= in_array($m, $medidas) ? "checked" : "" ?>> <?= $m ?>"
        </label>
      <?php endforeach; ?>

      <label class="d-block my-2">
        <input type="checkbox" name="solo_stock" <?= $soloStock ? "checked" : "" ?>> Solo con stock
      </label>

      <button type="submit" class="btn btn-madera btn-sm w-100">Filtrar</button>
    </form>
  </aside>

  <!-- Tarjetas -->
  <section class="col-md-9">
    <h1 class="h4 mb-3">Productos disponibles</h1>

    <?php if (isset($_GET["agregado"])): ?>
      <p class="text-success">Producto agregado a tu cotización.</p>
    <?php endif; ?>

    <?php if (count($productos) === 0): ?>

      <p>No se encontraron productos.</p>

    <?php else: ?>

      <div class="row g-3">
        <?php foreach ($productos as $p): ?>
          <?php $hayStock = $p["stock_piezas"] > 0; ?>
          <div class="col-sm-6 col-lg-4">
            <div class="tarjeta-producto">
              <?php if (!empty($p["imagen"])): ?>
                <img src="imagenes/<?= htmlspecialchars($p["imagen"]) ?>"
                     alt="<?= htmlspecialchars($p["categoria"] . " de " . $p["tipo_madera"]) ?>"
                     class="imagen-producto">
              <?php else: ?>
                <div class="imagen-producto"></div>      <!-- sin imagen: cuadro de color -->
              <?php endif; ?>
              <div class="p-3">
                <h3 class="h6"><?= htmlspecialchars($p["categoria"] . " de " . $p["tipo_madera"]) ?></h3>
                <p class="mb-1"><?= htmlspecialchars($p["dimensiones"]) ?></p>
                <p class="mb-1">$<?= number_format($p["precio"], 2) ?> por pieza</p>

                <?php if ($hayStock): ?>
                  <p class="small text-success">Disponible: <?= (int) $p["stock_piezas"] ?> piezas</p>
                <?php else: ?>
                  <p class="small text-danger">Sin stock</p>
                <?php endif; ?>

                <?php if ($rol === "Cliente"): ?>
                  <form method="post">
<?= campoCsrf() ?>
                    <input type="hidden" name="id_producto" value="<?= (int) $p["id_producto"] ?>">
                    <button type="submit" class="btn btn-madera btn-sm w-100" <?= $hayStock ? "" : "disabled" ?>>
                      Agregar a cotización
                    </button>
                  </form>
                <?php elseif ($rol === ""): ?>
                  <a class="btn btn-outline-dark btn-sm w-100" href="login.php">Inicia sesión para cotizar</a>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

    <?php endif; ?>
  </section>
</div>

<?php require "includes/pie.php"; ?>