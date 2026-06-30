<?php
/**
 * StudentFlow - Salvarea orarului săptămânal cu istoric complet
 * Compatibilitate 100% cu tabelul `orar_saptamanal` din MySQL.
 */

session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1; // ID utilizator implicit local
}

$json_data = file_get_contents("php://input");
$payload = json_decode($json_data, true);

$orar_data = isset($payload['orar']) ? $payload['orar'] : [];
// Folosim data trimisă din JavaScript (data PC-ului în timp real) sau data serverului ca fallback
$data_salvare = isset($payload['data_salvare']) ? trim($payload['data_salvare']) : date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($orar_data)) {
    try {
        $user_id = $_SESSION['user_id'];

        $conn->beginTransaction();

        // 1. Ștergem înregistrările existente pentru aceeași zi (pentru a asigura suprascrierea corectă la actualizări)
        $delete_sql = "DELETE FROM orar_saptamanal WHERE user_id = :user_id AND data_salvare = :data_salvare";
        $delete_stmt = $conn->prepare($delete_sql);
        $delete_stmt->execute([
            ':user_id' => $user_id,
            ':data_salvare' => $data_salvare
        ]);

        // 2. Inserăm rândurile noi scanate sau completate manual în interfață
        $insert_sql = "INSERT INTO orar_saptamanal 
            (user_id, zi_saptamana, interval_orar, disciplina, tip_activitate, sala_profesor, data_salvare) 
            VALUES 
            (:user_id, :zi, :interval, :disciplina, :tip, :sala, :data_salvare)";
            
        $insert_stmt = $conn->prepare($insert_sql);
        $randuri_salvate = 0;

        foreach ($orar_data as $rand) {
            $zi = isset($rand['zi']) ? trim($rand['zi']) : '';
            $interval = isset($rand['interval']) ? trim($rand['interval']) : '';
            $disciplina = isset($rand['disciplina']) ? trim($rand['disciplina']) : '';
            $tip = isset($rand['tip']) ? trim($rand['tip']) : 'Curs';
            $sala = isset($rand['sala']) ? trim($rand['sala']) : '';

            // Salvăm doar celulele care au cel puțin o disciplină completată
            if ($zi !== '' && $disciplina !== '') {
                $insert_stmt->execute([
                    ':user_id' => $user_id,
                    ':zi' => $zi,
                    ':interval' => $interval,
                    ':disciplina' => $disciplina,
                    ':tip' => $tip,
                    ':sala' => $sala,
                    ':data_salvare' => $data_salvare
                ]);
                $randuri_salvate++;
            }
        }

        $conn->commit();

        echo json_encode([
            'status' => 'success',
            'message' => 'Orarul săptămânal (' . $randuri_salvate . ' discipline) a fost salvat cu succes în baza de date!'
        ]);

    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        echo json_encode([
            'status' => 'error',
            'message' => 'Eroare bază de date la salvarea orarului: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'status' => 'error',
        'message' => 'Nu s-au primit date valide în tabel pentru salvare.'
    ]);
}
?>