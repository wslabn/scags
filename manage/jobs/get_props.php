<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
require_once __DIR__ . '/properties_helper.php';
$serviceId = (int)($_GET['service_id'] ?? 0);
if ($serviceId) {
    renderPropertyFields(getDB(), $serviceId);
}
