<?php
/**
 * StudentFlow - Verificarea stării sesiunii curente pentru paginile HTML
 */
session_start();

header('Content-Type: application/json');

if (isset($_SESSION['user_id'])) {
    echo json_encode([
        'status' => 'authenticated',
        'user_id' => $_SESSION['user_id'],
        'nume' => $_SESSION['nume'],
        'rol' => $_SESSION['rol']
    ]);
} else {
    echo json_encode([
        'status' => 'unauthenticated'
    ]);
}
?>