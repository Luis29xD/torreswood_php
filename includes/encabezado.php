<?php
/* INCLUDES/ENCABEZADO.PHP — <head> y barra de navegación de todas las páginas.
   Antes de pedirlo, cada página define $titulo. */
$rol = $_SESSION["rol"] ?? "";                  // "" = visitante
$enCotizacion = count($_SESSION["cotizacion"] ?? []);
$paginaActual = basename($_SERVER["SCRIPT_NAME"]);

// Marca con "active" el enlace de la página donde estamos
function navActivo($archivo) {
    global $paginaActual;
    return ($paginaActual === $archivo) ? " active" : "";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>TorresWood - <?= htmlspecialchars($titulo) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/estilos.css">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark encabezado no-imprimir">
  <div class="container">
    <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="index.php">
      <img src="imagenes/logo.svg" alt="" width="38" height="38">
      TorresWood Aserradero
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal"
            aria-controls="menuPrincipal" aria-expanded="false" aria-label="Abrir menú">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="menuPrincipal">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item"><a class="nav-link<?= navActivo("index.php") ?>" href="index.php">Inicio</a></li>
        <li class="nav-item"><a class="nav-link<?= navActivo("catalogo.php") ?>" href="catalogo.php">Productos</a></li>
        <li class="nav-item"><a class="nav-link<?= navActivo("nosotros.php") ?>" href="nosotros.php">Nosotros</a></li>
      </ul>

      <div class="d-flex flex-wrap align-items-center gap-2">
        <?php if ($rol === "Cliente"): ?>
          <a class="btn btn-light btn-sm" href="cotizacion.php">Mi cotización (<?= $enCotizacion ?>)</a>
          <a class="btn btn-light btn-sm" href="historial.php">Mi cuenta</a>
        <?php elseif ($rol === "Vendedor" || $rol === "Administrador"): ?>
          <a class="btn btn-warning btn-sm" href="panel.php">Panel</a>
        <?php else: ?>
          <a class="btn btn-light btn-sm" href="login.php">Mi cuenta</a>
        <?php endif; ?>

        <?php if ($rol !== ""): ?>
          <span class="text-white small">Hola, <?= htmlspecialchars($_SESSION["nombre"]) ?></span>
          <form method="post" action="salir.php" class="d-inline">
            <?= campoCsrf() ?>
            <button type="submit" class="btn btn-outline-light btn-sm">Salir</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<main class="container my-4">
