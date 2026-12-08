<?php
/* ============================================================
   REGISTRO.PHP — un visitante crea su cuenta de cliente
   Siempre se guarda con el rol Cliente.
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

// Quien ya tiene sesión no necesita crear otra cuenta
if (isset($_SESSION["id_usuario"])) {
    header("Location: " . paginaInicioDeRol($_SESSION["rol"]));
    exit;
}

$errores    = [];
$nombre     = "";
$correo     = "";
$telefono   = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nombre     = trim($_POST["nombre"]   ?? "");
    $correo     = trim($_POST["correo"]   ?? "");
    $telefono   = trim($_POST["telefono"] ?? "");
    $contrasena = $_POST["contrasena"] ?? "";
    $aviso      = isset($_POST["aviso_privacidad"]);     // la casilla marcada llega; desmarcada no

    $errores = validarRegistro($nombre, $correo, $telefono, $contrasena, $aviso);

    // Solo si lo anterior está bien, revisamos que el correo no exista ya
    if (count($errores) === 0) {
        $stmt = $pdo->prepare("SELECT id_usuario FROM Usuario WHERE correo = :correo");
        $stmt->execute([":correo" => $correo]);
        if ($stmt->fetch() !== false) {
            $errores[] = "Ese correo ya está registrado.";
        }
    }

    if (count($errores) === 0) {

        // Buscamos el id del rol Cliente
        $stmt = $pdo->prepare("SELECT id_rol FROM Rol WHERE nombre = 'Cliente'");
        $stmt->execute();
        $idRol = $stmt->fetch()["id_rol"];

        // password_hash guarda la contraseña cifrada (nunca la clave real)
        $hash = password_hash($contrasena, PASSWORD_DEFAULT);

        $sql = "INSERT INTO Usuario (nombre, correo, contrasena, telefono, id_rol)
                VALUES (:nombre, :correo, :contrasena, :telefono, :id_rol)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ":nombre"     => $nombre,
            ":correo"     => $correo,
            ":contrasena" => $hash,
            ":telefono"   => $telefono,
            ":id_rol"     => $idRol,
        ]);

        header("Location: index.php?registrado=1");
        exit;
    }
}

$titulo = "Crear cuenta";
require "includes/encabezado.php";
?>

<div class="caja mx-auto" style="max-width:420px">
  <h1 class="h4 text-center">Crear cuenta</h1>

  <?php if (count($errores) > 0): ?>
    <ul class="text-danger">
      <?php foreach ($errores as $error): ?>
        <li><?= $error ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <form method="post">
<?= campoCsrf() ?>
    <label for="nombre" class="form-label">Nombre completo</label>
    <input type="text" id="nombre" name="nombre" class="form-control mb-2" value="<?= htmlspecialchars($nombre) ?>" required>

    <label for="correo" class="form-label">Correo electrónico</label>
    <input type="email" id="correo" name="correo" class="form-control mb-2" value="<?= htmlspecialchars($correo) ?>" required>

    <label for="telefono" class="form-label">Teléfono (10 dígitos)</label>
    <input type="text" id="telefono" name="telefono" class="form-control mb-2" value="<?= htmlspecialchars($telefono) ?>" required>

    <label for="contrasena" class="form-label">Contraseña (mínimo 6 caracteres)</label>
    <input type="password" id="contrasena" name="contrasena" class="form-control mb-2" required>

    <label class="d-block mb-3">
      <input type="checkbox" name="aviso_privacidad"> Acepto el <a href="aviso.php" target="_blank" rel="noopener">aviso de privacidad</a>
    </label>

    <button type="submit" class="btn btn-madera w-100">Registrarme</button>
  </form>
  <p class="text-center small mt-3 mb-0">¿Ya tienes cuenta? <a href="index.php">Iniciar sesión</a></p>
</div>

<?php require "includes/pie.php"; ?>
