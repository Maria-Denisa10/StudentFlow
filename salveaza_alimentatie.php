<?php
/**
 * StudentFlow - Salvarea tabelului de alimentație în baza de date
 * Această versiune include funcții avansate de raportare a erorilor pentru depanare.
 */

// Activăm afișarea tuturor erorilor PHP direct în browser / consolă pentru a depana ușor în VS Code
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'db_config.php';

// Setăm antetul de răspuns ca JSON pentru o comunicare corectă cu JavaScript-ul
header('Content-Type: application/json');

// Simulare autentificare: dacă nu există un utilizator logat în sesiune,
// folosim ID-ul 1 (contul admin implicit verificat ca existent în baza de date)
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1; 
}

// Citim datele JSON trimise din JavaScript (cu fetch)
$json_data = file_get_contents("php://input");
$tabel_alimente = json_decode($json_data, true);

// Debugger în caz de erori la decodificare: salvăm local un fișier temporar dacă payload-ul este invalid
if (empty($tabel_alimente)) {
    if (!empty($_POST)) {
        $tabel_alimente = $_POST;
    } else {
        // Scriem un log de sistem în caz de eroare de payload în folderul proiectului
        file_put_contents('debug_log.txt', "Data primirii: " . date('Y-m-d H:i:s') . "\nPayload brut primit: " . var_export($json_data, true) . "\n", FILE_APPEND);
    }
}

// Ne asigurăm că variabila de conexiune $conn este declarată și validă din db_config.php
if (!isset($conn) || $conn === null) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Variabila de conexiune la baza de date ($conn) este nedefinită sau nulă în salvare.'
    ]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($tabel_alimente)) {
    try {
        $user_id = $_SESSION['user_id'];
        $data_salvare = date('Y-m-d'); // Salvăm data curentă (An-Lună-Zi)

        // Începem o tranzacție SQL pentru a ne asigura că toate datele se salvează corect sau deloc
        $conn->beginTransaction();

        // Ștergem înregistrările anterioare din ziua curentă pentru acest utilizator
        // Astfel evităm duplicarea datelor dacă studentul apasă de mai multe ori pe „Salvează” în aceeași zi
        $delete_sql = "DELETE FROM alimentatie_log WHERE user_id = :user_id AND data_salvare = :data_salvare";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->execute([
            ':user_id' => $user_id,
            ':data_salvare' => $data_salvare
        ]);

        // Pregătim inserarea rândurilor primite din tabelul din pagină
        $insert_sql = "INSERT INTO alimentatie_log (user_id, data_salvare, tip_masa, alimente, ora, calorii, este_bifat, este_apa) 
                       VALUES (:user_id, :data_salvare, :tip_masa, :alimente, :ora, :calorii, :este_bifat, :este_apa)";
        $insert_stmt = $conn->prepare($insert_sql);

        // Inserăm rând pe rând fiecare masă/pahar de apă din tabelul HTML
        foreach ($tabel_alimente as $rand) {
            // Validăm existența cheilor necesare în fiecare rând trimis din JavaScript
            $tip = isset($rand['tip']) ? trim($rand['tip']) : 'Nedefinit';
            $alimente = isset($rand['alimente']) ? trim($rand['alimente']) : '';
            $ora = isset($rand['ora']) ? trim($rand['ora']) : '12:00';
            $calorii = isset($rand['calorii']) ? intval($rand['calorii']) : 0;
            $done = isset($rand['done']) && ($rand['done'] === true || $rand['done'] == 1) ? 1 : 0;
            $isWater = isset($rand['isWater']) && ($rand['isWater'] === true || $rand['isWater'] == 1) ? 1 : 0;

            $insert_stmt->execute([
                ':user_id' => $user_id,
                ':data_salvare' => $data_salvare,
                ':tip_masa' => $tip,
                ':alimente' => $alimente,
                ':ora' => $ora,
                ':calorii' => $calorii,
                ':este_bifat' => $done,
                ':este_apa' => $isWater
            ]);
        }

        // Confirmăm tranzacția în baza de date
        $conn->commit();

        echo json_encode([
            'status' => 'success',
            'message' => 'Jurnalul tău de alimentație a fost salvat cu succes în baza de date!'
        ]);

    } catch (PDOException $e) {
        // În caz de eroare, anulăm modificările făcute în această sesiune de salvare
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        echo json_encode([
            'status' => 'error',
            'message' => 'A apărut o eroare la salvarea datelor în baza de date: ' . $e->getMessage()
        ]);
    }
} else {
    // Adăugăm detalii adiționale în răspuns pentru a înțelege de ce nu s-a validat cererea
    $debug_info = "Metoda cererii: " . $_SERVER['REQUEST_METHOD'] . " | Date primite: " . (empty($tabel_alimente) ? 'Gole' : 'Prezente');
    echo json_encode([
        'status' => 'error',
        'message' => 'Cerere invalidă sau date goale. Verifică consola browserului!',
        'debug' => $debug_info
    ]);
}
?>