<?php
/* ============================================================
   INCLUDES/FUNCIONES.PHP — LO QUE COMPARTEN VARIAS PÁGINAS
   Sesión, reglas del negocio (fletes, estados), validaciones
   y cálculos de la cotización.
   ============================================================ */

date_default_timezone_set("America/Mexico_City");   // fechas de PHP = fechas de México
session_set_cookie_params(["httponly" => true, "samesite" => "Lax"]);   // la cookie no se lee desde JavaScript
session_start();   // arranca la sesión: aquí se guarda quién inició sesión y su cotización

const ZONAS = [                       // zonas de entrega y su flete estimado (RF-07)
    "Recoger en el aserradero" => 0,
    "Local"                    => 150,
    "Regional"                 => 350,
    "Foráneo"                  => 600,
];
// WhatsApp del aserradero (52 = México + los 10 dígitos). Cambiar si el número es otro.
const WHATSAPP = "527861271755";
// Datos del negocio (se usan en Nosotros, pie de página y Aviso de privacidad). Confirmar con el dueño.
const NEGOCIO_DOMICILIO = "Ramal a Arroyo Seco, Aporo, Michoacán";
const NEGOCIO_TELEFONO  = "786 127 1755";
const NEGOCIO_HORARIO   = ["Lunes a viernes" => "8:00 a 18:00", "Sábado" => "8:00 a 14:00", "Domingo" => "Cerrado"];
const ESTADOS_PRODUCTO   = ["Activo", "Oculto"];
const ESTADOS_COTIZACION = ["Pendiente", "Aprobada", "En preparación", "Lista", "Rechazada"];
const TIPOS_MOVIMIENTO   = ["Entrada", "Salida"];


/* ---------- SESIÓN Y PERMISOS (RF-09) ---------- */

// Si no hay sesión manda al inicio; si el rol no está permitido, detiene la página
function exigirRol(array $rolesPermitidos) {
    if (!isset($_SESSION["id_usuario"])) {
        header("Location: index.php");
        exit;
    }
    if (!in_array($_SESSION["rol"], $rolesPermitidos)) {
        die("No tienes permiso para ver esta página. <a href='index.php'>Volver al inicio</a>");
    }
}


/* ---------- PROTECCIÓN CSRF ---------- */
// Cada formulario POST lleva un token secreto; si no coincide con el de la sesión, se rechaza
function tokenCsrf() {
    if (empty($_SESSION["csrf"])) {
        $_SESSION["csrf"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf"];
}

function campoCsrf() {
    return '<input type="hidden" name="csrf" value="' . tokenCsrf() . '">';
}

function verificarCsrf() {
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        return;
    }
    $enviado = $_POST["csrf"] ?? "";
    if (!is_string($enviado) || !hash_equals($_SESSION["csrf"] ?? "", $enviado)) {
        http_response_code(400);
        die("Solicitud no válida (token de seguridad vencido). Recarga la página e inténtalo de nuevo. <a href='index.php'>Volver al inicio</a>");
    }
}


/* ---------- SESIÓN SIEMPRE ACTUAL ---------- */
// En cada petición volvemos a leer el rol y si la cuenta sigue activa.
// Así, si el administrador desactiva a alguien o le cambia el rol, aplica de inmediato.
function refrescarSesion($pdo) {
    $stmt = $pdo->prepare("SELECT u.nombre, u.activo, r.nombre AS rol
                           FROM Usuario u
                           JOIN Rol r ON r.id_rol = u.id_rol
                           WHERE u.id_usuario = :id");
    $stmt->execute([":id" => $_SESSION["id_usuario"]]);
    $u = $stmt->fetch();

    if ($u === false || $u["activo"] == 0) {
        unset($_SESSION["id_usuario"], $_SESSION["nombre"], $_SESSION["rol"], $_SESSION["cotizacion"]);
        return;
    }
    $_SESSION["nombre"] = $u["nombre"];
    $_SESSION["rol"]    = $u["rol"];
}

// A dónde manda cada rol después de iniciar sesión
function paginaInicioDeRol($rol) {
    return ($rol === "Cliente") ? "principal.php" : "panel.php";
}


/* ---------- LÍMITE DE INTENTOS DE LOGIN ---------- */
// 5 fallos por correo o 20 por IP en 10 minutos = bloqueo temporal
function loginBloqueado($pdo, $correo, $ip) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) AS n FROM IntentoLogin
                               WHERE correo = :correo AND fecha > (NOW() - INTERVAL 10 MINUTE)");
        $stmt->execute([":correo" => $correo]);
        if ($stmt->fetch()["n"] >= 5) {
            return true;
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) AS n FROM IntentoLogin
                               WHERE ip = :ip AND fecha > (NOW() - INTERVAL 10 MINUTE)");
        $stmt->execute([":ip" => $ip]);
        return $stmt->fetch()["n"] >= 20;
    } catch (PDOException $e) {
        error_log("IntentoLogin no disponible (¿falta bd/actualizacion.sql?): " . $e->getMessage());
        return false;
    }
}

function registrarIntentoFallido($pdo, $correo, $ip) {
    try {
        $pdo->prepare("INSERT INTO IntentoLogin (correo, ip, fecha) VALUES (:correo, :ip, NOW())")
            ->execute([":correo" => $correo, ":ip" => $ip]);
    } catch (PDOException $e) {
        error_log("No se pudo registrar el intento: " . $e->getMessage());
    }
}

function limpiarIntentos($pdo, $correo) {
    try {
        $pdo->prepare("DELETE FROM IntentoLogin WHERE correo = :correo OR fecha < (NOW() - INTERVAL 1 DAY)")
            ->execute([":correo" => $correo]);
    } catch (PDOException $e) {
        error_log("No se pudo limpiar intentos: " . $e->getMessage());
    }
}


/* ---------- CÁLCULOS DE LA COTIZACIÓN ---------- */

function calcularImporte($precio, $cantidad) {
    return $precio * $cantidad;
}

// Recibe las líneas de la cotización y suma sus importes
function calcularSubtotal(array $lineas) {
    $subtotal = 0;
    foreach ($lineas as $linea) {
        $subtotal = $subtotal + calcularImporte($linea["precio"], $linea["cantidad"]);
    }
    return $subtotal;
}

function calcularFlete($zona) {
    if (array_key_exists($zona, ZONAS)) {
        return ZONAS[$zona];
    }
    return 0;
}

// Convierte el carrito de la sesión [id_producto => cantidad] en líneas con datos de la BD
function cargarLineas($pdo, array $carrito) {
    $lineas = [];

    foreach ($carrito as $idProducto => $cantidad) {
        $stmt = $pdo->prepare("SELECT id_producto, tipo_madera, dimensiones, precio, stock_piezas
                               FROM ProductoMadera
                               WHERE id_producto = :id AND estado = 'Activo'");
        $stmt->execute([":id" => $idProducto]);
        $p = $stmt->fetch();

        if ($p !== false) {     // si el dueño ocultó el producto, ya no aparece
            $lineas[] = [
                "id_producto" => (int) $p["id_producto"],
                "nombre"      => $p["tipo_madera"] . " " . $p["dimensiones"],
                "precio"      => $p["precio"],
                "stock"       => (int) $p["stock_piezas"],
                "cantidad"    => (int) $cantidad,
            ];
        }
    }
    return $lineas;
}


/* ---------- VALIDACIONES (devuelven un arreglo de errores) ---------- */

function validarRegistro($nombre, $correo, $telefono, $contrasena, $aviso) {
    $errores = [];

    if (mb_strlen($nombre) < 3) {
        $errores[] = "El nombre debe tener al menos 3 letras.";
    }
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $errores[] = "Escribe un correo válido, por ejemplo ana@correo.com.";
    }
    if (!ctype_digit($telefono) || strlen($telefono) < 10) {
        $errores[] = "El teléfono debe tener 10 dígitos, sin espacios ni guiones.";
    }
    if (strlen($contrasena) < 6) {
        $errores[] = "La contraseña debe tener al menos 6 caracteres.";
    }
    if (!$aviso) {
        $errores[] = "Debes aceptar el aviso de privacidad.";
    }
    return $errores;
}

function validarProducto($tipo, $dimensiones, $precio, $stock, $minimo, $estado, $idCategoria) {
    $errores = [];

    if ($tipo === "" || $dimensiones === "") {
        $errores[] = "El tipo de madera y las dimensiones son obligatorios.";
    }
    if (!is_numeric($precio) || $precio < 0) {
        $errores[] = "El precio debe ser un número de 0 o más.";
    }
    if (!ctype_digit($stock)) {
        $errores[] = "El stock debe ser un número entero de 0 o más.";
    }
    if (!ctype_digit($minimo)) {
        $errores[] = "El stock mínimo debe ser un número entero de 0 o más.";
    }
    if (!in_array($estado, ESTADOS_PRODUCTO)) {
        $errores[] = "Elige un estado de la lista.";
    }
    if ($idCategoria < 1) {
        $errores[] = "Elige una categoría.";
    }
    return $errores;
}

// Revisa el archivo de imagen que subió el administrador (opcional)
function validarImagen($archivo) {
    $errores = [];
    $extensiones = ["jpg", "jpeg", "png", "webp"];

    if ($archivo["error"] !== UPLOAD_ERR_OK) {
        $errores[] = "No se pudo subir la imagen. Inténtalo de nuevo.";
        return $errores;
    }

    $extension = strtolower(pathinfo($archivo["name"], PATHINFO_EXTENSION));
    if (!in_array($extension, $extensiones)) {
        $errores[] = "La imagen debe ser JPG, PNG o WEBP.";
    }
    if ($archivo["size"] > 2 * 1024 * 1024) {
        $errores[] = "La imagen no debe pesar más de 2 MB.";
    }
    // No basta con la extensión: revisamos que el contenido sea de verdad una imagen
    if (count($errores) === 0 && @getimagesize($archivo["tmp_name"]) === false) {
        $errores[] = "El archivo no es una imagen válida.";
    }
    return $errores;
}

function validarMovimiento($idProducto, $tipo, $cantidad, $motivo) {
    $errores = [];

    if ($idProducto < 1) {
        $errores[] = "Elige un producto.";
    }
    if (!in_array($tipo, TIPOS_MOVIMIENTO)) {
        $errores[] = "Elige si es Entrada o Salida.";
    }
    if (!ctype_digit($cantidad) || $cantidad < 1) {
        $errores[] = "La cantidad debe ser un número entero mayor a 0.";
    }
    if (mb_strlen($motivo) < 3) {
        $errores[] = "Escribe el motivo del movimiento.";
    }
    return $errores;
}


/* ---------- SE EJECUTA EN TODAS LAS PÁGINAS ---------- */
verificarCsrf();                                              // rechaza POST sin token válido
if (isset($pdo) && isset($_SESSION["id_usuario"])) {
    refrescarSesion($pdo);                                    // rol y estado siempre actuales
}
