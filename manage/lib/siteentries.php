<?php
// Site notes and photos: dated notes and photos kept with a customer's location (or with the
// customer, when it has no locations). Employees add entries; only admins delete them.
//
// An entry belongs to the LOCATION. The job it was written about (job_id) is only a reference,
// so deleting or moving a job never removes the entry.
//
// Photos are stored as files in a private folder (UPLOAD_DIR in config.php, default
// manage/uploads) under random names, and are only ever sent to signed-in users through
// files/photo.php. The browser shrinks each photo before upload (about 1600 px), which keeps
// uploads small and removes the GPS location phones add to photos. The server still checks
// every file itself.

require_once __DIR__ . '/invoices.php';   // customerDisplayName()

const SITE_CATEGORIES = [
    'general'  => 'General note',
    'damage'   => 'Damage',
    'before'   => 'Before',
    'after'    => 'After',
    'incident' => 'Incident / other',
];
const SITE_MAX_PHOTOS      = 10;
const SITE_MAX_PHOTO_BYTES = 2097152;   // 2 MB each, the common PHP upload limit
const SITE_MAX_NOTE        = 5000;
const SITE_MAX_DIMENSION   = 6000;      // pixels, longest side
const SITE_MIME_EXT        = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

// ---------------------------------------------------------------- storage

// The uploads folder, created (with a rule that blocks direct web access) if needed.
function siteUploadDir(): string {
    $dir = defined('UPLOAD_DIR') && UPLOAD_DIR !== '' ? rtrim(UPLOAD_DIR, '/\\') : dirname(__DIR__) . '/uploads';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $ht = $dir . '/.htaccess';
    if (is_dir($dir) && !file_exists($ht)) {
        @file_put_contents($ht, "# Private customer photos. They are only served through files/photo.php.\n"
            . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n"
            . "<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n");
        @chmod($ht, 0644);   // the web server must be able to read it
    }
    return $dir;
}

function siteValidFileName(string $name): bool {
    return (bool)preg_match('/^(t_)?[a-f0-9]{32}\.(jpg|png|webp)$/', $name);
}

function sitePhotoUrl(int $photoId, bool $thumb = false): string {
    return APP_URL . '/files/photo.php?id=' . $photoId . ($thumb ? '&thumb=1' : '');
}

function siteUploadErrorText(int $code): string {
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'is larger than the server allows',
        UPLOAD_ERR_PARTIAL                        => 'was only partly uploaded',
        UPLOAD_ERR_NO_FILE                        => 'was not received',
        default                                   => 'could not be uploaded',
    };
}

// Check one uploaded file ($_FILES-style array). Returns ['mime','ext','w','h','bytes'] or ['error' => text].
function siteCheckImage(array $f): array {
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) return ['error' => siteUploadErrorText($err)];
    $tmp = (string)($f['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) return ['error' => 'was not a valid upload'];
    $bytes = (int)filesize($tmp);
    if ($bytes <= 0)                      return ['error' => 'is empty'];
    if ($bytes > SITE_MAX_PHOTO_BYTES)    return ['error' => 'is larger than 2 MB'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!isset(SITE_MIME_EXT[$mime]))     return ['error' => 'is not a JPEG, PNG or WebP image'];
    $info = @getimagesize($tmp);
    if (!$info || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1) return ['error' => 'is not a readable image'];
    if ($info[0] > SITE_MAX_DIMENSION || $info[1] > SITE_MAX_DIMENSION) return ['error' => 'is too many pixels wide or tall'];
    return ['mime' => $mime, 'ext' => SITE_MIME_EXT[$mime], 'w' => $info[0], 'h' => $info[1], 'bytes' => $bytes];
}

// Turn $_FILES['photos'] / $_FILES['thumbs'] (PHP's column-style arrays) into a list of file arrays.
function siteFileList(?array $files): array {
    $out = [];
    if (!$files || !isset($files['name']) || !is_array($files['name'])) return $out;
    foreach ($files['name'] as $i => $_) {
        if ((int)$files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[$i] = ['name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
    }
    return $out;
}

// ---------------------------------------------------------------- adding and removing

// $photos: list of ['file' => $_FILES-style array, 'thumb' => $_FILES-style array|null].
// Returns ['id' => entryId] or ['error' => message]. Nothing is saved if anything is wrong.
function addSiteEntry(PDO $db, int $customerId, ?int $locationId, ?int $jobId, string $category,
                      string $note, ?int $userId, array $photos): array {
    $note = trim($note);
    if (!isset(SITE_CATEGORIES[$category])) return ['error' => 'Choose a type.'];
    if (strlen($note) > SITE_MAX_NOTE)      return ['error' => 'The note is too long (limit ' . SITE_MAX_NOTE . ' characters).'];
    if ($note === '' && !$photos)           return ['error' => 'Add a note or at least one photo.'];
    if (count($photos) > SITE_MAX_PHOTOS)   return ['error' => 'You can add up to ' . SITE_MAX_PHOTOS . ' photos at a time.'];

    // Where does it belong?
    $c = $db->prepare("SELECT COUNT(*) FROM customers WHERE id = ?"); $c->execute([$customerId]);
    if (!$c->fetchColumn()) return ['error' => 'Customer not found.'];
    $n = $db->prepare("SELECT COUNT(*) FROM locations WHERE customer_id = ?"); $n->execute([$customerId]);
    $hasLocations = (bool)$n->fetchColumn();
    if ($locationId) {
        $l = $db->prepare("SELECT COUNT(*) FROM locations WHERE id = ? AND customer_id = ?"); $l->execute([$locationId, $customerId]);
        if (!$l->fetchColumn()) return ['error' => 'That location does not belong to this customer.'];
    } elseif ($hasLocations) {
        return ['error' => 'Choose a location for this entry.'];
    }
    if ($jobId) {
        $j = $db->prepare("SELECT customer_id, location_id FROM jobs WHERE id = ?"); $j->execute([$jobId]);
        $job = $j->fetch();
        if (!$job || (int)$job['customer_id'] !== $customerId || ($locationId && (int)$job['location_id'] !== $locationId)) {
            return ['error' => 'That job is not at this location.'];
        }
    }

    // Check every photo before saving anything
    $checked = [];
    foreach (array_values($photos) as $i => $p) {
        $info = siteCheckImage($p['file']);
        if (isset($info['error'])) return ['error' => 'Photo ' . ($i + 1) . ' ' . $info['error'] . '.'];
        $thumb = null;
        if (!empty($p['thumb'])) {
            $t = siteCheckImage($p['thumb']);
            if (!isset($t['error'])) $thumb = ['file' => $p['thumb'], 'info' => $t];   // a bad thumbnail just falls back to the photo
        }
        $checked[] = ['file' => $p['file'], 'info' => $info, 'thumb' => $thumb];
    }

    // The photo folder only matters when there are photos. A note on its own never touches it.
    $dir = '';
    if ($checked) {
        $dir = siteUploadDir();
        if (!is_dir($dir) || !is_writable($dir)) {
            error_log('Uploads folder is not writable: ' . $dir);
            return ['error' => 'The photo folder is not writable on this server, so photos cannot be saved. You can still save a note without photos. Ask your administrator to check the folder.'];
        }
    }

    $saved = [];   // paths to remove again if something fails
    try {
        $db->beginTransaction();
        $db->prepare("INSERT INTO site_entries (customer_id, location_id, job_id, category, note, created_by) VALUES (?,?,?,?,?,?)")
           ->execute([$customerId, $locationId ?: null, $jobId ?: null, $category, $note !== '' ? $note : null, $userId]);
        $entryId = (int)$db->lastInsertId();
        $ins = $db->prepare("INSERT INTO site_entry_photos (entry_id, file_name, thumb_name, mime, width, height, bytes) VALUES (?,?,?,?,?,?,?)");
        foreach ($checked as $p) {
            $base = bin2hex(random_bytes(16));
            $name = $base . '.' . $p['info']['ext'];
            if (!move_uploaded_file($p['file']['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not store a photo.');
            $saved[] = $dir . '/' . $name; @chmod($dir . '/' . $name, 0644);
            $thumbName = $name;
            if ($p['thumb']) {
                $thumbName = 't_' . $base . '.' . $p['thumb']['info']['ext'];
                if (!move_uploaded_file($p['thumb']['file']['tmp_name'], $dir . '/' . $thumbName)) throw new RuntimeException('Could not store a thumbnail.');
                $saved[] = $dir . '/' . $thumbName; @chmod($dir . '/' . $thumbName, 0644);
            }
            $ins->execute([$entryId, $name, $thumbName, $p['info']['mime'], $p['info']['w'], $p['info']['h'], $p['info']['bytes']]);
        }
        $db->commit();
        return ['id' => $entryId];
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        foreach ($saved as $path) @unlink($path);
        error_log('addSiteEntry failed: ' . $e->getMessage());
        return ['error' => 'Could not save the entry. Nothing was saved.'];
    }
}

// Delete the image files for a set of photo rows.
function siteDeleteFiles(array $photoRows): void {
    $dir = siteUploadDir();
    foreach ($photoRows as $p) {
        foreach (array_unique([$p['file_name'], $p['thumb_name']]) as $name) {
            if (siteValidFileName($name) && is_file($dir . '/' . $name)) @unlink($dir . '/' . $name);
        }
    }
}

// Admin: delete an entry and its photos for good.
function deleteSiteEntry(PDO $db, int $entryId): ?string {
    $stmt = $db->prepare("SELECT file_name, thumb_name FROM site_entry_photos WHERE entry_id = ?");
    $stmt->execute([$entryId]);
    $photos = $stmt->fetchAll();
    $del = $db->prepare("DELETE FROM site_entries WHERE id = ?");
    $del->execute([$entryId]);
    if (!$del->rowCount()) return 'Entry not found.';
    siteDeleteFiles($photos);
    return null;
}

// Call BEFORE deleting a location or customer: the database removes their entries by itself,
// but the image files have to be removed here. $column is 'location_id' or 'customer_id'.
function deleteSiteFilesFor(PDO $db, string $column, int $id): void {
    if (!in_array($column, ['location_id', 'customer_id'], true)) return;
    try {
        $stmt = $db->prepare("SELECT p.file_name, p.thumb_name FROM site_entry_photos p JOIN site_entries e ON e.id = p.entry_id WHERE e.$column = ?");
        $stmt->execute([$id]);
        siteDeleteFiles($stmt->fetchAll());
    } catch (\Throwable $e) {
        error_log('deleteSiteFilesFor failed: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------- reading

// Entries for a location (or, with $locationId null, for a customer that has no locations),
// newest first, with author, job label and photos. Optional category filter or job filter.
function siteEntries(PDO $db, ?int $locationId, int $customerId, ?string $category = null, ?int $jobId = null): array {
    $sql = "SELECT e.*, u.name AS author, j.job_name, j.service_type AS job_service, j.scheduled_date AS job_date
            FROM site_entries e
            LEFT JOIN users u ON u.id = e.created_by
            LEFT JOIN jobs j ON j.id = e.job_id
            WHERE ";
    $params = [];
    if ($jobId) { $sql .= "e.job_id = ?"; $params[] = $jobId; }
    elseif ($locationId) { $sql .= "e.location_id = ?"; $params[] = $locationId; }
    else { $sql .= "e.customer_id = ? AND e.location_id IS NULL"; $params[] = $customerId; }
    if ($category && isset(SITE_CATEGORIES[$category])) { $sql .= " AND e.category = ?"; $params[] = $category; }
    $stmt = $db->prepare($sql . " ORDER BY e.created_at DESC, e.id DESC");
    $stmt->execute($params);
    $entries = $stmt->fetchAll();
    if (!$entries) return [];

    $ids = array_column($entries, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $ps  = $db->prepare("SELECT * FROM site_entry_photos WHERE entry_id IN ($in) ORDER BY id");
    $ps->execute($ids);
    $byEntry = [];
    foreach ($ps->fetchAll() as $p) $byEntry[$p['entry_id']][] = $p;
    foreach ($entries as &$e) $e['photos'] = $byEntry[$e['id']] ?? [];
    return $entries;
}

// Entry counts per location for one customer: [locationId => ['total' => n, 'damage' => n]].
// The key 0 holds entries kept at customer level.
function siteEntryCountsForCustomer(PDO $db, int $customerId): array {
    try {
        $stmt = $db->prepare("SELECT COALESCE(location_id, 0) AS loc, COUNT(*) AS total, SUM(category = 'damage') AS damage
                              FROM site_entries WHERE customer_id = ? GROUP BY loc");
        $stmt->execute([$customerId]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) $out[(int)$r['loc']] = ['total' => (int)$r['total'], 'damage' => (int)$r['damage']];
        return $out;
    } catch (\Throwable $e) {
        return [];   // the site notes tables are not installed yet
    }
}

// For a list of jobs: [jobId => ['total' => n, 'damage' => n]] counting entries kept at the
// job's location (or at customer level when the job has no location).
function siteEntryCountsForJobs(PDO $db, array $jobs): array {
    $out = [];
    try {
        $cache = [];
        foreach ($jobs as $j) {
            $key = ($j['location_id'] ?? null) ? 'l' . $j['location_id'] : 'c' . $j['customer_id'];
            if (!isset($cache[$key])) {
                if ($j['location_id'] ?? null) {
                    $stmt = $db->prepare("SELECT COUNT(*) t, COALESCE(SUM(category='damage'),0) d FROM site_entries WHERE location_id = ?");
                    $stmt->execute([$j['location_id']]);
                } else {
                    $stmt = $db->prepare("SELECT COUNT(*) t, COALESCE(SUM(category='damage'),0) d FROM site_entries WHERE customer_id = ? AND location_id IS NULL");
                    $stmt->execute([$j['customer_id']]);
                }
                $r = $stmt->fetch();
                $cache[$key] = ['total' => (int)$r['t'], 'damage' => (int)$r['d']];
            }
            $out[$j['id']] = $cache[$key];
        }
    } catch (\Throwable $e) {
        return [];
    }
    return $out;
}

// Where to send someone who wants the notes and photos for this job.
function siteLogUrlForJob(array $job): string {
    $base = APP_URL . '/customers/site_log.php?';
    return $base . (($job['location_id'] ?? null) ? 'location_id=' . (int)$job['location_id'] : 'customer_id=' . (int)$job['customer_id'])
                 . '&job_id=' . (int)$job['id'];
}
