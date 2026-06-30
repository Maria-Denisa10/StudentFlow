<?php
include 'config.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Utilizator neautentificat']);
    exit;
}

$user_id = $_SESSION['user_id'];
$data_solicitata = isset($_GET['data_salvare']) ? $_GET['data_salvare'] : null;
$cerere_istoric = isset($_GET['cerere_istoric']) ? true : false;

try {
    // 1. Obținem lista cronologică unică a tuturor salvărilor de orar pentru acest utilizator
    $sql_date = "SELECT DISTINCT data_salvare FROM orar_saptamanal WHERE user_id = :user_id ORDER BY data_salvare DESC";
    $stmt_date = $conn->prepare($sql_date);
    $stmt_date->execute([':user_id' => $user_id]);
    $liste_date = $stmt_date->fetchAll(PDO::FETCH_ASSOC);

    // Logică selectare dată în funcție de comportamentul cerut (Normal vs Istoric)
    if ($cerere_istoric) {
        // Cerința: la apăsarea butonului Istoric, aducem PENULTIMUL tabel salvat
        if (count($liste_date) >= 2) {
            $data_solicitata = $liste_date[1]['data_salvare']; // Indexul 1 reprezintă al doilea cel mai recent (penultimul)
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Nu există destule înregistrări pentru penultimul orar.']);
            exit;
        }
    } else {
        // Încărcare normală pagină: dacă nu se cere o dată anume, aducem ULTIMUL tabel salvat (cel mai recent)
        if (!$data_solicitata && !empty($liste_date)) {
            $data_solicitata = $liste_date[0]['data_salvare'];
        }
    }

    $orar = [];
    if ($data_solicitata) {
        // Citim disciplinele ordonate logic după zilele săptămânii și interval
        $sql_orar = "SELECT zi_saptamana as zi, interval_orar as interval, disciplina, tip_activitate as tip, sala_profesor as sala, data_salvare 
                     FROM orar_saptamanal 
                     WHERE user_id = :user_id AND data_salvare = :data_solicitata
                     ORDER BY FIELD(zi_saptamana, 'Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri'), interval_orar ASC";
        $stmt_orar = $conn->prepare($sql_orar);
        $stmt_orar->execute([
            ':user_id' => $user_id,
            ':data_solicitata' => $data_solicitata
        ]);
        $orar = $stmt_orar->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode([
        'status' => 'success',
        'data_solicitata' => $data_solicitata,
        'orar' => $orar,
        'toate_datele' => array_column($liste_date, 'data_salvare')
    ]);

} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Eroare bază de date: ' . $e->getMessage()]);
}
?>