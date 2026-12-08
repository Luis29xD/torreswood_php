<?php
/* ============================================================
   INDEX.PHP — INICIO DE SESIÓN (clientes, vendedor y administrador)
   El mismo formulario sirve para todos; el rol (tabla Rol) decide
   a qué página se manda a cada quien (cliente: principal.php; personal: panel.php).
   ============================================================ */
require "includes/conexion.php";
require "includes/funciones.php";

// Si ya inició sesión, no tiene caso mostrar el formulario
if (isset($_SESSION["id_usuario"])) {
    header("Location: " . paginaInicioDeRol($_SESSION["rol"]));
    exit;
}

$errores = [];
$correo  = "";
$ip      = $_SERVER["REMOTE_ADDR"] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $correo     = trim($_POST["correo"] ?? "");
    $contrasena = $_POST["contrasena"] ?? "";

    // Buscamos al usuario por su correo, junto con el nombre de su rol
    $stmt = $pdo->prepare("SELECT u.id_usuario, u.nombre, u.contrasena, u.activo, r.nombre AS rol
                           FROM Usuario u
                           JOIN Rol r ON r.id_rol = u.id_rol
                           WHERE u.correo = :correo");
    $stmt->execute([":correo" => $correo]);
    $usuario = $stmt->fetch();

    // password_verify compara lo escrito contra el hash guardado en la BD
    if (loginBloqueado($pdo, $correo, $ip)) {
        $errores[] = "Demasiados intentos fallidos. Espera 10 minutos e inténtalo de nuevo.";
    } elseif ($usuario === false || !password_verify($contrasena, $usuario["contrasena"])) {
        registrarIntentoFallido($pdo, $correo, $ip);
        $errores[] = "Correo o contraseña incorrectos.";
    } elseif ($usuario["activo"] == 0) {
        $errores[] = "Tu cuenta está desactivada. Contacta al administrador.";
    } else {
        limpiarIntentos($pdo, $correo);
        session_regenerate_id(true);                 // nuevo id de sesión por seguridad
        $_SESSION["id_usuario"] = (int) $usuario["id_usuario"];
        $_SESSION["nombre"]     = $usuario["nombre"];
        $_SESSION["rol"]        = $usuario["rol"];

        // Cada rol va a su pantalla
        header("Location: " . paginaInicioDeRol($usuario["rol"]));
        exit;
    }
}

$titulo = "Iniciar sesión";
require "includes/encabezado.php";
?>

<div class="caja mx-auto" style="max-width:420px">
  <h1 class="h4 text-center">Iniciar sesión</h1>

  <?php if (isset($_GET["salio"])): ?>
    <p class="text-success text-center">Cerraste sesión correctamente.</p>
  <?php endif; ?>
  <?php if (isset($_GET["registrado"])): ?>
    <p class="text-success text-center">Cuenta creada. Ya puedes iniciar sesión.</p>
  <?php endif; ?>

  <?php if (count($errores) > 0): ?>
    <ul class="text-danger">
      <?php foreach ($errores as $error): ?>
        <li><?= $error ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <form method="post">
<?= campoCsrf() ?>
    <label for="correo" class="form-label">Correo electrónico</label>
    <input type="email" id="correo" name="correo" class="form-control mb-2"
           value="<?= htmlspecialchars($correo) ?>" required>

    <label for="contrasena" class="form-label">Contraseña</label>
    <input type="password" id="contrasena" name="contrasena" class="form-control mb-3" required>

    <button type="submit" class="btn btn-madera w-100">Iniciar sesión</button>
  </form>

  <p class="text-center small mt-3 mb-1"><a href="recuperar.php">¿Olvidaste tu contraseña?</a></p>
  <p class="text-center small mb-1">¿No tienes cuenta? <a href="registro.php">Crear cuenta</a></p>
  <p class="text-center small mb-0"><a href="index.php">Continuar como visitante</a></p>
</div>

<?php require "includes/pie.php"; ?>
