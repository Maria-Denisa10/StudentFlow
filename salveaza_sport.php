<?php
/**
 * StudentFlow - Salvarea sesiunilor sportive active în baza de date locală
 */
session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1; // ID utilizator implicit local
}

$input = json_decode(file_get_contents('php://input'), true);

if (empty($input) || !is_array($input)) {
    echo json_encode(['status' => 'error', 'message' => 'Nu s-au primit date valide în tabel pentru salvare.']);
    exit;
}

try {
    $user_id = $_SESSION['user_id'];
    $data_salvare = date('Y-m-d'); // data implicită de astăzi

    $conn->beginTransaction();

    // Ștergem înregistrările existente pentru aceeași zi (pentru a asigura suprascrierea curată)
    $delete_sql = "DELETE FROM sport_log WHERE user_id = :user_id AND data_salvare = :data_salvare";
    $stmt = $conn->prepare($delete_sql);
    $stmt->execute([':user_id' => $user_id, ':data_salvare' => $data_salvare]);

    // Inserare rânduri noi conform structurii de 7 coloane
    $insert_sql = "INSERT INTO sport_log 
        (user_id, data_salvare, tip_activitate, durata, distanta, calorii, observatii, este_finalizat) 
        VALUES 
        (:user_id, :data_salvare, :tip_activitate, :durata, :distanta, :calorii, :observatii, :done)";
    
    $stmt = $conn->prepare($insert_sql);
    $randuri_inserate = 0;

    foreach ($input as $row) {
        $tip_activitate = isset($row['tip_activitate']) ? trim($row['tip_activitate']) : '';
        
        // Sărim peste rândurile pe jumătate goale sau neintroduse corect de către student
        if (empty($tip_activitate)) continue;

        // Preluăm data specificată în rând sau data de astăzi
        $data_rand = isset($row['data']) ? trim($row['data']) : $data_salvare;

        $stmt->execute([
            ':user_id' => $user_id,
            ':data_salvare' => $data_rand,
            ':tip_activitate' => $tip_activitate,
            ':durata' => isset($row['durata']) ? trim($row['durata']) : '00:00:00',
            ':distanta' => isset($row['distanta']) ? (float)$row['distanta'] : 0.00,
            ':calorii' => isset($row['calorii']) ? (int)$row['calorii'] : 0,
            ':observatii' => isset($row['observatii']) ? trim($row['observatii']) : '',
            ':done' => (isset($row['done']) && $row['done']) ? 1 : 0
        ]);
        
        $randuri_inserate++;
    }

    $conn->commit();

    echo json_encode([
        'status' => 'success',
        'message' => 'Toate cele ' . $randuri_inserate . ' activități fizice au fost sincronizate cu succes în baza de date!'
    ]);

} catch (PDOException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    echo json_encode([
        'status' => 'error',
        'message' => 'Eroare SQL la scrierea datelor: ' . $e->getMessage()
    ]);
}
?>