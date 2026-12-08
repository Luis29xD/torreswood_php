<?php
/* INCLUDES/MENU_ADMIN.PHP — menú lateral del personal (vendedor y administrador) */
$esAdmin  = ($_SESSION["rol"] === "Administrador");
$actual   = basename($_SERVER["SCRIPT_NAME"]);
function enlaceMenu($archivo, $texto, $actual) {
    $clase = ($archivo === $actual) ? ' class="activo"' : '';
    echo '<a href="' . $archivo . '"' . $clase . '>' . $texto . '</a>';
}
?>
<aside class="col-md-2 mb-4 no-imprimir">
  <div class="menu-lateral">
    <?php
    enlaceMenu("panel.php", "Inicio", $actual);
    if ($esAdmin) { enlaceMenu("producto.php", "Productos", $actual); }
    if ($esAdmin) { enlaceMenu("categorias.php", "Categorías", $actual); }
    enlaceMenu("gestionAdmin.php", "Cotizaciones", $actual);
    enlaceMenu("ventas.php", "Ventas", $actual);
    enlaceMenu("clientes.php", "Clientes", $actual);
    enlaceMenu("inventario.php", "Inventario", $actual);
    if ($esAdmin) { enlaceMenu("reportes.php", "Reportes", $actual); }
    if ($esAdmin) { enlaceMenu("usuarios.php", "Usuarios", $actual); }
    ?>
  </div>
</aside>
