<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/icons.php';
requireAdmin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);

$service = null;
if ($id) {
    $stmt = $db->prepare("SELECT * FROM services WHERE id = ?");
    $stmt->execute([$id]);
    $service = $stmt->fetch();
    if (!$service) {
        header('Location: ' . APP_URL . '/services/index.php');
        exit;
    }
}

$pageTitle = $id ? 'Edit Service' : 'Add Service';
$errors    = [];
$fields    = [
    'name'        => $service['name']        ?? '',
    'description' => $service['description'] ?? '',
    'icon'        => normalizeServiceIcon((string)($service['icon'] ?? '')),
    'active'      => $service['active']      ?? 1,
    'sort_order'  => $service['sort_order']  ?? 0,
];

// Delete handler
if (isset($_POST['delete_service'])) {
    $db->prepare("DELETE FROM services WHERE id = ?")->execute([$id]);
    flash('success', 'Service deleted.');
    header('Location: ' . APP_URL . '/services/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_service'])) {
    $fields['name']        = trim($_POST['name'] ?? '');
    $fields['description'] = trim($_POST['description'] ?? '');
    $fields['icon']        = normalizeServiceIcon((string)($_POST['icon'] ?? ''));
    $fields['active']      = isset($_POST['active']) ? 1 : 0;
    $fields['sort_order']  = (int)($_POST['sort_order'] ?? 0);

    if ($fields['name'] === '') $errors[] = 'Service name is required.';

    // Icon must be blank, one from the picker, or the value already saved (older emoji icons)
    $storedIcon = normalizeServiceIcon((string)($service['icon'] ?? ''));
    if ($fields['icon'] !== '' && !isPickableServiceIcon($fields['icon']) && $fields['icon'] !== $storedIcon) {
        $errors[] = 'Please choose an icon from the list.';
        $fields['icon'] = $storedIcon;
    }

    if (empty($errors)) {
        if ($id) {
            $db->prepare("UPDATE services SET name=?,description=?,icon=?,active=?,sort_order=? WHERE id=?")
               ->execute([$fields['name'], $fields['description'], $fields['icon'], $fields['active'], $fields['sort_order'], $id]);
            flash('success', 'Service updated. Changes are now live on the website.');
        } else {
            $db->prepare("INSERT INTO services (name,description,icon,active,sort_order) VALUES (?,?,?,?,?)")
               ->execute([$fields['name'], $fields['description'], $fields['icon'], $fields['active'], $fields['sort_order']]);
            $newId = $db->lastInsertId();
            flash('success', 'Service added. You can now add its property fields.');
            header('Location: ' . APP_URL . '/services/properties.php?service_id=' . $newId);
            exit;
        }
        header('Location: ' . APP_URL . '/services/index.php');
        exit;
    }
}

$extraHead = iconStylesheetTags(['fa'], APP_URL . '/assets/vendor');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><?= $id ? 'Edit Service' : 'Add Service' ?></h4>
    <a href="<?= APP_URL ?>/services/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm" style="max-width:560px">
    <div class="card-body">
        <form method="post" novalidate>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">Service Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" value="<?= e($fields['name']) ?>" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Description <span class="text-muted small">(shown on website)</span></label>
                    <input type="text" name="description" class="form-control" value="<?= e($fields['description']) ?>"
                           placeholder="Short description of the service">
                </div>
                <div class="col-12">
                    <label class="form-label">Icon <span class="text-muted small">(shown on the website service card)</span></label>
                    <input type="hidden" name="icon" id="iconValue" value="<?= e($fields['icon']) ?>">
                    <div class="d-flex align-items-center gap-3 mb-2">
                        <div id="iconPreview" class="icon-badge"><?= renderServiceIcon($fields['icon']) ?></div>
                        <div class="small">
                            <div id="iconLabel" class="fw-semibold"><?= $fields['icon'] !== '' ? e(serviceIconLabel($fields['icon']) ?: $fields['icon']) : 'No icon selected' ?></div>
                            <?php if ($fields['icon'] !== '' && parseServiceIcon($fields['icon']) === null): ?>
                                <div class="text-muted">This is an older style icon. Pick one below to replace it.</div>
                            <?php endif; ?>
                            <button type="button" id="iconClear" class="btn btn-link btn-sm p-0">Clear icon</button>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <div class="btn-group btn-group-sm" id="iconSetFilter" role="group" aria-label="Icon set">
                            <button type="button" class="btn btn-outline-primary active" data-set="">All</button>
                            <?php foreach (iconSets() as $setKey => $setInfo): ?>
                                <button type="button" class="btn btn-outline-primary" data-set="<?= e($setKey) ?>"><?= e($setInfo['label']) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <input type="search" id="iconSearch" class="form-control form-control-sm" style="flex:1;min-width:180px"
                               placeholder="Search icons, e.g. house, water, paint, tree" autocomplete="off">
                    </div>
                    <div id="iconGrid" class="icon-grid border rounded p-2">
                        <?php foreach (serviceIconList() as $iconKey => $keywords):
                            [$iconSet, $iconName] = explode(':', $iconKey, 2); ?>
                            <button type="button" class="icon-opt<?= $fields['icon'] === $iconKey ? ' selected' : '' ?>"
                                    data-icon="<?= e($iconKey) ?>" data-set="<?= e($iconSet) ?>"
                                    data-class="<?= e(iconSets()[$iconSet]['classes'] . $iconName) ?>"
                                    data-label="<?= e(serviceIconLabel($iconKey)) ?>"
                                    data-keywords="<?= e($iconName . ' ' . $keywords) ?>"
                                    title="<?= e(serviceIconLabel($iconKey)) ?>">
                                <i class="<?= e(iconSets()[$iconSet]['classes'] . $iconName) ?>"></i>
                            </button>
                        <?php endforeach; ?>
                        <div id="iconNone" class="text-muted small p-2" style="display:none">No icons match your search.</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Sort Order</label>
                    <input type="number" name="sort_order" class="form-control" value="<?= (int)$fields['sort_order'] ?>" min="0">
                    <div class="form-text">Lower numbers appear first.</div>
                </div>
                <div class="col-md-4 d-flex align-items-end pb-1">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="active" id="activeCheck"
                               value="1" <?= $fields['active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="activeCheck">Active</label>
                        <div class="form-text">Inactive services are hidden from the website and job form.</div>
                    </div>
                </div>
                <div class="col-12 d-flex justify-content-between">
                    <div>
                        <button type="submit" class="btn btn-primary">
                            <?= $id ? 'Save Changes' : 'Add Service' ?>
                        </button>
                        <a href="<?= APP_URL ?>/services/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                    </div>
                    <?php if ($id): ?>
                        <button type="submit" name="delete_service" value="1" class="btn btn-outline-danger"
                            onclick="return confirm('Delete this service and all its property definitions? Jobs already created will not be affected.')">
                            Delete
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<?php if ($id): ?>
<div class="mt-3">
    <a href="<?= APP_URL ?>/services/properties.php?service_id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-list-ul"></i> Manage Property Fields
    </a>
</div>
<?php endif; ?>

<style>
.icon-badge{width:64px;height:64px;border-radius:50%;background:#0b66d6;color:#fff;display:grid;place-items:center;font-size:30px;flex:none}
.icon-badge .icon-glyph{font-size:28px}
.icon-grid{display:flex;flex-wrap:wrap;gap:6px;max-height:220px;overflow-y:auto}
.icon-opt{width:44px;height:44px;border:1px solid #dee2e6;border-radius:8px;background:#fff;font-size:20px;line-height:1;cursor:pointer;padding:0}
.icon-opt:hover{background:#e7f1ff;border-color:#0b66d6}
.icon-opt.selected{background:#0b66d6;border-color:#0b66d6;color:#fff}
</style>
<script>
(function () {
    var value   = document.getElementById('iconValue');
    var preview = document.getElementById('iconPreview');
    var label   = document.getElementById('iconLabel');
    var grid    = document.getElementById('iconGrid');
    var search  = document.getElementById('iconSearch');
    var none    = document.getElementById('iconNone');
    var filter  = document.getElementById('iconSetFilter');
    var setKey  = '';

    function select(btn) {
        value.value = btn ? btn.dataset.icon : '';
        preview.innerHTML = btn ? '<i class="' + btn.dataset.class + '"></i>' : '';
        label.textContent = btn ? btn.dataset.label : 'No icon selected';
        grid.querySelectorAll('.icon-opt').forEach(function (b) {
            b.classList.toggle('selected', btn !== null && b === btn);
        });
    }
    function applyFilter() {
        // Accept full class names too: "bi-brush" and "bi bi-brush" both search for "brush"
        var q = search.value.trim().toLowerCase().replace(/^(bi\s+)?bi-/, '').replace(/^(fa-solid\s+)?fa-/, ''), shown = 0;
        grid.querySelectorAll('.icon-opt').forEach(function (b) {
            var hit = (!setKey || b.dataset.set === setKey) && (!q || b.dataset.keywords.indexOf(q) !== -1);
            b.style.display = hit ? '' : 'none';
            if (hit) shown++;
        });
        none.style.display = shown ? 'none' : '';
    }
    grid.addEventListener('click', function (e) {
        var b = e.target.closest('.icon-opt');
        if (b) select(b);
    });
    document.getElementById('iconClear').addEventListener('click', function () { select(null); });
    filter.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-set]');
        if (!b) return;
        setKey = b.dataset.set;
        filter.querySelectorAll('button').forEach(function (x) { x.classList.toggle('active', x === b); });
        applyFilter();
    });
    search.addEventListener('input', applyFilter);
    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
})();
</script>

<?php include __DIR__ . '/../layout_end.php'; ?>
