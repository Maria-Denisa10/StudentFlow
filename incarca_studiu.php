<?php
/**
 * StudentFlow - Încărcarea istoricului de studiu simplificat
 * Extrage doar cele 5 coloane active și le grupează automat pe zile.
 */

session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
}

try {
    $user_id = $_SESSION['user_id'];

    // Selectăm doar câmpurile rămase (evitând coloanele șterse din phpMyAdmin)
    $sql = "SELECT id, DATE_FORMAT(data_salvare, '%d-%m-%Y') as data_ro, 
                   interval_orar, materie, profesor, este_finalizat 
            FROM studiu_log 
            WHERE user_id = :user_id 
            ORDER BY data_salvare DESC, interval_orar ASC";
            
    $stmt = $conn->prepare($sql);
    $stmt->execute([':user_id' => $user_id]);
    $rezultate = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Grupăm rezultatele în funcție de ziua în care au fost salvate
    $istoric_grupat = [];
    foreach ($rezultate as $rand) {
        $zi = $rand['data_ro'];
        if (!isset($istoric_grupat[$zi])) {
            $istoric_grupat[$zi] = [];
        }
        $istoric_grupat[$zi][] = [
            'id' => $rand['id'],
            'interval' => $rand['interval_orar'],
            'materie' => $rand['materie'],
            'profesor' => $rand['profesor'],
            'done' => (bool)$rand['este_finalizat']
        ];
    }

    echo json_encode([
        'status' => 'success',
        'data' => $istoric_grupat
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Eroare la încărcarea datelor de studiu: ' . $e->getMessage()
    ]);
}
?>