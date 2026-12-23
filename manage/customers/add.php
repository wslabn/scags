<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Add Customer';

$errors = [];
$fields = ['type'=>'residential','first_name'=>'','last_name'=>'','phone'=>'','email'=>'','address'=>'','city'=>'','state'=>'','zip'=>'','notes'=>''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $k => $_) {
        $fields[$k] = trim($_POST[$k] ?? '');
    }
    if ($fields['first_name'] === '') $errors[] = 'First name / company name is required.';
    if ($fields['last_name'] === '' && $fields['type'] === 'residential') $errors[] = 'Last name is required.';

    if (empty($errors)) {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO customers (type,first_name,last_name,phone,email,address,city,state,zip,notes) VALUES (?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            $fields['type'], $fields['first_name'], $fields['last_name'],
            $fields['phone'], $fields['email'], $fields['address'],
            $fields['city'], $fields['state'], $fields['zip'], $fields['notes']
        ]);
        $newId = $db->lastInsertId();
        flash('success', 'Customer added successfully.');
        header('Location: ' . APP_URL . '/customers/view.php?id=' . $newId);
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Add Customer</h4>
    <a href="<?= APP_URL ?>/customers/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <form method="post" novalidate id="customerForm">
            <div class="row g-3">
                <!-- Type toggle -->
                <div class="col-12">
                    <label class="form-label">Customer Type</label>
                    <div class="d-flex gap-3">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="type" id="typeRes" value="residential"
                                <?= $fields['type'] === 'residential' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="typeRes">Residential</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="type" id="typeCom" value="commercial"
                                <?= $fields['type'] === 'commercial' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="typeCom">Commercial</label>
                        </div>
                    </div>
                </div>

                <!-- Residential: first + last name -->
                <div class="col-md-6" id="firstNameWrap">
                    <label class="form-label" id="firstNameLabel">First Name <span class="text-danger">*</span></label>
                    <input type="text" name="first_name" class="form-control" value="<?= e($fields['first_name']) ?>">
                </div>
                <div class="col-md-6" id="lastNameWrap">
                    <label class="form-label">Last Name <span class="text-danger" id="lastNameRequired">*</span></label>
                    <input type="text" name="last_name" class="form-control" value="<?= e($fields['last_name']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="<?= e($fields['phone']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($fields['email']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label" id="addressLabel">Address <span id="addressNote" class="text-muted small"></span></label>
                    <input type="text" name="address" class="form-control" value="<?= e($fields['address']) ?>">
                </div>
                <div class="col-md-5">
                    <label class="form-label">City</label>
                    <input type="text" name="city" class="form-control" value="<?= e($fields['city']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">State</label>
                    <input type="text" name="state" class="form-control" value="<?= e($fields['state']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Zip</label>
                    <input type="text" name="zip" class="form-control" value="<?= e($fields['zip']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($fields['notes']) ?></textarea>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save Customer</button>
                    <a href="<?= APP_URL ?>/customers/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function updateLabels() {
    var isCom = document.getElementById('typeCom').checked;
    document.getElementById('firstNameLabel').innerHTML = (isCom ? 'Company Name' : 'First Name') + ' <span class="text-danger">*</span>';
    document.getElementById('lastNameWrap').style.display  = isCom ? 'none' : '';
    document.getElementById('lastNameRequired').style.display = isCom ? 'none' : '';
    document.getElementById('addressNote').textContent = isCom ? '(billing address — locations added separately)' : '(home address — add other properties as locations after saving)';
}
document.querySelectorAll('input[name="type"]').forEach(r => r.addEventListener('change', updateLabels));
updateLabels();
</script>

<?php include __DIR__ . '/../layout_end.php'; ?>
