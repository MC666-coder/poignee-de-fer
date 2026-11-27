<?php
// Mises à jour en direct pour le site (collection et « Mon compte »)
require __DIR__ . '/inc/auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

switch ($_GET['action'] ?? '') {
    case 'produits':
        echo json_encode(catalogue_public(), JSON_UNESCAPED_UNICODE);
        break;
    case 'mes_commandes':
        $c = client();
        if (!$c) { http_response_code(401); echo '{"err":"non connecté"}'; break; }
        echo json_encode(mes_commandes($c), JSON_UNESCAPED_UNICODE);
        break;
    default:
        http_response_code(400);
        echo '{"err":"action inconnue"}';
}
