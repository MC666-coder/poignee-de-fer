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
    case 'visite':          // comptage des visites, envoyé par assets/js/visites.js
        $equipe = !empty($_SESSION['admin']) || !empty($_SESSION['adm2fa']);
        session_write_close();
        http_response_code(204);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $equipe || !in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin'], true)) break;
        require_once __DIR__ . '/inc/visites.php';
        try { visites_noter($_POST); } catch (Throwable $e) { error_log('Poignée de Fer : visite non comptée : ' . $e->getMessage()); }
        break;
    default:
        http_response_code(400);
        echo '{"err":"action inconnue"}';
}
