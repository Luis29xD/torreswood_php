<?php
/* ============================================================
   CATEGORIAS.PHP — crear y renombrar categorías (solo administrador)
   Una categoría con productos no se puede borrar: se renombra.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Administrador"]);

$errores = [];
$nombre  = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $accion = $_POST["accion"] ?? "";

    /* ---------- CREAR ---------- */
    if ($accion === "crear") {
        $nombre = trim($_POST["nombre"] ?? "");

        if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 100) {
            $errores[] = "El nombre de la categoría debe tener entre 3 y 100 letras.";
        } else {
            $stmt = $pdo->prepare("SELECT id_categoria FROM Categoria WHERE nombre = :n");
            $stmt->execute([":n" => $nombre]);
            if ($stmt->fetch() !== false) {
                $errores[] = "Esa categoría ya existe.";
            }
        }
        if (count($errores) === 0) {
            $pdo->prepare("INSERT INTO Categoria (nombre) VALUES (:n)")->execute([":n" => $nombre]);
            header("Location: categorias.php?creada=1");
            exit;
        }
    }

    /* ---------- RENOMBRAR ---------- */
    if ($accion === "renombrar") {
        $id     = (int) ($_POST["id_categoria"] ?? 0);
        $nuevo  = trim($_POST["nombre"] ?? "");

        if (mb_strlen($nuevo) < 3 || mb_strlen($nuevo) > 100) {
            $errores[] = "El nombre de la categoría debe tener entre 3 y 100 letras.";
        } else {
            $stmt = $pdo->prepare("SELECT id_categoria FROM Categoria WHERE nombre = :n AND id_categoria <> :id");
            $stmt->execute([":n" => $nuevo, ":id" => $id]);
            if ($stmt->fetch() !== false) {
                $errores[] = "Ya existe otra categoría con ese nombre.";
            }
        }
        if (count($errores) === 0) {
            $pdo->prepare("UPDATE Categoria SET nombre = :n WHERE id_categoria = :id")->execute([":n" => $nuevo, ":id" => $id]);
            header("Location: categorias.php?renombrada=1");
            exit;
        }
    }

    /* ---------- ELIMINAR (solo si no tiene productos) ---------- */
    if ($accion === "eliminar") {
        $id = (int) ($_POST["id_categoria"] ?? 0);

        $stmt = $pdo->prepare("SELECT COUNT(*) AS n FROM ProductoMadera WHERE id_categoria = :id");
        $stmt->execute([":id" => $id]);
        if ($stmt->fetch()["n"] > 0) {
            $errores[] = "No se puede eliminar: la categoría tiene productos. Renómbrala si quieres cambiarla.";
        } else {
            $pdo->prepare("DELETE FROM Categoria WHERE id_categoria = :id")->execute([":id" => $id]);
            header("Location: categorias.php?eliminada=1");
            exit;
        }
    }
}

$categorias = $pdo->query("SELECT c.id_categoria, c.nombre, COUNT(p.id_producto) AS productos
                           FROM Categoria c
                           LEFT JOIN ProductoMadera p ON p.id_categoria = c.id_categoria
                           GROUP BY c.id_categoria, c.nombre
                           ORDER BY c.nombre")->fetchAll();

$titulo = "Categorías";
require "includes/encabezado.php";
?>

<div class="row">
  <?php require "includes/menu_admin.php"; ?>

  <section class="col-md-10">
    <h1 class="h4">Categorías</h1>

    <?php if (isset($_GET["creada"])): ?>
      <p class="text-success">Categoría creada.</p>
    <?php elseif (isset($_GET["renombrada"])): ?>
      <p class="text-success">Categoría actualizada.</p>
    <?php elseif (isset($_GET["eliminada"])): ?>
      <p class="text-success">Categoría eliminada.</p>
    <?php endif; ?>

    <?php if (count($errores) > 0): ?>
      <ul class="text-danger">
        <?php foreach ($errores as $error): ?><li><?= htmlspecialchars($error) ?></li><?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <div class="row g-3">
      <div class="col-lg-8">
        <div class="caja table-responsive">
          <table class="table align-middle mb-0">
            <thead><tr><th>Nombre</th><th>Productos</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($categorias as $c): ?>
                <tr>
                  <td>
                    <form method="post" class="d-flex gap-1">
                      <?= campoCsrf() ?>
                      <input type="hidden" name="accion" value="renombrar">
                      <input type="hidden" name="id_categoria" value="<?= (int) $c["id_categoria"] ?>">
                      <input type="text" name="nombre" class="form-control form-control-sm" value="<?= htmlspecialchars($c["nombre"]) ?>" required>
                      <button type="submit" class="btn btn-sm btn-outline-dark">Guardar</button>
                    </form>
                  </td>
                  <td><?= (int) $c["productos"] ?></td>
                  <td>
                    <?php if ($c["productos"] == 0): ?>
                      <form method="post">
                        <?= campoCsrf() ?>
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id_categoria" value="<?= (int) $c["id_categoria"] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="col-lg-4">
        <form method="post" class="caja">
          <?= campoCsrf() ?>
          <h2 class="h5">Nueva categoría</h2>
          <input type="hidden" name="accion" value="crear">
          <label for="nombre" class="form-label">Nombre</label>
          <input type="text" id="nombre" name="nombre" class="form-control mb-3" value="<?= htmlspecialchars($nombre) ?>" placeholder="Ej. Duela" required>
          <button type="submit" class="btn btn-madera w-100">Crear categoría</button>
        </form>
      </div>
    </div>
  </section>
</div>

<?php require "includes/pie.php"; ?>
