<?php
/* ============================================================
   NOSOTROS.PHP — historia, ubicación y horarios (la ven todos los roles)
   El domicilio, teléfono y horarios se cambian en includes/funciones.php
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

$titulo = "Nosotros";
$mapa   = "https://www.google.com/maps/search/?api=1&query=" . urlencode(NEGOCIO_DOMICILIO);
require "includes/encabezado.php";
?>

<h1 class="h3 mb-3">Aserradero Torres</h1>

<div class="row g-3">
  <section class="col-lg-7">
    <div class="caja">
      <h2 class="h5">Quiénes somos</h2>
      <p>
        Aserradero Torres es un negocio de Aporo, Michoacán, dedicado al corte y la venta de madera.
        Atendemos a constructores, carpinteros y a cualquier persona que necesite madera para su proyecto.
      </p>
      <p class="mb-0">
        Hoy llevamos el inventario y las cotizaciones en este sitio, para darte precios y existencias al momento
        y atender tus solicitudes con más rapidez.
      </p>
    </div>

    <div class="caja">
      <h2 class="h5">Calidad de la madera</h2>
      <p class="mb-0">
        Vendemos tablas, polines y vigas de pino en distintas medidas. Cada pieza se revisa antes de entregarse,
        y en el catálogo ves el precio por pieza y cuántas hay disponibles.
      </p>
    </div>
  </section>

  <section class="col-lg-5">
    <div class="caja">
      <h2 class="h5">Dónde estamos</h2>
      <p class="mb-2"><?= NEGOCIO_DOMICILIO ?></p>
      <a class="btn btn-outline-dark btn-sm" target="_blank" rel="noopener" href="<?= htmlspecialchars($mapa) ?>">Cómo llegar</a>
    </div>

    <div class="caja">
      <h2 class="h5">Contacto</h2>
      <p class="mb-2">Teléfono: <strong><?= NEGOCIO_TELEFONO ?></strong></p>
      <a class="btn btn-sm text-white" style="background-color:#0f7a4d" target="_blank" rel="noopener"
         href="https://wa.me/<?= WHATSAPP ?>?text=<?= urlencode("Hola, quiero información sobre la madera de Aserradero Torres") ?>">Escribir por WhatsApp</a>
    </div>

    <div class="caja">
      <h2 class="h5">Horarios de atención</h2>
      <table class="table table-sm mb-0">
        <?php foreach (NEGOCIO_HORARIO as $dia => $horas): ?>
          <tr><td><?= htmlspecialchars($dia) ?></td><td class="text-end"><?= htmlspecialchars($horas) ?></td></tr>
        <?php endforeach; ?>
      </table>
    </div>
  </section>
</div>

<a class="btn btn-madera" href="catalogo.php">Ver catálogo</a>

<?php require "includes/pie.php"; ?>
