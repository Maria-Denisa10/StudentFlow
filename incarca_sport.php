<?php
/**
 * StudentFlow - Încărcarea istoricului activităților fizice din baza de date
 */
session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
}

try {
    $user_id = $_SESSION['user_id'];

    // Selectăm activitățile ordonate descrescător după data salvării
    $sql = "SELECT id, DATE_FORMAT(data_salvare, '%Y-%m-%d') as data_raw,
                   DATE_FORMAT(data_salvare, '%d-%m-%Y') as data_ro, 
                   tip_activitate, durata, distanta, calorii, observatii, este_finalizat 
            FROM sport_log 
            WHERE user_id = :user_id 
            ORDER BY data_salvare DESC, id ASC";
            
    $stmt = $conn->prepare($sql);
    $stmt->execute([':user_id' => $user_id]);
    $rezultate = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Grupăm rezultatele în funcție de ziua în care au fost înregistrate
    $istoric_grupat = [];
    foreach ($rezultate as $rand) {
        $zi = $rand['data_ro'];
        if (!isset($istoric_grupat[$zi])) {
            $istoric_grupat[$zi] = [];
        }
        $istoric_grupat[$zi][] = [
            'id' => $rand['id'],
            'data' => $rand['data_raw'],
            'tip_activitate' => $rand['tip_activitate'],
            'durata' => $rand['durata'],
            'distanta' => (float)$rand['distanta'],
            'calorii' => (int)$rand['calorii'],
            'observatii' => $rand['observatii'],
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
        'message' => 'Eroare la încărcarea istoricului din baza de date: ' . $e->getMessage()
    ]);
}
?>