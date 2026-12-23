<?php
// Employee time clock.
//
// Times are stored in UTC, to the minute, so hours are right whatever time zone the web server
// or database is in, and across daylight saving changes. Everything shown or typed is in the
// business time zone (TIMEZONE in config.php). An entry belongs to the day it STARTS, so an
// overnight shift counts on the day the person clocked in.
//
// Functions that change data return an error message string (null on success) or
// ['error' => ...] / ['id' => ...]. Employees can only clock themselves in and out; admins fix
// mistakes by editing, adding or voiding entries, and every admin change is logged.

require_once __DIR__ . '/invoices.php';   // validDate(), customerDisplayName()

const TIME_STALE_HOURS     = 16;   // an open entry older than this needs an admin to correct it
const TIME_MAX_ENTRY_HOURS = 24;   // an admin cannot save a single entry longer than this
const PAY_PERIOD_DAYS      = 14;   // every two weeks

// ---------------------------------------------------------------- time zone helpers

function businessTz(): DateTimeZone {
    return new DateTimeZone(TIMEZONE);
}

// Now in UTC, to the minute: 'Y-m-d H:i:00'.
function nowUtc(): string {
    return gmdate('Y-m-d H:i:00');
}

// Business-time 'Y-m-d H:i' (or 'Y-m-d\TH:i' from a datetime-local box) to UTC; null if invalid.
function localToUtc(string $local): ?string {
    $local = str_replace('T', ' ', trim($local));
    $dt = DateTime::createFromFormat('Y-m-d H:i', $local, businessTz());
    if (!$dt || $dt->format('Y-m-d H:i') !== $local) return null;   // also rejects times skipped by daylight saving
    return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:00');
}

function utcToLocal(?string $utc): ?DateTime {
    if (!$utc) return null;
    return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(businessTz());
}

function fmtLocal(?string $utc, string $fmt = 'M j, g:i A'): string {
    $d = utcToLocal($utc);
    return $d ? $d->format($fmt) : '';
}

function localInputValue(?string $utc): string {
    return fmtLocal($utc, 'Y-m-d\TH:i');
}

function localDateOf(string $utc): string {
    return fmtLocal($utc, 'Y-m-d');
}

function tzAbbrev(): string {
    return (new DateTime('now', businessTz()))->format('T');
}

function todayLocal(): string {
    return (new DateTime('now', businessTz()))->format('Y-m-d');
}

// UTC instant of 00:00 on a business-time date.
function dayStartUtc(string $localDate): string {
    return (new DateTime($localDate . ' 00:00:00', businessTz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function addDays(string $date, int $days): string {
    return (new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone('UTC')))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
}

function daysBetween(string $from, string $to): int {
    return (int)round((strtotime($to . ' UTC') - strtotime($from . ' UTC')) / 86400);
}

// ---------------------------------------------------------------- settings and pay periods

function appSetting(PDO $db, string $key, ?string $default = null): ?string {
    $stmt = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $v = $stmt->fetchColumn();
    return $v === false ? $default : $v;
}

function setAppSetting(PDO $db, string $key, string $value): void {
    $db->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
                  ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$key, $value]);
}

function trackJobsEnabled(PDO $db): bool {
    return appSetting($db, 'time_track_jobs', '0') === '1';
}

// First day of any one pay period. Until you choose one, this week's Monday is saved so the
// periods stay put from then on.
function payPeriodAnchor(PDO $db): string {
    $a = appSetting($db, 'pay_period_anchor');
    if ($a && validDate($a)) return $a;
    $n = new DateTime('today', businessTz());
    $a = $n->modify('-' . ((int)$n->format('N') - 1) . ' days')->format('Y-m-d');
    setAppSetting($db, 'pay_period_anchor', $a);
    return $a;
}

// ['start' => 'Y-m-d', 'end' => 'Y-m-d'] (inclusive, business time) of the pay period that
// contains $date, moved by $offset whole periods (-1 = the one before).
function payPeriod(PDO $db, ?string $date = null, int $offset = 0): array {
    $anchor = payPeriodAnchor($db);
    $date   = $date ?: todayLocal();
    $k      = (int)floor(daysBetween($anchor, $date) / PAY_PERIOD_DAYS) + $offset;
    $start  = addDays($anchor, $k * PAY_PERIOD_DAYS);
    return ['start' => $start, 'end' => addDays($start, PAY_PERIOD_DAYS - 1)];
}

function periodLabel(string $start, string $end): string {
    $s = new DateTime($start); $e = new DateTime($end);
    return $s->format('M j') . ' – ' . ($s->format('Y') === $e->format('Y') ? $e->format('M j, Y') : $e->format('M j, Y'));
}

// ---------------------------------------------------------------- hours

function entrySeconds(array $e): int {
    if (empty($e['clock_out'])) return 0;
    return max(0, strtotime($e['clock_out'] . ' UTC') - strtotime($e['clock_in'] . ' UTC'));
}

function hoursDecimal(int $seconds): string {
    return number_format($seconds / 3600, 2, '.', '');
}

function hoursHM(int $seconds): string {
    $m = intdiv($seconds, 60);
    return intdiv($m, 60) . ':' . str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT);
}

// Is this open entry old enough that an admin must correct it?
function isStaleOpen(array $e): bool {
    return empty($e['clock_out']) && (time() - strtotime($e['clock_in'] . ' UTC')) > TIME_STALE_HOURS * 3600;
}

// A CSV cell that a spreadsheet will not run as a formula.
function csvSafe($v): string {
    $v = (string)$v;
    return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
}

// ---------------------------------------------------------------- reading entries

function openTimeEntry(PDO $db, int $userId): ?array {
    $stmt = $db->prepare("SELECT * FROM time_entries WHERE user_id = ? AND status = 'active' AND clock_out IS NULL LIMIT 1");
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: null;
}

// Does [in, out) overlap another active entry of this person? $outUtc null = still open.
function timeOverlap(PDO $db, int $userId, string $inUtc, ?string $outUtc, int $excludeId = 0): bool {
    $stmt = $db->prepare("SELECT COUNT(*) FROM time_entries
                          WHERE user_id = ? AND status = 'active' AND id <> ?
                            AND clock_in < ? AND (clock_out IS NULL OR clock_out > ?)");
    $stmt->execute([$userId, $excludeId, $outUtc ?? '9999-12-31 00:00:00', $inUtc]);
    return (bool)$stmt->fetchColumn();
}

// Entries that START in [startUtc, endUtc), with the person and job. Optionally one person only.
function timeEntriesBetween(PDO $db, string $startUtc, string $endUtc, ?int $userId = null, bool $includeVoid = false): array {
    $sql = "SELECT t.*, u.name AS user_name, u.payroll_id, j.job_name, j.service_type AS job_service
            FROM time_entries t
            JOIN users u ON u.id = t.user_id
            LEFT JOIN jobs j ON j.id = t.job_id
            WHERE t.clock_in >= ? AND t.clock_in < ?";
    $params = [$startUtc, $endUtc];
    if ($userId)       { $sql .= " AND t.user_id = ?"; $params[] = $userId; }
    if (!$includeVoid) { $sql .= " AND t.status = 'active'"; }
    $stmt = $db->prepare($sql . " ORDER BY u.name, t.clock_in");
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function timeEntryHistory(PDO $db, int $entryId): array {
    $stmt = $db->prepare("SELECT l.*, u.name AS by_name FROM time_entry_log l LEFT JOIN users u ON u.id = l.changed_by
                          WHERE l.entry_id = ? ORDER BY l.id DESC");
    $stmt->execute([$entryId]);
    return $stmt->fetchAll();
}

// Totals per person: seconds in each 7-day block of the range, a grand total, and how many
// entries are still open (open entries are not counted until they are closed).
function summarizeTime(array $entries, string $rangeStartLocal, int $weeks): array {
    $rows = [];
    foreach ($entries as $e) {
        if ($e['status'] !== 'active') continue;
        $uid = (int)$e['user_id'];
        if (!isset($rows[$uid])) {
            $rows[$uid] = ['user_id' => $uid, 'name' => $e['user_name'], 'payroll_id' => $e['payroll_id'],
                           'weeks' => array_fill(0, max(1, $weeks), 0), 'total' => 0, 'entries' => 0, 'open' => 0, 'stale' => 0];
        }
        $rows[$uid]['entries']++;
        if (empty($e['clock_out'])) {
            $rows[$uid]['open']++;
            if (isStaleOpen($e)) $rows[$uid]['stale']++;
            continue;
        }
        $sec  = entrySeconds($e);
        $wk   = min(max(0, intdiv(daysBetween($rangeStartLocal, localDateOf($e['clock_in'])), 7)), max(1, $weeks) - 1);
        $rows[$uid]['weeks'][$wk] += $sec;
        $rows[$uid]['total']      += $sec;
    }
    usort($rows, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return $rows;
}

// Jobs an employee might be working on today (their own first), for the optional job picker.
function clockInJobOptions(PDO $db, int $userId): array {
    $stmt = $db->prepare("
        SELECT j.id, j.job_name, j.service_type, c.first_name, c.last_name, l.name AS loc_name,
               (j.assigned_to = ? OR EXISTS (SELECT 1 FROM job_crew jc WHERE jc.job_id = j.id AND jc.user_id = ?)) AS mine
        FROM jobs j
        JOIN customers c ON c.id = j.customer_id
        LEFT JOIN locations l ON l.id = j.location_id
        WHERE j.scheduled_date = ? AND j.status IN ('scheduled','in_progress','complete')
        ORDER BY mine DESC, j.start_time, j.id
    ");
    $stmt->execute([$userId, $userId, todayLocal()]);
    return $stmt->fetchAll();
}

function jobOptionLabel(array $j): string {
    return ($j['job_name'] ?: $j['service_type']) . ' — ' . customerDisplayName($j) . ($j['loc_name'] ? ' (' . $j['loc_name'] . ')' : '');
}

// ---------------------------------------------------------------- employee actions

// Serialises one person's punches so a double tap cannot create two open entries.
function lockUser(PDO $db, int $userId): bool {
    $stmt = $db->prepare("SELECT id FROM users WHERE id = ? FOR UPDATE");
    $stmt->execute([$userId]);
    return (bool)$stmt->fetchColumn();
}

function validJobOrNull(PDO $db, ?int $jobId): ?int {
    if (!$jobId) return null;
    $stmt = $db->prepare("SELECT COUNT(*) FROM jobs WHERE id = ?");
    $stmt->execute([$jobId]);
    return $stmt->fetchColumn() ? $jobId : null;
}

function clockIn(PDO $db, int $userId, ?int $jobId = null): array {
    try {
        $db->beginTransaction();
        if (!lockUser($db, $userId)) { $db->rollBack(); return ['error' => 'Unknown user.']; }
        if (openTimeEntry($db, $userId)) { $db->rollBack(); return ['error' => 'You are already clocked in.']; }
        $now = nowUtc();
        if (timeOverlap($db, $userId, $now, null)) {
            $db->rollBack();
            return ['error' => 'You have another time entry that overlaps right now. Ask an admin to check your time.'];
        }
        $job = trackJobsEnabled($db) ? validJobOrNull($db, $jobId) : null;
        $db->prepare("INSERT INTO time_entries (user_id, clock_in, job_id, created_by) VALUES (?,?,?,?)")->execute([$userId, $now, $job, $userId]);
        $id = (int)$db->lastInsertId();
        $db->commit();
        return ['id' => $id];
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('clockIn failed: ' . $e->getMessage());
        return ['error' => 'Could not clock you in. Please try again.'];
    }
}

// Closes the open entry at the current minute. Shared by clock out and switch job.
function closeOpenEntry(PDO $db, int $userId): ?string {
    $open = openTimeEntry($db, $userId);
    if (!$open) return 'You are not clocked in.';
    if (isStaleOpen($open)) {
        return 'Your shift has been open for more than ' . TIME_STALE_HOURS . ' hours, so it needs an admin to correct it. Please tell your admin the time you actually finished.';
    }
    $now = nowUtc();
    if ($now <= $open['clock_in']) return 'You just clocked in. Wait a minute before clocking out (an admin can void an accidental entry).';
    $db->prepare("UPDATE time_entries SET clock_out = ? WHERE id = ?")->execute([$now, $open['id']]);
    return null;
}

function clockOut(PDO $db, int $userId): ?string {
    try {
        $db->beginTransaction();
        if (!lockUser($db, $userId)) { $db->rollBack(); return 'Unknown user.'; }
        $err = closeOpenEntry($db, $userId);
        if ($err) { $db->rollBack(); return $err; }
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('clockOut failed: ' . $e->getMessage());
        return 'Could not clock you out. Please try again.';
    }
}

// Only when job tracking is on: end the current entry and start the next on another job, with no gap.
function switchJob(PDO $db, int $userId, ?int $jobId): array {
    if (!trackJobsEnabled($db)) return ['error' => 'Job tracking is off.'];
    try {
        $db->beginTransaction();
        if (!lockUser($db, $userId)) { $db->rollBack(); return ['error' => 'Unknown user.']; }
        $err = closeOpenEntry($db, $userId);
        if ($err) { $db->rollBack(); return ['error' => $err]; }
        $now = nowUtc();
        $db->prepare("INSERT INTO time_entries (user_id, clock_in, job_id, created_by) VALUES (?,?,?,?)")
           ->execute([$userId, $now, validJobOrNull($db, $jobId), $userId]);
        $id = (int)$db->lastInsertId();
        $db->commit();
        return ['id' => $id];
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('switchJob failed: ' . $e->getMessage());
        return ['error' => 'Could not switch jobs. Please try again.'];
    }
}

// ---------------------------------------------------------------- admin corrections (all logged)

function logTimeChange(PDO $db, int $entryId, int $byUser, string $action, ?array $old, ?array $new, string $note): void {
    $db->prepare("INSERT INTO time_entry_log (entry_id, changed_by, action, old_in, old_out, new_in, new_out, note) VALUES (?,?,?,?,?,?,?,?)")
       ->execute([$entryId, $byUser, $action, $old['clock_in'] ?? null, $old['clock_out'] ?? null,
                  $new['clock_in'] ?? null, $new['clock_out'] ?? null, substr($note, 0, 255)]);
}

// Add ($entryId = 0) or edit an entry. $inLocal / $outLocal are business-time strings; a blank
// $outLocal leaves the entry open. A reason is required, and is kept in the log.
function saveTimeEntry(PDO $db, int $entryId, int $userId, string $inLocal, string $outLocal, ?int $jobId,
                       string $notes, string $reason, int $byUser): ?string {
    $inUtc  = localToUtc($inLocal);
    $outUtc = trim($outLocal) === '' ? null : localToUtc($outLocal);
    if (!$inUtc)                              return 'Enter a valid clock-in date and time.';
    if (trim($outLocal) !== '' && !$outUtc)   return 'Enter a valid clock-out date and time.';
    $limit = gmdate('Y-m-d H:i:00', time() + 60);
    if ($inUtc > $limit || ($outUtc && $outUtc > $limit)) return 'Times cannot be in the future.';
    if ($outUtc) {
        if ($outUtc <= $inUtc) return 'Clock out must be after clock in.';
        if (strtotime($outUtc . ' UTC') - strtotime($inUtc . ' UTC') > TIME_MAX_ENTRY_HOURS * 3600) {
            return 'An entry cannot be longer than ' . TIME_MAX_ENTRY_HOURS . ' hours. Split it into two entries.';
        }
    }
    if (strlen(trim($reason)) < 3) return 'Enter a reason for the change.';
    if (strlen($notes) > 255 || strlen($reason) > 255) return 'Notes and reasons can be at most 255 characters.';

    try {
        $db->beginTransaction();
        if (!lockUser($db, $userId)) { $db->rollBack(); return 'Choose an employee.'; }
        $old = null;
        if ($entryId) {
            $stmt = $db->prepare("SELECT * FROM time_entries WHERE id = ? FOR UPDATE");
            $stmt->execute([$entryId]);
            $old = $stmt->fetch();
            if (!$old || (int)$old['user_id'] !== $userId) { $db->rollBack(); return 'Time entry not found.'; }
            if ($old['status'] !== 'active') { $db->rollBack(); return 'Restore a voided entry before editing it.'; }
        }
        if (timeOverlap($db, $userId, $inUtc, $outUtc, $entryId)) {
            $db->rollBack();
            return 'This overlaps another time entry for the same person.';
        }
        $job = validJobOrNull($db, $jobId);
        $note = trim($notes) !== '' ? trim($notes) : null;
        if ($entryId) {
            $db->prepare("UPDATE time_entries SET clock_in=?, clock_out=?, job_id=?, notes=?, edited_by=?, edited_at=? WHERE id=?")
               ->execute([$inUtc, $outUtc, $job, $note, $byUser, gmdate('Y-m-d H:i:s'), $entryId]);
            logTimeChange($db, $entryId, $byUser, 'edit', $old, ['clock_in' => $inUtc, 'clock_out' => $outUtc], $reason);
        } else {
            $db->prepare("INSERT INTO time_entries (user_id, clock_in, clock_out, job_id, notes, created_by) VALUES (?,?,?,?,?,?)")
               ->execute([$userId, $inUtc, $outUtc, $job, $note, $byUser]);
            $entryId = (int)$db->lastInsertId();
            logTimeChange($db, $entryId, $byUser, 'create', null, ['clock_in' => $inUtc, 'clock_out' => $outUtc], $reason);
        }
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('saveTimeEntry failed: ' . $e->getMessage());
        return 'Could not save the time entry.';
    }
}

// Void or restore an entry (entries are never deleted).
function setTimeEntryVoid(PDO $db, int $entryId, bool $void, string $reason, int $byUser): ?string {
    if (strlen(trim($reason)) < 3) return 'Enter a reason.';
    try {
        $db->beginTransaction();
        $stmt = $db->prepare("SELECT * FROM time_entries WHERE id = ? FOR UPDATE");
        $stmt->execute([$entryId]);
        $e = $stmt->fetch();
        if (!$e) { $db->rollBack(); return 'Time entry not found.'; }
        if ($void && $e['status'] === 'void')   { $db->rollBack(); return 'Already voided.'; }
        if (!$void && $e['status'] === 'active') { $db->rollBack(); return 'Not voided.'; }
        if (!$void) {
            lockUser($db, (int)$e['user_id']);
            if (timeOverlap($db, (int)$e['user_id'], $e['clock_in'], $e['clock_out'], $entryId)) {
                $db->rollBack();
                return 'This entry now overlaps another entry, so it cannot be restored.';
            }
        }
        $db->prepare("UPDATE time_entries SET status = ?, void_reason = ?, edited_by = ?, edited_at = ? WHERE id = ?")
           ->execute([$void ? 'void' : 'active', $void ? substr(trim($reason), 0, 255) : null, $byUser, gmdate('Y-m-d H:i:s'), $entryId]);
        logTimeChange($db, $entryId, $byUser, $void ? 'void' : 'restore', $e, $e, $reason);
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('setTimeEntryVoid failed: ' . $e->getMessage());
        return 'Could not update the time entry.';
    }
}

// Admin closes an open entry at the current minute.
function adminClockOut(PDO $db, int $entryId, int $byUser): ?string {
    try {
        $db->beginTransaction();
        $stmt = $db->prepare("SELECT * FROM time_entries WHERE id = ? FOR UPDATE");
        $stmt->execute([$entryId]);
        $e = $stmt->fetch();
        if (!$e || $e['status'] !== 'active' || $e['clock_out'] !== null) { $db->rollBack(); return 'That entry is not open.'; }
        if (isStaleOpen($e)) { $db->rollBack(); return 'This entry has been open a long time. Use Edit to enter the real clock-out time.'; }
        $now = nowUtc();
        if ($now <= $e['clock_in']) { $db->rollBack(); return 'Wait a minute before clocking out.'; }
        $db->prepare("UPDATE time_entries SET clock_out = ?, edited_by = ?, edited_at = ? WHERE id = ?")->execute([$now, $byUser, gmdate('Y-m-d H:i:s'), $entryId]);
        logTimeChange($db, $entryId, $byUser, 'clock_out', $e, ['clock_in' => $e['clock_in'], 'clock_out' => $now], 'Clocked out by admin');
        $db->commit();
        return null;
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('adminClockOut failed: ' . $e->getMessage());
        return 'Could not clock the entry out.';
    }
}
