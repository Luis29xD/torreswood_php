<?php
/* ============================================================
   INCLUDES/CONEXION.PHP — conexión a MySQL con PDO
   Se pide con require en todas las páginas que usan la base de datos.
   Nos deja lista la variable $pdo.
   ============================================================ */

// Los datos que necesita PHP para llamar a MySQL:
$host = "localhost";    // dónde vive MySQL (en tu propia computadora)
$port = "3307";         // puerto configurado en tu panel de XAMPP
$bd   = "torreswood";   // el nombre de la base que creamos con torreswood.sql
$user = "root";         // el usuario de MySQL que trae XAMPP
$pass = "";             // XAMPP trae root SIN contraseña (solo sirve para practicar)

try {
    // DSN = una sola línea que describe la conexión (tipo, servidor, puerto, base y acentos)
    $dsn = "mysql:host=$host;port=$port;dbname=$bd;charset=utf8mb4";

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // los errores se lanzan como excepciones
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // las filas llegan como arreglo con nombres
    ]);

} catch (PDOException $e) {
    // El detalle técnico se guarda en el log de Apache, al usuario solo un mensaje claro
    error_log("Error de conexión: " . $e->getMessage());
    die("No se pudo conectar a la base de datos. Revisa que Apache y MySQL estén encendidos en XAMPP.");
}