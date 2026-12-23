<?php
// CSV export of hours for payroll (admin). Open entries (someone still clocked in) and voided
// entries are left out. Opens fine in Excel and imports into most payroll systems.
//   type=summary  one row per employee: weekly hours and total for the range
//   type=detail   one row per clock in/out entry
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/timeclock.php';
requireAdmin();

$db   = getDB();
$type = ($_GET['type'] ?? 'summary') === 'detail' ? 'detail' : 'summary';
$from = trim($_GET['from'] ?? '');
$to   = trim($_GET['to'] ?? '');
if (!validDate($from) || !validDate($to) || $from > $to || daysBetween($from, $to) > 92) {
    $pp = payPeriod($db);
    $from = $pp['start']; $to = $pp['end'];
}
$userId  = (int)($_GET['user'] ?? 0) ?: null;
$entries = timeEntriesBetween($db, dayStartUtc($from), dayStartUtc(addDays($to, 1)), $userId, false);
$weeks   = (int)ceil((daysBetween($from, $to) + 1) / 7);

$filename = 'timesheet-' . $type . '-' . $from . '_to_' . $to . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");   // byte order mark so Excel reads the file as UTF-8

if ($type === 'detail') {
    fputcsv($out, ['Payroll ID', 'Employee', 'Date', 'Clock In', 'Clock Out', 'Hours', 'Job', 'Notes']);
    foreach ($entries as $e) {
        if (empty($e['clock_out'])) continue;
        fputcsv($out, [
            csvSafe($e['payroll_id'] ?? ''), csvSafe($e['user_name']),
            localDateOf($e['clock_in']), fmtLocal($e['clock_in'], 'Y-m-d H:i'), fmtLocal($e['clock_out'], 'Y-m-d H:i'),
            hoursDecimal(entrySeconds($e)), csvSafe($e['job_name'] ?: ($e['job_service'] ?? '')), csvSafe($e['notes'] ?? ''),
        ]);
    }
} else {
    $head = ['Payroll ID', 'Employee', 'Period Start', 'Period End'];
    if ($weeks >= 2 && $weeks <= 4) for ($w = 1; $w <= $weeks; $w++) $head[] = 'Week ' . $w . ' Hours';
    array_push($head, 'Total Hours', 'Total h:mm');
    fputcsv($out, $head);
    foreach (summarizeTime($entries, $from, $weeks) as $s) {
        $row = [csvSafe($s['payroll_id'] ?? ''), csvSafe($s['name']), $from, $to];
        if ($weeks >= 2 && $weeks <= 4) foreach ($s['weeks'] as $sec) $row[] = hoursDecimal($sec);
        array_push($row, hoursDecimal($s['total']), hoursHM($s['total']));
        fputcsv($out, $row);
    }
}
fclose($out);
