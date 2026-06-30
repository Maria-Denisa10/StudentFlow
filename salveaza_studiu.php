<?php
/**
 * StudentFlow - Salvarea planerului zilnic de studiu simplificat
 * Rezolvă erorile PDO și ignoră automat rândurile necompletate corect.
 */
session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
}

$input = json_decode(file_get_contents('php://input'), true);

if (empty($input) || !is_array($input)) {
    echo json_encode(['status' => 'error', 'message' => 'Nu s-au primit date valide din tabel.']);
    exit;
}

try {
    $user_id = $_SESSION['user_id'];
    $data_salvare = date('Y-m-d');

    $conn->beginTransaction();

    // Ștergem înregistrările din ziua respectivă pentru a asigura sincronizarea perfectă (Suprascriere pe ziua curentă)
    $delete_sql = "DELETE FROM studiu_log WHERE user_id = :user_id AND data_salvare = :data_salvare";
    $stmt = $conn->prepare($delete_sql);
    $stmt->execute([':user_id' => $user_id, ':data_salvare' => $data_salvare]);

    // Inserare rânduri noi conform structurii simplificate cu 5 coloane
    $insert_sql = "INSERT INTO studiu_log 
        (user_id, data_salvare, interval_orar, materie, profesor, este_finalizat) 
        VALUES 
        (:user_id, :data_salvare, :interval_orar, :materie, :profesor, :done)";
    
    $stmt = $conn->prepare($insert_sql);
    $randuri_inserate = 0;

    foreach ($input as $row) {
        // Preluare sigură pentru a preveni erorile de tip "Field doesn't have a default value"
        $materie = isset($row['materie']) ? trim($row['materie']) : '';
        
        // Dacă studentul a adăugat un rând dar nu i-a dat o denumire materiei, îl sărim automat pentru a nu bloca baza de date
        if (empty($materie)) continue;

        $stmt->execute([
            ':user_id' => $user_id,
            ':data_salvare' => $data_salvare,
            ':interval_orar' => isset($row['interval']) ? trim($row['interval']) : '',
            ':materie' => $materie,
            ':profesor' => isset($row['profesor']) ? trim($row['profesor']) : '',
            ':done' => (isset($row['done']) && $row['done']) ? 1 : 0
        ]);
        
        $randuri_inserate++;
    }

    $conn->commit();

    if ($randuri_inserate > 0) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Materiile au fost salvate cu succes în baza de date!'
        ]);
    } else {
        echo json_encode([
            'status' => 'error',
            'message' => 'Nu a fost găsită nicio materie validă în tabel pentru a fi salvată.'
        ]);
    }

} catch (PDOException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    echo json_encode([
        'status' => 'error',
        'message' => 'Eroare SQL: ' . $e->getMessage()
    ]);
}
?>