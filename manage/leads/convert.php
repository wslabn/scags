<?php
require_once __DIR__ . '/../auth.php';
requireLogin();

$db = getDB();
$id  = (int)($_GET['id'] ?? 0);
$job = (int)($_GET['job'] ?? 0);

$stmt = $db->prepare("SELECT * FROM leads WHERE id = ?");
$stmt->execute([$id]);
$lead = $stmt->fetch();

if (!$lead) {
    header('Location: ' . APP_URL . '/leads/index.php');
    exit;
}

// Commercial leads become a commercial customer (the full name is the company name).
// Residential leads are split into first/last name (best effort).
$customerType = ($lead['property_type'] ?? 'residential') === 'commercial' ? 'commercial' : 'residential';
if ($customerType === 'commercial') {
    $firstName = trim($lead['name']);
    $lastName  = '';
} else {
    $nameParts = explode(' ', trim($lead['name']), 2);
    $firstName = $nameParts[0] ?? '';
    $lastName  = $nameParts[1] ?? '';
}

// Split address into street / city
$addressParts = explode(',', $lead['address'] ?? '', 2);
$street = trim($addressParts[0] ?? '');
$city   = trim($addressParts[1] ?? '');

// Create the customer
$stmt = $db->prepare("INSERT INTO customers (type, first_name, last_name, phone, email, address, city, notes) VALUES (?,?,?,?,?,?,?,?)");
$stmt->execute([
    $customerType, $firstName, $lastName,
    $lead['phone'], $lead['email'],
    $street, $city,
    'Converted from lead. Service: ' . $lead['service'] . ($lead['notes'] ? "\n\n" . $lead['notes'] : ''),
]);
$customerId = $db->lastInsertId();

// Mark lead as won and link to customer
$db->prepare("UPDATE leads SET status='won', customer_id=? WHERE id=?")
   ->execute([$customerId, $id]);

flash('success', $lead['name'] . ' has been converted to a customer.');

if ($job) {
    // Redirect to add job, pre-filled with customer and service
    header('Location: ' . APP_URL . '/jobs/add.php?customer_id=' . $customerId . '&service=' . urlencode($lead['service']) . '&from_lead=' . $id);
} else {
    header('Location: ' . APP_URL . '/customers/view.php?id=' . $customerId);
}
exit;
