<?php
/**
 * StudentFlow - Backend de Procesare Autentificare și Înregistrare
 */
session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

$action = isset($_POST['action']) ? trim($_POST['action']) : '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($action)) {
    echo json_encode(['status' => 'error', 'message' => 'Cerere nevalidă.']);
    exit;
}

$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$parola = isset($_POST['parola']) ? trim($_POST['parola']) : '';

if (empty($email) || empty($parola)) {
    echo json_encode(['status' => 'error', 'message' => 'Vă rugăm să completați toate câmpurile obligatorii.']);
    exit;
}

if ($action === 'login') {
    try {
        // Căutăm utilizatorul în baza de date
        $sql = "SELECT * FROM utilizatori WHERE email = :email LIMIT 1";
        $stmt = $conn->prepare($sql);
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($parola, $user['parola'])) {
            // Setează variabilele de sesiune active
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['nume'] = $user['nume'];
            $_SESSION['rol'] = $user['rol'];

            echo json_encode([
                'status' => 'success',
                'message' => 'Autentificare reușită! Vă redirecționăm...',
                'rol' => $user['rol']
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Email-ul sau parola introduse sunt incorecte.']);
        }
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Eroare bază de date: ' . $e->getMessage()]);
    }

} elseif ($action === 'register') {
    $nume = isset($_POST['nume']) ? trim($_POST['nume']) : '';

    if (empty($nume)) {
        echo json_encode(['status' => 'error', 'message' => 'Numele complet este obligatoriu.']);
        exit;
    }

    if (strlen($parola) < 6) {
        echo json_encode(['status' => 'error', 'message' => 'Parola trebuie să aibă cel puțin 6 caractere.']);
        exit;
    }

    try {
        // Verificăm dacă emailul există deja în baza de date
        $check_sql = "SELECT id FROM utilizatori WHERE email = :email LIMIT 1";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->execute([':email' => $email]);
        
        if ($check_stmt->fetch()) {
            echo json_encode(['status' => 'error', 'message' => 'Această adresă de email este deja înregistrată.']);
            exit;
        }

        // Criptăm parola utilizând bcrypt standard
        $parola_criptata = password_hash($parola, PASSWORD_BCRYPT);

        // Inserăm noul student
        $insert_sql = "INSERT INTO utilizatori (nume, email, parola, rol) VALUES (:nume, :email, :parola, 'student')";
        $insert_stmt = $conn->prepare($insert_sql);
        $insert_stmt->execute([
            ':nume' => $nume,
            ':email' => $email,
            ':parola' => $parola_criptata
        ]);

        echo json_encode(['status' => 'success', 'message' => 'Contul de student a fost creat cu succes! Vă puteți conecta acum.']);

    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Eroare la crearea contului: ' . $e->getMessage()]);
    }
}
?>