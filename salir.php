<?php
/* SALIR.PHP — cierra la sesión y regresa al inicio (solo por POST, con token CSRF) */
require "includes/funciones.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: index.php");      // por enlace directo no se cierra la sesión
    exit;
}

$_SESSION = [];                          // vacía los datos de la sesión
if (ini_get("session.use_cookies")) {    // y borra también la cookie en el navegador
    $c = session_get_cookie_params();
    setcookie(session_name(), "", time() - 42000, $c["path"], $c["domain"], $c["secure"], $c["httponly"]);
}
session_destroy();
header("Location: index.php?salio=1");
exit;
