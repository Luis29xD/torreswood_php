<?php
/* ============================================================
   AVISO.PHP — aviso de privacidad (lo ve cualquier visitante)
   Texto base: revisarlo con el dueño antes de publicarlo.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

$titulo = "Aviso de privacidad";
require "includes/encabezado.php";
?>

<div class="caja mx-auto" style="max-width:800px">
  <h1 class="h4">Aviso de privacidad</h1>

  <h2 class="h6 mt-3">Quién es el responsable</h2>
  <p>Aserradero Torres, con domicilio en <?= NEGOCIO_DOMICILIO ?>, es responsable de los datos personales que recabamos en este sitio.</p>

  <h2 class="h6">Qué datos pedimos</h2>
  <p>Nombre completo, correo electrónico, teléfono, contraseña (se guarda cifrada) y la dirección de entrega que escribes en tus cotizaciones.</p>

  <h2 class="h6">Para qué los usamos</h2>
  <p>Para crear tu cuenta, atender tus solicitudes de cotización, contactarte sobre ellas (por teléfono o WhatsApp) y entregar tu pedido. No usamos tus datos para otros fines ni los vendemos o compartimos con terceros.</p>

  <h2 class="h6">Tus derechos</h2>
  <p>Puedes acceder a tus datos, corregirlos, cancelarlos u oponerte a su uso (derechos ARCO). Para ejercerlos, escríbenos o llámanos al <?= NEGOCIO_TELEFONO ?> o acude al domicilio indicado.</p>

  <h2 class="h6">Cambios a este aviso</h2>
  <p class="mb-0">Si el aviso cambia, publicaremos la nueva versión en esta misma página.</p>
</div>

<?php require "includes/pie.php"; ?>
