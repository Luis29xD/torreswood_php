<?php
/* ============================================================
   USUARIOS.PHP — crear usuarios, asignar roles y desactivar (solo administrador)
   HU-18, HU-19 y HU-20. Los usuarios no se borran: se desactivan.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

exigirRol(["Administrador"]);

$errores  = [];
$nombre   = "";
$correo   = "";
$telefono = "";
$idRol    = 0;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $accion = $_POST["accion"] ?? "";

    /* ---------- CREAR USUARIO ---------- */
    if ($accion === "crear") {

        $nombre     = trim($_POST["nombre"]   ?? "");
        $correo     = trim($_POST["correo"]   ?? "");
        $telefono   = trim($_POST["telefono"] ?? "");
        $contrasena = $_POST["contrasena"] ?? "";
        $idRol      = (int) ($_POST["id_rol"] ?? 0);

        // Reutilizamos la validación del registro (el aviso de privacidad no aplica aquí)
        $errores = validarRegistro($nombre, $correo, $telefono, $contrasena, true);

        if ($idRol < 1) {
            $errores[] = "Elige un rol.";
        }

        if (count($errores) === 0) {
            $stmt = $pdo->prepare("SELECT id_usuario FROM Usuario WHERE correo = :correo");
            $stmt->execute([":correo" => $correo]);
            if ($stmt->fetch() !== false) {
                $errores[] = "Ese correo ya está registrado.";
            }
        }

        if (count($errores) === 0) {
            $sql = "INSERT INTO Usuario (nombre, correo, contrasena, telefono, id_rol)
                    VALUES (:nombre, :correo, :contrasena, :telefono, :id_rol)";
            $pdo->prepare($sql)->execute([
                ":nombre"     => $nombre,
                ":correo"     => $correo,
                ":contrasena" => password_hash($contrasena, PASSWORD_DEFAULT),
                ":telefono"   => $telefono,
                ":id_rol"     => $idRol,
            ]);
            header("Location: usuarios.php?creado=1");
            exit;
        }
    }

    /* ---------- CAMBIAR ROL ---------- */
    if ($accion === "rol") {
        $idUsuario = (int) ($_POST["id_usuario"] ?? 0);
        $nuevoRol  = (int) ($_POST["id_rol"] ?? 0);

        if ($idUsuario === $_SESSION["id_usuario"]) {
            $errores[] = "No puedes cambiar tu propio rol.";
        } else {
            $stmt = $pdo->prepare("UPDATE Usuario SET id_rol = :rol WHERE id_usuario = :id");
            $stmt->execute([":rol" => $nuevoRol, ":id" => $idUsuario]);
            header("Location: usuarios.php?rol=1");
            exit;
        }
    }

    /* ---------- RESTABLECER CONTRASEÑA (para quien olvidó la suya) ---------- */
    if ($accion === "clave") {
        $idUsuario = (int) ($_POST["id_usuario"] ?? 0);
        $nueva     = $_POST["nueva"] ?? "";

        if (strlen($nueva) < 6) {
            $errores[] = "La contraseña debe tener al menos 6 caracteres.";
        } else {
            $stmt = $pdo->prepare("UPDATE Usuario SET contrasena = :hash WHERE id_usuario = :id");
            $stmt->execute([":hash" => password_hash($nueva, PASSWORD_DEFAULT), ":id" => $idUsuario]);
            header("Location: usuarios.php?clave=1");
            exit;
        }
    }

    /* ---------- ACTIVAR / DESACTIVAR ---------- */
    if ($accion === "alternar") {
        $idUsuario = (int) ($_POST["id_usuario"] ?? 0);

        if ($idUsuario === $_SESSION["id_usuario"]) {
            $errores[] = "No puedes desactivar tu propia cuenta.";
        } else {
            $stmt = $pdo->prepare("UPDATE Usuario SET activo = IF(activo = 1, 0, 1) WHERE id_usuario = :id");
            $stmt->execute([":id" => $idUsuario]);
            header("Location: usuarios.php?alternado=1");
            exit;
        }
    }
}

/* ---------- DATOS PARA LA PANTALLA ---------- */
$roles = $pdo->query("SELECT * FROM Rol ORDER BY id_rol")->fetchAll();

$usuarios = $pdo->query("SELECT u.id_usuario, u.nombre, u.correo, u.activo, u.id_rol, r.nombre AS rol
                         FROM Usuario u
                         JOIN Rol r ON r.id_rol = u.id_rol
                         ORDER BY u.id_usuario")->fetchAll();

$titulo = "Usuarios";
require "includes/encabezado.php";
?>

<div class="row">
  <?php require "includes/menu_admin.php"; ?>

  <section class="col-md-10">
    <h1 class="h4">Usuarios y roles</h1>

    <?php if (isset($_GET["creado"])): ?>
      <p class="text-success">Usuario creado.</p>
    <?php elseif (isset($_GET["rol"])): ?>
      <p class="text-success">Rol actualizado.</p>
    <?php elseif (isset($_GET["alternado"])): ?>
      <p class="text-success">Estado del usuario actualizado.</p>
    <?php elseif (isset($_GET["clave"])): ?>
      <p class="text-success">Contraseña restablecida. Entrégasela al usuario y pídele que no la comparta.</p>
    <?php endif; ?>

    <?php if (count($errores) > 0): ?>
      <ul class="text-danger">
        <?php foreach ($errores as $error): ?>
          <li><?= htmlspecialchars($error) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <div class="row g-3">

      <!-- Tabla de usuarios -->
      <div class="col-lg-8">
        <div class="caja table-responsive">
          <table class="table align-middle mb-0">
            <thead>
              <tr><th>Nombre</th><th>Rol</th><th>Estado</th><th>Contraseña nueva</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($usuarios as $u): ?>
                <?php $esYo = ($u["id_usuario"] == $_SESSION["id_usuario"]); ?>
                <tr class="<?= ($u["activo"] == 0) ? "fila-oculta" : "" ?>">
                  <td>
                    <?= htmlspecialchars($u["nombre"]) ?><br>
                    <small class="text-muted"><?= htmlspecialchars($u["correo"]) ?></small>
                  </td>
                  <td>
                    <form method="post" class="d-flex gap-1">
<?= campoCsrf() ?>
                      <input type="hidden" name="accion" value="rol">
                      <input type="hidden" name="id_usuario" value="<?= (int) $u["id_usuario"] ?>">
                      <select name="id_rol" class="form-select form-select-sm" <?= $esYo ? "disabled" : "" ?>>
                        <?php foreach ($roles as $r): ?>
                          <option value="<?= (int) $r["id_rol"] ?>" <?= ($r["id_rol"] == $u["id_rol"]) ? "selected" : "" ?>>
                            <?= htmlspecialchars($r["nombre"]) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <button type="submit" class="btn btn-sm btn-outline-dark" <?= $esYo ? "disabled" : "" ?>>Cambiar</button>
                    </form>
                  </td>
                  <td><?= ($u["activo"] == 1) ? "Activo" : "Inactivo" ?></td>
                  <td>
                    <form method="post" class="d-flex gap-1">
<?= campoCsrf() ?>
                      <input type="hidden" name="accion" value="clave">
                      <input type="hidden" name="id_usuario" value="<?= (int) $u["id_usuario"] ?>">
                      <input type="password" name="nueva" minlength="6" placeholder="Mínimo 6" class="form-control form-control-sm" style="width:120px" required>
                      <button type="submit" class="btn btn-sm btn-outline-dark">Restablecer</button>
                    </form>
                  </td>
                  <td>
                    <form method="post">
<?= campoCsrf() ?>
                      <input type="hidden" name="accion" value="alternar">
                      <input type="hidden" name="id_usuario" value="<?= (int) $u["id_usuario"] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-secondary" <?= $esYo ? "disabled" : "" ?>>
                        <?= ($u["activo"] == 1) ? "Desactivar" : "Activar" ?>
                      </button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Formulario para crear -->
      <div class="col-lg-4">
        <form method="post" class="caja">
<?= campoCsrf() ?>
          <h2 class="h5">Crear usuario</h2>
          <input type="hidden" name="accion" value="crear">

          <label for="nombre" class="form-label">Nombre completo</label>
          <input type="text" id="nombre" name="nombre" class="form-control mb-2" value="<?= htmlspecialchars($nombre) ?>" required>

          <label for="correo" class="form-label">Correo electrónico</label>
          <input type="email" id="correo" name="correo" class="form-control mb-2" value="<?= htmlspecialchars($correo) ?>" required>

          <label for="telefono" class="form-label">Teléfono (10 dígitos)</label>
          <input type="text" id="telefono" name="telefono" class="form-control mb-2" value="<?= htmlspecialchars($telefono) ?>" required>

          <label for="contrasena" class="form-label">Contraseña (mínimo 6)</label>
          <input type="password" id="contrasena" name="contrasena" class="form-control mb-2" required>

          <label for="id_rol" class="form-label">Rol</label>
          <select id="id_rol" name="id_rol" class="form-select mb-3">
            <?php foreach ($roles as $r): ?>
              <option value="<?= (int) $r["id_rol"] ?>" <?= ($r["id_rol"] == $idRol) ? "selected" : "" ?>>
                <?= htmlspecialchars($r["nombre"]) ?>
              </option>
            <?php endforeach; ?>
          </select>

          <button type="submit" class="btn btn-madera w-100">Crear usuario</button>
        </form>
      </div>
    </div>
  </section>
</div>

<?php require "includes/pie.php"; ?>
