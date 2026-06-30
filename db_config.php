<?php
/**
 * StudentFlow - Configurare Conexiune Bază de Date locală MySQL
 * Versiune corectată pentru compatibilitate 100% cu porturile locale (3306 / 3307)
 * și algoritm de conectare directă prioritară.
 */

$db_name = 'studentflow_db';
$user    = 'root';
$charset = 'utf8mb4';

$conn = null;
$conexiune_reusita = false;
$erori_conexiune = [];

// Lista de scenarii posibile pe serverele locale (XAMPP, Laragon, MAMP)
$scenarii = [
    ['host' => '127.0.0.1', 'port' => '3307', 'pass' => ''],      // XAMPP Port 3307, Fără Parolă
    ['host' => '127.0.0.1', 'port' => '3307', 'pass' => 'root'],  // XAMPP Port 3307, Parolă 'root'
    ['host' => '127.0.0.1', 'port' => '3306', 'pass' => ''],      // Port standard 3306, Fără Parolă
    ['host' => '127.0.0.1', 'port' => '3306', 'pass' => 'root'],  // Port standard 3306, Parolă 'root'
    ['host' => 'localhost', 'port' => '3306', 'pass' => ''],      // Localhost standard, Fără Parolă
    ['host' => 'localhost', 'port' => '3306', 'pass' => 'root']   // Localhost standard, Parolă 'root'
];

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

// PASUL 1: Încercăm conectarea directă la baza de date existentă (evită erorile de privilegii la nivel global)
foreach ($scenarii as $scenariu) {
    try {
        $dsn = "mysql:host=" . $scenariu['host'] . ";port=" . $scenariu['port'] . ";dbname=" . $db_name . ";charset=" . $charset;
        $conn = new PDO($dsn, $user, $scenariu['pass'], $options);
        $conexiune_reusita = true;
        break; // Succes! Oprim căutarea.
    } catch (PDOException $e) {
        // Dacă baza de date nu există (Eroare 1049), încercăm să o creăm pe acest port funcțional
        if ($e->getCode() == 1049) {
            try {
                $dsn_no_db = "mysql:host=" . $scenariu['host'] . ";port=" . $scenariu['port'] . ";charset=" . $charset;
                $test_conn = new PDO($dsn_no_db, $user, $scenariu['pass'], $options);
                $test_conn->exec("CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                
                // Reconectare după crearea cu succes
                $conn = new PDO($dsn, $user, $scenariu['pass'], $options);
                $conexiune_reusita = true;
                break;
            } catch (PDOException $ex) {
                $erori_conexiune[] = "Port " . $scenariu['port'] . " a eșuat la creare DB: " . $ex->getMessage();
            }
        } else {
            $erori_conexiune[] = "Port " . $scenariu['port'] . " (parola '" . $scenariu['pass'] . "') a eșuat: " . $e->getMessage();
        }
    }
}

// PASUL 2: Returnăm eroare structurată doar dacă niciun scenariu nu a putut stabili conexiunea
if (!$conexiune_reusita || !$conn) {
    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'error',
        'message' => 'Conexiunea la MySQL a eșuat! Asigură-te că serverul MySQL (XAMPP/MAMP/Laragon) este pornit.',
        'detalii_erori' => $erori_conexiune
    ]);
    exit;
}
?>