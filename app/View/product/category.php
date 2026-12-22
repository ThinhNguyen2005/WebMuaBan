<?php
require_once __DIR__ . '/../../../config/config.php';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$slug = trim((string)($_GET['slug'] ?? ''));
$stmt = $pdo->prepare("SELECT id FROM categories WHERE status = 'active' AND (id = ? OR slug = ?) LIMIT 1");
$stmt->execute([$id, $slug]);
$categoryId = (int)($stmt->fetchColumn() ?: 0);
if ($categoryId > 0) {
    header('Location: ' . BASE_URL . 'products?category=' . $categoryId, true, 302);
    exit;
}
http_response_code(404);
require APP_PATH . '/View/errors/not-found.php';
