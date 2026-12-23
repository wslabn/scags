<?php
// Checks the location chosen for a job. Returns an error message, or null when it is fine.
// - A customer that has locations must have one selected (so the crew knows where to go).
// - A selected location must belong to the selected customer.
function jobLocationError(PDO $db, int $customerId, ?int $locationId): ?string {
    if (!$customerId) return null;   // the missing customer is reported separately
    if ($locationId) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM locations WHERE id = ? AND customer_id = ?");
        $stmt->execute([$locationId, $customerId]);
        return $stmt->fetchColumn() ? null : 'The selected location does not belong to this customer.';
    }
    $stmt = $db->prepare("SELECT COUNT(*) FROM locations WHERE customer_id = ?");
    $stmt->execute([$customerId]);
    return $stmt->fetchColumn() ? 'Please select a location for this customer.' : null;
}
