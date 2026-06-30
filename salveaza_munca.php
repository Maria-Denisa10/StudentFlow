<?php
// Permite accesul din orice interfață front-end (Cross-Origin)
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Dacă este o cerere de tip OPTIONS (preflight), oprim execuția cu succes
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// --- CONFIGURARE ȘI CONECTARE BAZĂ DE DATE ---
$db_name = 'studentflow_db';
$user = 'root';

$pdo = null;
$conexiune_reusita = false;
$erori_conexiune = [];

// Lista de scenarii de încercare pentru serverul local (Port 3307 și Port standard 3306)
$scenarii = [
    ['host' => '127.0.0.1', 'port' => '3307', 'pass' => ''],      // XAMPP Port 3307, Fără Parolă (Cel mai probabil)
    ['host' => '127.0.0.1', 'port' => '3307', 'pass' => 'root'],  // XAMPP Port 3307, Parolă 'root'
    ['host' => '127.0.0.1', 'port' => '3306', 'pass' => ''],      // Port standard 3306, Fără Parolă
    ['host' => '127.0.0.1', 'port' => '3306', 'pass' => 'root']   // Port standard 3306, Parolă 'root'
];

foreach ($scenarii as $scenariu) {
    try {
        $dsn = "mysql:host=" . $scenariu['host'] . ";port=" . $scenariu['port'] . ";dbname=" . $db_name . ";charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $scenariu['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $conexiune_reusita = true;
        break; // Conectare reușită, oprim bucla
    } catch (PDOException $e) {
        $erori_conexiune[] = "Port " . $scenariu['port'] . " (parola '" . $scenariu['pass'] . "') a eșuat: " . $e->getMessage();
    }
}

if (!$conexiune_reusita) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Nu s-a putut realiza conexiunea la baza de date locală.",
        "detalii_erori" => $erori_conexiune
    ]);
    exit();
}

// --- LOGICA DE SALVARE DATE (PROCESARE MULTIPLE TASK-URI) ---
$input = json_decode(file_get_contents("php://input"), true);

if (!empty($input)) {
    try {
        // Preluăm metadatele trimise din JavaScript
        $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 1; // ID implicit de test sau sesiune activa
        $data_salvare = isset($input['data_salvare']) ? trim($input['data_salvare']) : date('Y-m-d');
        $created_at = isset($input['created_at']) ? trim($input['created_at']) : date('Y-m-d H:i:s');
        
        // Extragem lista de task-uri trimisă în array-ul "tasks"
        $tabel_taskuri = [];
        if (isset($input['tasks']) && is_array($input['tasks'])) {
            $tabel_taskuri = $input['tasks'];
        } else if (is_array($input)) {
            $tabel_taskuri = $input; // Fallback în caz că se trimite doar array-ul direct
        }

        // Începem o tranzacție PDO securizată
        $pdo->beginTransaction();

        // 1. Ștergem task-urile deja existente pentru această zi și utilizator (pentru a asigura sincronizarea fidelă a editărilor)
        $delete_sql = "DELETE FROM munca_log WHERE user_id = :user_id AND data_salvare = :data_salvare";
        $delete_stmt = $pdo->prepare($delete_sql);
        $delete_stmt->execute([
            ':user_id' => $user_id,
            ':data_salvare' => $data_salvare
        ]);

        // 2. Pregătim interogarea SQL pentru inserarea fiecărui task din listă
        $insert_sql = "INSERT INTO munca_log 
                (user_id, data_salvare, task_nume, descriere_detaliata, proiect, este_finalizat, prioritate, termen_limita, interval_orar, created_at) 
                VALUES 
                (:user_id, :data_salvare, :task_nume, :descriere_detaliata, :proiect, :este_finalizat, :prioritate, :termen_limita, :interval_orar, :created_at)";
        
        $stmt = $pdo->prepare($insert_sql);
        
        $salvateCount = 0;

        foreach ($tabel_taskuri as $rand) {
            // Mapăm în siguranță ambele formate de chei trimise de JS sau prezente în DB
            $task_nume = isset($rand['nume']) ? trim($rand['nume']) : (isset($rand['task_nume']) ? trim($rand['task_nume']) : '');
            $descriere_detaliata = isset($rand['descriere']) ? trim($rand['descriere']) : (isset($rand['descriere_detaliata']) ? trim($rand['descriere_detaliata']) : '');
            $proiect = isset($rand['proiect']) ? trim($rand['proiect']) : $descriere_detaliata;
            $este_finalizat = (isset($rand['done']) && $rand['done']) ? 1 : ((isset($rand['este_finalizat']) && $rand['este_finalizat']) ? 1 : 0);
            $prioritate = isset($rand['prioritate']) ? trim($rand['prioritate']) : 'Medie';
            $termen_limita = isset($rand['deadline']) ? trim($rand['deadline']) : (isset($rand['termen_limita']) ? trim($rand['termen_limita']) : null);
            $interval_orar = isset($rand['interval_orar']) ? trim($rand['interval_orar']) : null;

            // Salvăm rândul doar dacă numele task-ului nu este gol
            if (!empty($task_nume)) {
                $stmt->execute([
                    ':user_id' => $user_id,
                    ':data_salvare' => $data_salvare,
                    ':task_nume' => $task_nume,
                    ':descriere_detaliata' => $descriere_detaliata,
                    ':proiect' => $proiect,
                    ':este_finalizat' => $este_finalizat,
                    ':prioritate' => $prioritate,
                    ':termen_limita' => $termen_limita,
                    ':interval_orar' => $interval_orar,
                    ':created_at' => $created_at
                ]);
                $salvateCount++;
            }
        }

        // Finalizăm și aplicăm tranzacția în MySQL
        $pdo->commit();

        echo json_encode([
            "status" => "success",
            "message" => "Toate cele " . $salvateCount . " task-uri au fost salvate cu succes în baza de date locală!"
        ]);

    } catch (PDOException $e) {
        if ($pdo && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Eroare la scrierea datelor în tabel: " . $e->getMessage()
        ]);
    }
} else {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => "Nu s-au primit date pentru salvare."
    ]);
}
?>