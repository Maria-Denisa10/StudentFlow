<?php
/**
 * StudentFlow - Încărcarea istoricului task-urilor de la locul de muncă
 * Versiune "Self-Healing": verifică și adaugă automat noile coloane în MySQL dacă acestea lipsesc,
 * eliminând complet erorile de tip "Column not found" la pornirea paginii.
 */

session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    $_SESSION['user_id'] = 1;
}

try {
    $user_id = $_SESSION['user_id'];

    // ==========================================================================
    // AUTO-REGENERARE TABELĂ ȘI COLOANE (SELF-HEALING)
    // ==========================================================================
    $tabela_exista = false;
    try {
        $conn->query("SELECT 1 FROM `munca_log` LIMIT 1");
        $tabela_exista = true;
    } catch (Exception $e) {
        $tabela_exista = false;
    }

    if (!$tabela_exista) {
        $conn->exec("CREATE TABLE `munca_log` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `user_id` INT NOT NULL,
          `data_salvare` DATE NOT NULL,
          `task_nume` VARCHAR(255) NOT NULL,
          `proiect` TEXT DEFAULT NULL,
          `prioritate` VARCHAR(50) DEFAULT 'Medie',
          `deadline` VARCHAR(100) DEFAULT '',
          `interval_orar` VARCHAR(100) DEFAULT '',
          `este_finalizat` TINYINT(1) DEFAULT 0,
          `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    } else {
        $describe_stmt = $conn->query("DESCRIBE `munca_log`");
        $raw_columns = $describe_stmt->fetchAll();
        $coloane_existente = [];
        foreach ($raw_columns as $col) {
            $cheie_camp = isset($col['Field']) ? 'Field' : (isset($col['field']) ? 'field' : null);
            if ($cheie_camp) {
                $coloane_existente[] = strtolower($col[$cheie_camp]);
            }
        }

        if (!in_array('prioritate', $coloane_existente)) {
            $conn->exec("ALTER TABLE `munca_log` ADD COLUMN `prioritate` VARCHAR(50) DEFAULT 'Medie'");
        }
        if (!in_array('deadline', $coloane_existente)) {
            $conn->exec("ALTER TABLE `munca_log` ADD COLUMN `deadline` VARCHAR(100) DEFAULT ''");
        }
        if (!in_array('interval_orar', $coloane_existente)) {
            $conn->exec("ALTER TABLE `munca_log` ADD COLUMN `interval_orar` VARCHAR(100) DEFAULT ''");
        }
    }

    // Selectăm task-urile ordonate descrescător după data salvării
    $sql = "SELECT id, DATE_FORMAT(data_salvare, '%d-%m-%Y') as data_ro, 
                   task_nume, proiect, prioritate, deadline, interval_orar, este_finalizat 
            FROM munca_log 
            WHERE user_id = :user_id 
            ORDER BY data_salvare DESC, id ASC";
            
    $stmt = $conn->prepare($sql);
    $stmt->execute([':user_id' => $user_id]);
    $rezultate = $stmt->fetchAll();

    $istoric_grupat = [];
    foreach ($rezultate as $rand) {
        $zi = $rand['data_ro'];
        if (!isset($istoric_grupat[$zi])) {
            $istoric_grupat[$zi] = [];
        }
        $istoric_grupat[$zi][] = [
            'id' => $rand['id'],
            'nume' => $rand['task_nume'],       
            'descriere' => $rand['proiect'],    
            'prioritate' => $rand['prioritate'],
            'deadline' => $rand['deadline'],
            'interval_orar' => $rand['interval_orar'],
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
        'message' => 'Eroare încărcare istoric: ' . $e->getMessage()
    ]);
}
?>