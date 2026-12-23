<?php
// Site notes and photos for a location (or for a customer that has no locations).
// Any signed-in user can add entries; only admins can delete them.
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/siteentries.php';
requireLogin();

$db         = getDB();
$locationId = (int)($_GET['location_id'] ?? 0);
$customerId = (int)($_GET['customer_id'] ?? 0);
$jobId      = (int)($_GET['job_id'] ?? 0);
$catFilter  = (string)($_GET['cat'] ?? '');
if (!isset(SITE_CATEGORIES[$catFilter])) $catFilter = '';

// ---- what are we looking at?
$location = null;
if ($locationId) {
    $stmt = $db->prepare("SELECT * FROM locations WHERE id = ?");
    $stmt->execute([$locationId]);
    $location = $stmt->fetch();
    if (!$location) { header('Location: ' . APP_URL . '/customers/index.php'); exit; }
    $customerId = (int)$location['customer_id'];
}
$stmt = $db->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$customerId]);
$customer = $stmt->fetch();
if (!$customer) { header('Location: ' . APP_URL . '/customers/index.php'); exit; }

$lstmt = $db->prepare("SELECT * FROM locations WHERE customer_id = ? ORDER BY name");
$lstmt->execute([$customerId]);
$allLocations = $lstmt->fetchAll();
$needsChoice  = !$location && $allLocations;   // the customer has locations, so entries must go on one of them

$selfQuery = $location ? ['location_id' => $locationId] : ['customer_id' => $customerId];
$selfUrl   = APP_URL . '/customers/site_log.php?' . http_build_query($selfQuery);
$isFetch   = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
$errors    = [];

function jsonOut(array $data): void {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// ---- actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$needsChoice) {
    $action = $_POST['action'] ?? '';

    // A request bigger than the server allows arrives completely empty
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $errors[] = 'Those photos are too large to upload together. Try fewer photos at a time.';
    } elseif ($action === 'add') {
        $files  = siteFileList($_FILES['photos'] ?? null);
        $thumbs = siteFileList($_FILES['thumbs'] ?? null);
        $photos = [];
        foreach ($files as $i => $f) $photos[] = ['file' => $f, 'thumb' => $thumbs[$i] ?? null];
        $result = addSiteEntry($db, $customerId, $locationId ?: null, (int)($_POST['job_id'] ?? 0) ?: null,
                               (string)($_POST['category'] ?? 'general'), (string)($_POST['note'] ?? ''),
                               (int)currentUser()['id'], $photos);
        if (isset($result['id'])) {
            flash('success', 'Saved.' . ($photos ? ' ' . count($photos) . ' photo' . (count($photos) === 1 ? '' : 's') . ' added.' : ''));
            if ($isFetch) jsonOut(['ok' => true, 'redirect' => $selfUrl]);
            header('Location: ' . $selfUrl);
            exit;
        }
        $errors[] = $result['error'];
    } elseif ($action === 'delete_entry' && isAdmin()) {
        $err = deleteSiteEntry($db, (int)($_POST['entry_id'] ?? 0));
        if ($err === null) { flash('success', 'Entry deleted.'); header('Location: ' . $selfUrl . ($catFilter ? '&cat=' . urlencode($catFilter) : '')); exit; }
        $errors[] = $err;
    }
    if ($isFetch) jsonOut(['ok' => false, 'error' => implode(' ', $errors)]);
}

// ---- page data
$title = customerDisplayName($customer) . ($location ? ' – ' . $location['name'] : '');
$pageTitle = 'Notes & Photos';
$entries = $needsChoice ? [] : siteEntries($db, $locationId ?: null, $customerId, $catFilter ?: null);

$jobs = [];
if (!$needsChoice) {
    $sql = "SELECT id, job_name, service_type, scheduled_date FROM jobs WHERE customer_id = ? AND "
         . ($locationId ? "location_id = ?" : "location_id IS NULL");
    $params = $locationId ? [$customerId, $locationId] : [$customerId];
    $js = $db->prepare($sql . " ORDER BY scheduled_date DESC, id DESC LIMIT 60");
    $js->execute($params);
    $jobs = $js->fetchAll();
}
$counts = siteEntryCountsForCustomer($db, $customerId);
$catColors = ['general' => 'secondary', 'damage' => 'danger', 'before' => 'info', 'after' => 'success', 'incident' => 'warning text-dark'];
$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="mb-0"><i class="bi bi-camera"></i> Notes &amp; Photos</h4>
        <div class="text-muted">
            <a href="<?= APP_URL ?>/customers/view.php?id=<?= $customerId ?>" class="text-decoration-none"><?= e(customerDisplayName($customer)) ?></a>
            <?php if ($location): ?> › <strong><?= e($location['name']) ?></strong><?php if ($location['address']): ?> · <?= e($location['address'] . ($location['city'] ? ', ' . $location['city'] : '')) ?><?php endif; ?><?php endif; ?>
        </div>
    </div>
    <a href="<?= APP_URL ?>/customers/<?= $location ? 'locations.php?customer_id=' . $customerId : 'view.php?id=' . $customerId ?>" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($successMsg): ?><div class="alert alert-success"><?= e($successMsg) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div><?php endif; ?>

<?php if ($needsChoice): ?>
    <div class="card border-0 shadow-sm" style="max-width:640px">
        <div class="card-header bg-white"><strong>Choose a location</strong></div>
        <div class="list-group list-group-flush">
            <?php foreach ($allLocations as $l): $c = $counts[(int)$l['id']] ?? ['total' => 0, 'damage' => 0]; ?>
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                   href="<?= APP_URL ?>/customers/site_log.php?location_id=<?= (int)$l['id'] ?><?= $jobId ? '&job_id=' . $jobId : '' ?>">
                    <span><strong><?= e($l['name']) ?></strong><?php if ($l['address']): ?><span class="text-muted small"> · <?= e($l['address']) ?></span><?php endif; ?></span>
                    <span>
                        <?php if ($c['damage']): ?><span class="badge bg-danger"><?= $c['damage'] ?> damage</span><?php endif; ?>
                        <span class="badge bg-light text-muted border"><?= $c['total'] ?> entr<?= $c['total'] === 1 ? 'y' : 'ies' ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
<?php else: ?>

<?php if ($location && trim((string)$location['notes']) !== ''): ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <strong><i class="bi bi-info-circle"></i> Site notes</strong>
            <a class="small" href="<?= APP_URL ?>/customers/locations.php?customer_id=<?= $customerId ?>&edit=<?= $locationId ?>">Edit</a>
        </div>
        <div class="card-body"><?= nl2br(e($location['notes'])) ?></div>
    </div>
<?php elseif ($location): ?>
    <div class="text-muted small mb-3">No site notes yet (gate codes, parking, hazards). <a href="<?= APP_URL ?>/customers/locations.php?customer_id=<?= $customerId ?>&edit=<?= $locationId ?>">Add some</a>.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white"><strong>Add a note or photos</strong></div>
    <div class="card-body">
        <form method="post" id="entryForm" enctype="multipart/form-data" action="<?= e($selfUrl) ?>" novalidate>
            <input type="hidden" name="action" value="add">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Type</label>
                    <select name="category" class="form-select">
                        <?php foreach (SITE_CATEGORIES as $k => $label): ?>
                            <option value="<?= $k ?>" <?= (($_POST['category'] ?? 'general') === $k) ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Job <span class="text-muted small">(optional)</span></label>
                    <select name="job_id" class="form-select">
                        <option value="">Not about a specific job</option>
                        <?php foreach ($jobs as $j): ?>
                            <option value="<?= (int)$j['id'] ?>" <?= ((int)($_POST['job_id'] ?? $jobId) === (int)$j['id']) ? 'selected' : '' ?>>
                                <?= e(($j['scheduled_date'] ? date('M j, Y', strtotime($j['scheduled_date'])) . ' · ' : '') . ($j['job_name'] ?: $j['service_type'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Note</label>
                    <textarea name="note" class="form-control" rows="3" maxlength="<?= SITE_MAX_NOTE ?>" placeholder="What happened, or what should the next person know?"><?= e($_POST['note'] ?? '') ?></textarea>
                    <div class="form-text">A note on its own is fine. Photos are optional.</div>
                </div>
                <div class="col-12">
                    <label class="form-label">Photos <span class="text-muted small">(optional, up to <?= SITE_MAX_PHOTOS ?>)</span></label>
                    <input type="file" name="photos[]" id="photoInput" class="form-control" accept="image/*" multiple>
                    <div class="form-text">On a phone this offers the camera or your photo library. Photos are made smaller before they upload.</div>
                    <div id="photoStatus" class="small mt-1"></div>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary" id="saveBtn"><i class="bi bi-check-lg"></i> <span id="saveLabel">Save note</span></button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
    <strong class="me-1">Log</strong>
    <a class="btn btn-sm <?= $catFilter === '' ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e($selfUrl) ?>">All</a>
    <?php foreach (SITE_CATEGORIES as $k => $label): ?>
        <a class="btn btn-sm <?= $catFilter === $k ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e($selfUrl . '&cat=' . $k) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if (empty($entries)): ?>
    <div class="card border-0 shadow-sm"><p class="text-muted p-4 mb-0">Nothing recorded<?= $catFilter ? ' for this type' : ' here yet' ?>.</p></div>
<?php endif; ?>

<?php foreach ($entries as $en): ?>
<div class="card border-0 shadow-sm mb-3 <?= $en['category'] === 'damage' ? 'border-start border-danger border-4' : '' ?>">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <span class="badge bg-<?= $catColors[$en['category']] ?? 'secondary' ?>"><?= e(SITE_CATEGORIES[$en['category']] ?? $en['category']) ?></span>
                <span class="text-muted small ms-1">
                    <?= e(date('M j, Y g:i A', strtotime($en['created_at']))) ?> · <?= e($en['author'] ?? 'a removed user') ?>
                </span>
                <?php if ($en['job_id']): ?>
                    <div class="small mt-1"><i class="bi bi-clipboard-check"></i>
                        <a href="<?= APP_URL ?>/jobs/edit.php?id=<?= (int)$en['job_id'] ?>" class="text-decoration-none"><?= e(($en['job_name'] ?: $en['job_service']) . ($en['job_date'] ? ' · ' . date('M j, Y', strtotime($en['job_date'])) : '')) ?></a></div>
                <?php endif; ?>
            </div>
            <?php if (isAdmin()): ?>
            <form method="post" action="<?= e($selfUrl) ?>" onsubmit="return confirm('Delete this entry<?= $en['photos'] ? ' and its ' . count($en['photos']) . ' photo' . (count($en['photos']) === 1 ? '' : 's') : '' ?>? This cannot be undone.')">
                <input type="hidden" name="action" value="delete_entry"><input type="hidden" name="entry_id" value="<?= (int)$en['id'] ?>">
                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Delete</button>
            </form>
            <?php endif; ?>
        </div>
        <?php if ($en['note']): ?><div class="mb-2"><?= nl2br(e($en['note'])) ?></div><?php endif; ?>
        <?php if ($en['photos']): ?>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($en['photos'] as $ph): ?>
                <a href="<?= e(sitePhotoUrl((int)$ph['id'])) ?>" class="site-photo" data-full="<?= e(sitePhotoUrl((int)$ph['id'])) ?>">
                    <img src="<?= e(sitePhotoUrl((int)$ph['id'], true)) ?>" loading="lazy" alt="Site photo" style="width:110px;height:110px;object-fit:cover;border-radius:8px;border:1px solid #dee2e6">
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>

<div class="modal fade" id="photoModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-dark">
            <div class="modal-header border-0 py-2">
                <a id="photoOpen" href="#" target="_blank" class="btn btn-sm btn-outline-light">Open full size</a>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center p-1"><img id="photoBig" src="" alt="" style="max-width:100%;max-height:80vh"></div>
        </div>
    </div>
</div>

<script>
(function () {
    // ---- open photos in a viewer
    document.addEventListener('click', function (e) {
        var a = e.target.closest('.site-photo');
        if (!a) return;
        e.preventDefault();
        document.getElementById('photoBig').src = a.dataset.full;
        document.getElementById('photoOpen').href = a.dataset.full;
        new bootstrap.Modal(document.getElementById('photoModal')).show();
    });

    // ---- shrink photos in the browser, then upload (also removes the GPS data phones add)
    var form = document.getElementById('entryForm'), input = document.getElementById('photoInput');
    if (!form || !input) return;
    var status = document.getElementById('photoStatus'), btn = document.getElementById('saveBtn');
    var MAX_FULL = 1600, MAX_THUMB = 360, MAX_BYTES = 1500000;

    function say(msg, bad) { status.className = 'small mt-1 ' + (bad ? 'text-danger' : 'text-muted'); status.textContent = msg; }
    var saveLabel = document.getElementById('saveLabel');
    input.addEventListener('change', function () {
        var n = input.files.length;
        say(n ? n + ' photo' + (n === 1 ? '' : 's') + ' selected' : '');
        saveLabel.textContent = n ? 'Save note & photos' : 'Save note';
    });

    function load(file) {
        if (window.createImageBitmap) {
            return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () { return viaImg(file); });
        }
        return viaImg(file);
    }
    function viaImg(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file), img = new Image();
            img.onload = function () { resolve(img); };
            img.onerror = function () { reject(new Error('unreadable')); };
            img.src = url;
        });
    }
    function toBlob(src, max, quality) {
        var w = src.width || src.naturalWidth, h = src.height || src.naturalHeight, s = Math.min(1, max / Math.max(w, h));
        var c = document.createElement('canvas'); c.width = Math.max(1, Math.round(w * s)); c.height = Math.max(1, Math.round(h * s));
        var ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height); ctx.drawImage(src, 0, 0, c.width, c.height);
        return new Promise(function (resolve) { c.toBlob(resolve, 'image/jpeg', quality); });
    }
    async function prepare(file) {
        var src = await load(file), full, q = 0.82, max = MAX_FULL;
        full = await toBlob(src, max, q);
        while (full && full.size > MAX_BYTES && q > 0.5) { q -= 0.12; max = Math.round(max * 0.85); full = await toBlob(src, max, q); }
        var thumb = await toBlob(src, MAX_THUMB, 0.75);
        if (!full || !thumb) throw new Error('unreadable');
        return { full: full, thumb: thumb };
    }

    window.addEventListener('pageshow', function () { btn.disabled = false; });   // coming back with the Back button
    form.addEventListener('submit', async function (e) {
        // No photos chosen: nothing to shrink, so send the note as an ordinary form post
        if (!input.files.length) { btn.disabled = true; return; }   // disabled so a double tap cannot save it twice
        if (!window.fetch || !window.FormData || !window.HTMLCanvasElement) return;   // plain form post instead
        e.preventDefault();
        var files = Array.prototype.slice.call(input.files);
        if (files.length > <?= SITE_MAX_PHOTOS ?>) { say('Please choose at most <?= SITE_MAX_PHOTOS ?> photos.', true); return; }
        btn.disabled = true;
        var fd = new FormData(form);
        fd.delete('photos[]');
        try {
            for (var i = 0; i < files.length; i++) {
                say('Preparing photo ' + (i + 1) + ' of ' + files.length + '…');
                var p = await prepare(files[i]);
                fd.append('photos[]', p.full, 'photo-' + (i + 1) + '.jpg');
                fd.append('thumbs[]', p.thumb, 'thumb-' + (i + 1) + '.jpg');
            }
        } catch (err) {
            say('One of the photos could not be read. Try choosing it again, or take a new photo.', true);
            btn.disabled = false; return;
        }
        say(files.length ? 'Uploading…' : 'Saving…');
        try {
            // getAttribute: a field named "action" inside the form hides the form's own action property
            var res = await fetch(form.getAttribute('action'), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' });
            var data = null;
            try { data = await res.json(); } catch (parseErr) { data = null; }
            if (data && data.ok) { window.location.href = data.redirect; return; }
            if (data && data.error) { say(data.error, true); }
            else if (res.status === 401 || res.status === 403 || res.redirected) { say('You may have been signed out. Reload the page, sign in, and try again.', true); }
            else { say('The server did not accept the upload (error ' + res.status + '). Please try again.', true); }
        } catch (err) {
            say('The upload did not go through. Check your connection and try again.', true);
        }
        btn.disabled = false;
    });
})();
</script>

<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>
