<?php
/* ============================================================
   PRINCIPAL.PHP — página de bienvenida (la ven todos los roles)
   Banner, productos destacados por categoría y acceso al catálogo.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

$rol = $_SESSION["rol"] ?? "";

// Una tarjeta por categoría: su foto (si alguna ya tiene), el precio más bajo y cuántos productos hay
$categorias = $pdo->query("SELECT c.id_categoria, c.nombre,
        (SELECT p.imagen FROM ProductoMadera p
          WHERE p.id_categoria = c.id_categoria AND p.estado = 'Activo' AND p.imagen IS NOT NULL AND p.imagen <> ''
          ORDER BY p.id_producto LIMIT 1) AS imagen,
        (SELECT MIN(p.precio) FROM ProductoMadera p
          WHERE p.id_categoria = c.id_categoria AND p.estado = 'Activo') AS desde,
        (SELECT COUNT(*) FROM ProductoMadera p
          WHERE p.id_categoria = c.id_categoria AND p.estado = 'Activo') AS total
    FROM Categoria c
    ORDER BY c.id_categoria")->fetchAll();

$titulo = "Inicio";
require "includes/encabezado.php";
?>

<section class="hero">
  <h1 class="display-6">Madera de calidad para tus proyectos</h1>
  <p class="mb-3">
    <?php if ($rol === "Cliente"): ?>
      Hola, <?= htmlspecialchars($_SESSION["nombre"]) ?>. Elige tus piezas y envía tu solicitud de cotización.
    <?php else: ?>
      Tablas, polines y vigas de Aserradero Torres, en Aporo, Michoacán. Consulta precios y existencias.
    <?php endif; ?>
  </p>
  <a class="btn btn-light" href="catalogo.php">Ver catálogo</a>
  <?php if ($rol === ""): ?>
    <a class="btn btn-outline-light" href="registro.php">Crear cuenta para cotizar</a>
  <?php elseif ($rol === "Cliente"): ?>
    <a class="btn btn-outline-light" href="historial.php">Mis cotizaciones</a>
  <?php else: ?>
    <a class="btn btn-outline-light" href="panel.php">Ir al panel</a>
  <?php endif; ?>
</section>

<h2 class="h4 mb-3">Nuestros productos</h2>

<div class="row g-3 mb-4">
  <?php foreach ($categorias as $c): ?>
    <div class="col-sm-6 col-lg-4">
      <article class="tarjeta-producto">
        <?php if (!empty($c["imagen"])): ?>
          <img src="imagenes/<?= htmlspecialchars($c["imagen"]) ?>" alt="<?= htmlspecialchars($c["nombre"]) ?> de madera" class="imagen-categoria">
        <?php else: ?>
          <div class="imagen-categoria"></div>
        <?php endif; ?>
        <div class="p-3">
          <h3 class="h5"><?= htmlspecialchars($c["nombre"]) ?></h3>
          <?php if ($c["total"] > 0): ?>
            <p class="mb-2"><?= (int) $c["total"] ?> producto(s) · desde $<?= number_format($c["desde"], 2) ?> por pieza</p>
          <?php else: ?>
            <p class="mb-2">Consulta disponibilidad con nosotros.</p>
          <?php endif; ?>
          <a class="btn btn-madera btn-sm" href="catalogo.php?categoria=<?= (int) $c["id_categoria"] ?>">Ver catálogo</a>
        </div>
      </article>
    </div>
  <?php endforeach; ?>
</div>

<?php require "includes/pie.php"; ?>
