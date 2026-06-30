<?php
/**
 * StudentFlow - Încărcarea istoricului de alimentație ordonat cronologic
 */

session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

// Simulare autentificare dacă sesiunea este goală
if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
}

try {
    $user_id = $_SESSION['user_id'];

    // Selectăm toate mesele salvate, sortate descrescător după dată (cele mai noi primele)
    // și crescător după oră (pentru a respecta ordinea cronologică în cadrul aceleiași zile)
    $sql = "SELECT id, DATE_FORMAT(data_salvare, '%d-%m-%Y') as data_ro, 
                   tip_masa, alimente, ora, calorii, este_bifat, este_apa 
            FROM alimentatie_log 
            WHERE user_id = :user_id 
            ORDER BY data_salvare DESC, ora ASC";
            
    $stmt = $conn->prepare($sql);
    $stmt->execute([':user_id' => $user_id]);
    $rezultate = $stmt->fetchAll();

    // Deoarece datele sunt stocate ca rânduri individuale în baza de date,
    // le grupăm în PHP după zi pentru ca JavaScript-ul să poată desena câte un tabel pentru fiecare zi separată
    $istoric_grupat = [];
    foreach ($rezultate as $rand) {
        $zi = $rand['data_ro'];
        if (!isset($istoric_grupat[$zi])) {
            $istoric_grupat[$zi] = [];
        }
        $istoric_grupat[$zi][] = [
            'tip' => $rand['tip_masa'],
            'alimente' => $rand['alimente'],
            'ora' => $rand['ora'],
            'calorii' => $rand['calorii'],
            'done' => (bool)$rand['este_bifat'],
            'isWater' => (bool)$rand['este_apa']
        ];
    }

    echo json_encode([
        'status' => 'success',
        'data' => $istoric_grupat
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'status' => 'error',
        'message' => 'Eroare la preluarea istoricului din baza de date: ' . $e->getMessage()
    ]);
}
?>