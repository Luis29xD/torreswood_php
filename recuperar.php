<?php
/* ============================================================
   RECUPERAR.PHP — "¿Olvidaste tu contraseña?"
   El sitio no envía correos: el aserradero restablece la clave
   desde Usuarios (administrador) y se la da al cliente.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

$titulo = "Recuperar contraseña";
require "includes/encabezado.php";
?>

<div class="caja mx-auto" style="max-width:480px">
  <h1 class="h4 text-center">¿Olvidaste tu contraseña?</h1>
  <p>Para proteger tu cuenta, el aserradero restablece la contraseña de forma manual.</p>
  <ol>
    <li>Escríbenos por WhatsApp o llámanos al <?= NEGOCIO_TELEFONO ?> con el correo de tu cuenta.</li>
    <li>Te daremos una contraseña temporal.</li>
    <li>Inicia sesión con ella.</li>
  </ol>
  <a class="btn btn-sm text-white w-100 mb-2" style="background-color:#0f7a4d" target="_blank" rel="noopener"
     href="https://wa.me/<?= WHATSAPP ?>?text=<?= urlencode("Hola, olvidé mi contraseña de TorresWood") ?>">Escribir por WhatsApp</a>
  <a class="btn btn-outline-dark btn-sm w-100" href="index.php">Volver a iniciar sesión</a>
</div>

<?php require "includes/pie.php"; ?>
