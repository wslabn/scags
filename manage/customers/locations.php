<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
require_once __DIR__ . '/../lib/siteentries.php';

$db = getDB();
$customerId = (int)($_GET['customer_id'] ?? 0);
$stmt = $db->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$customerId]);
$customer = $stmt->fetch();

if (!$customer) {
    header('Location: ' . APP_URL . '/customers/index.php');
    exit;
}

$pageTitle = 'Locations – ' . $customer['first_name'];

// Handle add/edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $locId        = (int)($_POST['loc_id'] ?? 0);
    $name         = trim($_POST['name'] ?? '');
    $address      = trim($_POST['address'] ?? '');
    $city         = trim($_POST['city'] ?? '');
    $state        = trim($_POST['state'] ?? '');
    $zip          = trim($_POST['zip'] ?? '');
    $contactName  = trim($_POST['contact_name'] ?? '');
    $contactPhone = trim($_POST['contact_phone'] ?? '');
    $contactEmail = trim($_POST['contact_email'] ?? '');
    $billing      = isset($_POST['billing_contact']) ? 1 : 0;
    $notes        = trim($_POST['notes'] ?? '');

    if (isset($_POST['delete_location']) && isAdmin()) {
        deleteSiteFilesFor($db, 'location_id', $locId);   // the photo files; the database removes the entries
        $db->prepare("DELETE FROM locations WHERE id = ? AND customer_id = ?")->execute([$locId, $customerId]);
        flash('success', 'Location deleted.');
    } elseif ($locId) {
        $db->prepare("UPDATE locations SET name=?,address=?,city=?,state=?,zip=?,contact_name=?,contact_phone=?,contact_email=?,billing_contact=?,notes=? WHERE id=? AND customer_id=?")
           ->execute([$name,$address,$city,$state,$zip,$contactName,$contactPhone,$contactEmail,$billing,$notes,$locId,$customerId]);
        flash('success', 'Location updated.');
    } else {
        $db->prepare("INSERT INTO locations (customer_id,name,address,city,state,zip,contact_name,contact_phone,contact_email,billing_contact,notes) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
           ->execute([$customerId,$name,$address,$city,$state,$zip,$contactName,$contactPhone,$contactEmail,$billing,$notes]);
        flash('success', 'Location added.');
    }
    header('Location: ' . APP_URL . '/customers/locations.php?customer_id=' . $customerId);
    exit;
}

$locations  = $db->prepare("SELECT * FROM locations WHERE customer_id = ? ORDER BY name");
$locations->execute([$customerId]);
$locations  = $locations->fetchAll();
$siteCounts = siteEntryCountsForCustomer($db, $customerId);

// Edit mode
$editing = null;
if (!empty($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM locations WHERE id = ? AND customer_id = ?");
    $stmt->execute([(int)$_GET['edit'], $customerId]);
    $editing = $stmt->fetch();
}

$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">
        <?= e($customer['first_name']) ?>
        <span class="text-muted fw-normal fs-6">— Locations</span>
    </h4>
    <a href="<?= APP_URL ?>/customers/view.php?id=<?= $customerId ?>" class="btn btn-outline-secondary btn-sm">← Back to Customer</a>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="row g-4">
    <!-- Location list -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Locations</strong></div>
            <div class="card-body p-0">
                <?php if (empty($locations)): ?>
                    <p class="text-muted p-3 mb-0">No locations added yet.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Address</th>
                                <th>Contact</th>
                                <th>Billing</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($locations as $loc): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($loc['name']) ?></td>
                                <td>
                                    <?= e($loc['address'] ?? '') ?>
                                    <?php if ($loc['city']): ?>
                                        <div class="text-muted small"><?= e($loc['city'] . ', ' . $loc['state']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= e($loc['contact_name'] ?? '–') ?>
                                    <?php if ($loc['contact_phone']): ?>
                                        <div class="text-muted small"><?= e($loc['contact_phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($loc['billing_contact']): ?>
                                        <span class="badge bg-success">Yes</span>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <?php $sc = $siteCounts[(int)$loc['id']] ?? ['total' => 0, 'damage' => 0]; ?>
                                    <a href="<?= APP_URL ?>/customers/site_log.php?location_id=<?= (int)$loc['id'] ?>" class="btn btn-sm btn-outline-secondary" title="Notes and photos">
                                        <i class="bi bi-camera"></i> <?= (int)$sc['total'] ?><?= $sc['damage'] ? ' <span class="badge bg-danger">' . (int)$sc['damage'] . ' damage</span>' : '' ?>
                                    </a>
                                    <a href="?customer_id=<?= $customerId ?>&edit=<?= $loc['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Add / Edit form -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <strong><?= $editing ? 'Edit Location' : 'Add Location' ?></strong>
            </div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?php if ($editing): ?>
                        <input type="hidden" name="loc_id" value="<?= $editing['id'] ?>">
                    <?php endif; ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Location Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   value="<?= e($editing['name'] ?? '') ?>" placeholder="e.g. Main Office, Store #12, Lake House, Rental on Oak St" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <input type="text" name="address" class="form-control" value="<?= e($editing['address'] ?? '') ?>">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">City</label>
                            <input type="text" name="city" class="form-control" value="<?= e($editing['city'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">State</label>
                            <input type="text" name="state" class="form-control" value="<?= e($editing['state'] ?? '') ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Zip</label>
                            <input type="text" name="zip" class="form-control" value="<?= e($editing['zip'] ?? '') ?>">
                        </div>
                        <div class="col-12"><hr class="my-1"><small class="text-muted">Location Contact (optional)</small></div>
                        <div class="col-12">
                            <label class="form-label">Contact Name</label>
                            <input type="text" name="contact_name" class="form-control" value="<?= e($editing['contact_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Phone</label>
                            <input type="text" name="contact_phone" class="form-control" value="<?= e($editing['contact_phone'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Email</label>
                            <input type="email" name="contact_email" class="form-control" value="<?= e($editing['contact_email'] ?? '') ?>">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="billing_contact" id="billingCheck"
                                       <?= !empty($editing['billing_contact']) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="billingCheck">
                                    This location has its own billing contact
                                </label>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Site notes <span class="text-muted small">(gate code, parking, pets, hazards. Shown to the crew on their schedule)</span></label>
                            <textarea name="notes" class="form-control" rows="2"><?= e($editing['notes'] ?? '') ?></textarea>
                        </div>
                        <div class="col-12 d-flex justify-content-between">
                            <div>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <?= $editing ? 'Save Changes' : 'Add Location' ?>
                                </button>
                                <?php if ($editing): ?>
                                    <a href="?customer_id=<?= $customerId ?>" class="btn btn-outline-secondary btn-sm ms-2">Cancel</a>
                                <?php endif; ?>
                            </div>
                            <?php if ($editing && isAdmin()): ?>
                                <button type="submit" name="delete_location" value="1" class="btn btn-outline-danger btn-sm"
                                    onclick="return confirm('Delete this location?')">Delete</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
