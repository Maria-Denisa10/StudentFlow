<?php
/**
 * StudentFlow - Ștergerea completă a unei versiuni de orar
 */

session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
}

$json_data = file_get_contents("php://input");
$payload = json_decode($json_data, true);
$data_stergere = isset($payload['data_salvare']) ? $payload['data_salvare'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $data_stergere) {
    try {
        $user_id = $_SESSION['user_id'];

        $sql = "DELETE FROM orar_saptamanal WHERE user_id = :user_id AND data_salvare = :data_stergere";
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            ':user_id' => $user_id,
            ':data_stergere' => $data_stergere
        ]);

        echo json_encode([
            'status' => 'success',
            'message' => 'Orarul selectat a fost șters complet!'
        ]);
    } catch (PDOException $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Eroare la ștergere: ' . $e->getMessage()
        ]);
    }
} else {
    echo json_encode([
        'status' => 'error',
        'message' => 'Cerere invalidă.'
    ]);
}
?>