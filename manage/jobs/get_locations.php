<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
header('Content-Type: application/json');
$customerId = (int)($_GET['customer_id'] ?? 0);
$stmt = getDB()->prepare("SELECT id, name FROM locations WHERE customer_id = ? ORDER BY name");
$stmt->execute([$customerId]);
echo json_encode($stmt->fetchAll());
