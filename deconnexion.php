<?php
require __DIR__ . '/inc/auth.php';
// Le lien de déconnexion contient un jeton : un autre site ne peut pas déconnecter un client à son insu
if (csrf_get_ok()) {
    unset($_SESSION['client_id'], $_SESSION['client_fp']);
    session_regenerate_id(true);
}
rediriger('index.php');
