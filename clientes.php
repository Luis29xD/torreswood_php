<?php
/* ============================================================
   CLIENTES.PHP — seguimiento de clientes (vendedor y administrador)
   Cuántas cotizaciones ha hecho cada uno y cuánto ha comprado.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Vendedor", "Administrador"]);

$buscar = trim($_GET["buscar"] ?? "");

$sql = "SELECT u.id_usuario, u.nombre, u.correo, u.telefono, u.activo,
               COUNT(c.id_cotizacion) AS cotizaciones,
               COALESCE(SUM(CASE WHEN c.estado IN ('Aprobada', 'En preparación', 'Lista') THEN c.total END), 0) AS comprado
        FROM Usuario u
        JOIN Rol r ON r.id_rol = u.id_rol AND r.nombre = 'Cliente'
        LEFT JOIN Cotizacion c ON c.id_usuario = u.id_usuario";
$parametros = [];

if ($buscar !== "") {
    $sql .= " WHERE (u.nombre LIKE :b1 OR u.correo LIKE :b2)";
    $parametros[":b1"] = "%" . $buscar . "%";
    $parametros[":b2"] = "%" . $buscar . "%";
}
$sql .= " GROUP BY u.id_usuario, u.nombre, u.correo, u.telefono, u.activo ORDER BY u.nombre";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);
$clientes = $stmt->fetchAll();

$titulo = "Clientes";
require "includes/encabezado.php";
?>

<div class="row">
  <?php require "includes/menu_admin.php"; ?>

  <section class="col-md-10">
    <h1 class="h4">Clientes</h1>

    <form method="get" class="row g-2 mb-3">
      <div class="col-md-6">
        <input type="text" name="buscar" class="form-control" placeholder="Buscar por nombre o correo" value="<?= htmlspecialchars($buscar) ?>">
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-madera w-100">Buscar</button>
      </div>
    </form>

    <div class="caja table-responsive">
      <?php if (count($clientes) === 0): ?>
        <p class="mb-0">No hay clientes con ese filtro.</p>
      <?php else: ?>
        <table class="table align-middle mb-0">
          <thead><tr><th>Cliente</th><th>Teléfono</th><th>Cotizaciones</th><th>Total comprado</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($clientes as $c): ?>
              <?php
                $tel = preg_replace("/\D/", "", $c["telefono"]);
                if (strlen($tel) === 10) { $tel = "52" . $tel; }      // 52 = México
              ?>
              <tr class="<?= ($c["activo"] == 0) ? "fila-oculta" : "" ?>">
                <td>
                  <?= htmlspecialchars($c["nombre"]) ?><?= ($c["activo"] == 0) ? " (inactivo)" : "" ?><br>
                  <small class="text-muted"><?= htmlspecialchars($c["correo"]) ?></small>
                </td>
                <td><?= htmlspecialchars($c["telefono"]) ?></td>
                <td><?= (int) $c["cotizaciones"] ?></td>
                <td>$<?= number_format($c["comprado"], 2) ?></td>
                <td>
                  <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener"
                     href="https://wa.me/<?= $tel ?>?text=<?= urlencode("Hola, le escribimos del Aserradero Torres.") ?>">WhatsApp</a>
                  <a class="btn btn-sm btn-outline-dark" href="gestionAdmin.php?estado=&buscar_cliente=<?= urlencode($c["nombre"]) ?>">Cotizaciones</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <p class="small text-muted">"Total comprado" suma las cotizaciones aprobadas, en preparación o listas.</p>
  </section>
</div>

<?php require "includes/pie.php"; ?>
