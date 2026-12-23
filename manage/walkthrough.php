<?php
// Admin-only demo script. Walks through every feature with links and expected results.
// Checkbox progress is stored in the browser only (localStorage). Safe to delete before go-live.
require_once __DIR__ . '/auth.php';
requireAdmin();
$pageTitle = 'Demo Walkthrough';
$siteUrl   = preg_replace('#/manage/?$#', '', APP_URL);
$a         = APP_URL;

// Each step: title, where to go (label => url), what to do, what you should see.
$steps = [
    [
        'title' => 'Public website and quote form',
        'links' => ['Open the website' => $siteUrl . '/'],
        'do'    => [
            'Scroll to the Services section. Point out that every service card comes from the database.',
            'Fill in the quote form: pick a service, name "Jane Demo", phone 813-555-0100, an email, an address, and a short message.',
            'Click <strong>Send Request</strong>.',
        ],
        'see'   => [
            'A "Request Sent!" confirmation modal appears right away.',
            'Submitting with the name or phone empty shows an inline error instead.',
        ],
        'note'  => 'The notification email to the office only arrives once SMTP is set up. The request is saved either way, and the inquiry page shows whether the email was Sent or Failed.',
    ],
    [
        'title' => 'Inquiries',
        'links' => ['Dashboard' => "$a/dashboard.php", 'Inquiries' => "$a/inquiries/index.php"],
        'do'    => [
            'On the Dashboard, note <strong>New Inquiries</strong> shows 1. The Inquiries menu item also has a red badge.',
            'Open Inquiries and click <strong>View</strong> on Jane Demo.',
            'Add an internal note, such as "Called, wants quote for Saturday", and click Save.',
        ],
        'see'   => [
            'Opening the inquiry changes its status from new to contacted automatically.',
            'The Call and Email buttons use the customer\'s phone and email.',
        ],
    ],
    [
        'title' => 'Convert an inquiry to a lead',
        'links' => ['Inquiries' => "$a/inquiries/index.php", 'Leads' => "$a/leads/index.php"],
        'do'    => [
            'On the inquiry, click <strong>Convert to Lead</strong>.',
            'Name, phone, email, address, and service are already filled in. Set an estimated value (for example 450), a follow-up date of <strong>today or tomorrow</strong>, and assign yourself.',
            'Click save.',
        ],
        'see'   => [
            'The inquiry now shows "Converted to Lead".',
            'The lead appears on the Leads page with its follow-up date. Overdue dates are red and today is yellow.',
        ],
    ],
    [
        'title' => 'Follow-ups on the dashboard and schedules',
        'links' => ['Dashboard' => "$a/dashboard.php", 'Master Schedule' => "$a/schedule/index.php", 'My Schedule' => "$a/schedule/my.php"],
        'do'    => [
            'On the Dashboard, show the <strong>Open Leads</strong> and <strong>Follow-ups Due</strong> cards and the Lead Follow-ups table.',
            'Open the Master Schedule and My Schedule. Make sure the date range covers the follow-up date.',
        ],
        'see'   => [
            'The lead appears on its date as a yellow-edged "Follow up" row, with a phone link and a View Lead button.',
            'My Schedule only shows leads assigned to the logged-in user.',
        ],
    ],
    [
        'title' => 'Convert a lead to a customer and create a job',
        'links' => ['Leads' => "$a/leads/index.php"],
        'do'    => [
            'Open the lead and click <strong>Convert to Customer</strong>, then <strong>Convert &amp; Create Job</strong>.',
            'The job form opens with the customer and service pre-filled. Pick a scheduled date and time, set a price, and choose yourself as lead person.',
            'Note the <strong>Service Details</strong> fields that appear for the chosen service (stories, square feet, surfaces, and so on). Fill in a few.',
            'Click save.',
        ],
        'see'   => [
            'The lead is now marked won and linked to the new customer.',
            'You land on the customer profile with the job listed.',
        ],
        'note'  => 'If crew members are selected, they would each get an email. That needs SMTP, so no emails are sent tonight and the job still saves.',
    ],
    [
        'title' => 'Customers and multiple locations',
        'links' => ['Customers' => "$a/customers/index.php", 'Add Customer' => "$a/customers/add.php"],
        'do'    => [
            'Use the search box to find Jane Demo by name or phone.',
            'Add a second customer with type <strong>commercial</strong>, for example "Demo Plaza LLC".',
            'Open the commercial customer, click <strong>Manage</strong> under Locations, and add a location with a site contact. Then open Jane Demo and add a second property (for example "Lake House"). Residential customers can have locations too.',
            'Click <strong>Add Job</strong> from that customer. Try saving without choosing a location. Then add a second location and schedule a job at each one.',
        ],
        'see'   => [
            'A location dropdown loads automatically on the job form for any customer that has locations, and a location must be chosen once the customer has any.',
            'The Jobs list and the Dashboard show which location each job is for.',
            'Residential customers do not show the location field.',
        ],
    ],
    [
        'title' => 'Site notes and photos',
        'links' => ['Customers' => "$a/customers/index.php", 'My Schedule' => "$a/schedule/my.php"],
        'do'    => [
            'Open the commercial customer, then <strong>Manage</strong> under Locations. Edit a location and fill in <strong>Site notes</strong> (for example a gate code and "dog in back yard").',
            'Click the <strong>camera button</strong> on a location. Choose type <strong>Damage</strong>, write a note ("cracked paver by the door, already there"), pick a job if you like, add one or two photos, and <strong>Save</strong>. On a phone, Add Photos offers the camera.',
            'Click a photo to open it larger. Sign in as an employee and add another entry; note that an employee has no Delete button.',
            'Open <strong>My Schedule</strong> and a job at that location: the site notes, a red <strong>existing damage</strong> reminder, and a <strong>Notes &amp; Photos</strong> button appear.',
            'Open the job from the Jobs list: the card at the top shows the notes and photos recorded about it.',
        ],
        'see'   => [
            'The entry stays with the location. If you delete the job it was about, the entry is still there.',
            'Photos are only visible to signed-in users and cannot be opened by a plain web address. Only an admin can delete an entry.',
            'Photos are made smaller on the phone before uploading, so they upload quickly on cellular.',
        ],
    ],
    [
        'title' => 'Jobs and status flow',
        'links' => ['Jobs' => "$a/jobs/index.php"],
        'do'    => [
            'Open the Jobs list and try the status filter and the search box.',
            'Edit the job and step its status through <strong>scheduled, in progress, complete, invoiced, paid</strong>.',
            'Return to the Dashboard after setting <strong>invoiced</strong>, then again after <strong>paid</strong>.',
        ],
        'see'   => [
            'Invoiced jobs add their price to <strong>Outstanding Invoices</strong>.',
            'Paid jobs move that amount into <strong>Revenue This Month</strong> (for jobs scheduled this month).',
        ],
    ],
    [
        'title' => 'Employee schedule view',
        'links' => ['My Schedule' => "$a/schedule/my.php", 'Master Schedule' => "$a/schedule/index.php"],
        'do'    => [
            'Assign the job to yourself (lead person) with a date in the next few days.',
            'On My Schedule, click <strong>Details</strong> on the job.',
            'On the Master Schedule, try the employee and status filters.',
        ],
        'see'   => [
            'The details window shows the address (with a Google Maps link), site contact, crew, notes, and the service-specific fields.',
            'Paid jobs drop off My Schedule.',
        ],
    ],
    [
        'title' => 'Invoicing',
        'links' => ['Invoices' => "$a/invoices/index.php", 'New Invoice' => "$a/invoices/add.php", 'Jobs' => "$a/jobs/index.php"],
        'do'    => [
            '<strong>Per job:</strong> edit a job and set its status to <strong>complete</strong>. A prompt asks whether to invoice it. Choose <strong>Create a new draft invoice</strong>.',
            '<strong>In a batch:</strong> complete a second job for the same customer and choose <strong>Add it to a draft this customer already has</strong>. (Or use <strong>New Invoice</strong>, tick several jobs, and <strong>Save as Draft</strong>.)',
            'Open the draft. Point out that it has a number but is only a draft. Change an amount, add a tax %, remove or add a job, and click <strong>Save Draft</strong>. Check the dashboard: <strong>Ready to Bill</strong> includes it, <strong>Outstanding</strong> does not.',
            'Click <strong>Print / PDF</strong> to show the preview (stamped DRAFT).',
            'Click <strong>Issue &amp; Email</strong>: set the dates, confirm the customer\'s address, add a message, and send. (<strong>Issue Only</strong> bills it without emailing.) The jobs become invoiced and it now counts as outstanding.',
            'Open one of the jobs: its status, price and customer are locked and a note points to the invoice.',
            'Look at the <strong>Email</strong> box on the right. If you chose Issue Only, click <strong>Email Invoice</strong> to send it now.',
            'Back on the invoice, click <strong>Mark Paid</strong>, choose a method, and confirm.',
        ],
        'see'   => [
            'Jobs stay <strong>complete</strong> while an invoice is a draft, switch to <strong>invoiced</strong> when it is issued, and <strong>all</strong> of them switch to <strong>paid</strong> when you mark the one invoice paid.',
            'The Dashboard\'s Ready to Bill covers completed jobs and drafts. Outstanding Invoices goes up only when the invoice is issued and back down when it is paid. Revenue This Month goes up when it is paid.',
            'Mark Unpaid reverses a payment; Void cancels an unpaid invoice and frees its jobs to be billed again.',
            'The invoice shows <strong>Emailed</strong> or <strong>Email failed</strong> with the reason and a history of each send, and the invoice list has an Email column. Emailing needs the mail server to be reachable.',
        ],
    ],
    [
        'title' => 'Time clock and timesheets',
        'links' => ['Time Clock' => "$a/time/clock.php", 'Timesheets' => "$a/time/index.php", 'Users' => "$a/users/index.php"],
        'do'    => [
            'Open the <strong>Time Clock</strong> page (best shown on a phone, signed in as an employee). Tap <strong>Clock In</strong>: the timer starts and the menu shows an <strong>In</strong> badge.',
            'Tap <strong>Clock Out</strong>. (If you try within the first minute, it asks you to wait. For the demo, an admin can add an entry instead.)',
            'As an admin, open <strong>Timesheets</strong>: hours per employee for the pay period, with Week 1 and Week 2 columns.',
            'Click <strong>Add Entry</strong>, pick an employee, enter a clock-in and clock-out time, and give a reason. Then click <strong>Edit</strong> on it, change a time, and open the entry again to see its history.',
            'Click <strong>Void</strong> on an entry, enter a reason, then tick <strong>Show voided</strong> and <strong>Restore</strong> it.',
            'Click <strong>Export Totals (CSV)</strong> and open the file; this is what goes to the payroll system. Set a <strong>Payroll ID</strong> on a user and export again.',
        ],
        'see'   => [
            'Employees can only clock themselves in and out. Only admins can add, edit, void or export.',
            'Every change is recorded with who, when, the old and new times, and the reason. Nothing is ever deleted.',
            'An employee who forgets to clock out cannot close an entry open for more than 16 hours; it shows as <strong>needs review</strong> for an admin to fix.',
            'Times are in the business time zone and correct even though the hosting server may be elsewhere. <strong>Track time by job</strong> is in Settings and is off for now.',
        ],
    ],
    [
        'title' => 'Expenses',
        'links' => ['Expenses' => "$a/expenses/index.php", 'Add Expense' => "$a/expenses/add.php"],
        'do'    => [
            'Add two or three expenses in different categories (fuel, supplies, equipment).',
            'Filter by category and by month.',
        ],
        'see'   => [
            'The category breakdown and running total update with the filter.',
            'The Dashboard shows Expenses This Month and the five most recent entries.',
        ],
    ],
    [
        'title' => 'Services (admin)',
        'links' => ['Services' => "$a/services/index.php", 'Website' => $siteUrl . '/'],
        'do'    => [
            'Click <strong>Properties</strong> on a service to show the custom fields for that service.',
            'Add a new service, such as "Gutter Cleaning". Search the icon picker (try "water" or "tools"), click an icon to see it in the badge preview, and set a sort order. Then reload the website in another tab.',
            'Mark the service inactive and reload the website again.',
        ],
        'see'   => [
            'The new service appears on the website and in the quote form dropdown with no code change.',
            'Inactive services disappear from the website and the job form.',
        ],
    ],
    [
        'title' => 'Users and roles (admin)',
        'links' => ['Users' => "$a/users/index.php", 'Add User' => "$a/users/add.php"],
        'do'    => [
            'Add an employee account (role: employee) with a password of at least 8 characters.',
            'Open a private browser window, sign in as that employee, and look at the menu.',
            'Try to deactivate your own admin account.',
        ],
        'see'   => [
            'Employees do not see Users or Services in the menu, and cannot use the delete buttons.',
            'An admin cannot deactivate their own account.',
            'Deactivated users cannot sign in.',
        ],
    ],
    [
        'title' => 'Cleaning up spam and duplicates (admin)',
        'links' => ['Inquiries' => "$a/inquiries/index.php", 'Leads' => "$a/leads/index.php"],
        'do'    => [
            'Submit another quote from the website with the name "Spam Test".',
            'Open it in Inquiries and click the red <strong>Delete</strong> button. Confirm.',
            'Do the same from a lead\'s page.',
        ],
        'see'   => [
            'The entry is removed and you return to the list with a confirmation message.',
            'Customers, jobs, expenses, and locations can be deleted by admins as well.',
        ],
    ],
];

include __DIR__ . '/layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Demo Walkthrough</h4>
    <div class="text-muted small"><span id="doneCount">0</span> of <?= count($steps) ?> steps done</div>
</div>

<div class="progress mb-4" style="height:8px">
    <div class="progress-bar" id="progressBar" style="width:0%"></div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-bold">Before you start</h6>
        <ul class="mb-2">
            <li>Signed in as an <strong>admin</strong>. This page is hidden from employees.</li>
            <li>The database has no customers, leads, jobs, or expenses, so the demo starts from a blank slate.</li>
            <li>Keep the website open in a second tab so you can show changes appearing on the public page.</li>
        </ul>
        <h6 class="fw-bold mt-3">Be upfront about</h6>
        <ul class="mb-0">
            <li><strong>Email is not live yet.</strong> The office notification and the crew assignment emails need the SMTP password and an outbound connection. Everything else works without them.</li>
            <li>The default admin password must be changed before the site goes live.</li>
        </ul>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-bold">Sample data to use</h6>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <tbody>
                    <tr><td class="text-muted" style="width:170px">Residential customer</td><td>Jane Demo · 813-555-0100 · 123 Main St, Plant City</td></tr>
                    <tr><td class="text-muted">Commercial customer</td><td>Demo Plaza LLC · 813-555-0142 · site contact "Mike Manager"</td></tr>
                    <tr><td class="text-muted">Job</td><td>"Front driveway and house wash" · $450 · Residential Pressure Washing</td></tr>
                    <tr><td class="text-muted">Expenses</td><td>Fuel $62.40 · Supplies $118.00 · Equipment $240.00</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="accordion mb-4" id="steps">
<?php foreach ($steps as $i => $st): $n = $i + 1; ?>
    <div class="accordion-item border-0 shadow-sm mb-2">
        <h2 class="accordion-header">
            <button class="accordion-button <?= $i ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#step<?= $n ?>">
                <input type="checkbox" class="form-check-input me-3 step-check" data-step="<?= $n ?>" onclick="event.stopPropagation()">
                <span class="fw-semibold"><?= $n ?>. <?= e($st['title']) ?></span>
            </button>
        </h2>
        <div id="step<?= $n ?>" class="accordion-collapse collapse <?= $i ? '' : 'show' ?>" data-bs-parent="#steps">
            <div class="accordion-body">
                <div class="mb-3 d-flex flex-wrap gap-2">
                    <?php foreach ($st['links'] as $label => $url): ?>
                        <a href="<?= e($url) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-box-arrow-up-right"></i> <?= e($label) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                <div class="row g-4">
                    <div class="col-md-6">
                        <p class="text-uppercase text-muted small fw-bold mb-2">What to do</p>
                        <ol class="mb-0 ps-3">
                            <?php foreach ($st['do'] as $line): ?><li class="mb-1"><?= $line ?></li><?php endforeach; ?>
                        </ol>
                    </div>
                    <div class="col-md-6">
                        <p class="text-uppercase text-muted small fw-bold mb-2">What you should see</p>
                        <ul class="mb-0 ps-3">
                            <?php foreach ($st['see'] as $line): ?><li class="mb-1"><?= $line ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                </div>
                <?php if (!empty($st['note'])): ?>
                    <div class="alert alert-warning py-2 mt-3 mb-0 small"><?= e($st['note']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-bold">Resetting after the demo</h6>
        <p class="small text-muted mb-2">Clears all demo records (customers, locations, jobs, leads, inquiries, invoices, site notes and photos, time entries, expenses) and keeps users, services and settings. Run it from a terminal, not from this page.</p>
        <pre class="bg-light p-3 small mb-2"><code>mysql -u USER -p DBNAME -e "SET FOREIGN_KEY_CHECKS=0;
TRUNCATE invoice_emails; TRUNCATE invoice_items; TRUNCATE invoices;
TRUNCATE site_entry_photos; TRUNCATE site_entries;
TRUNCATE time_entry_log; TRUNCATE time_entries;
TRUNCATE job_properties; TRUNCATE job_crew; TRUNCATE jobs; TRUNCATE locations;
TRUNCATE leads; TRUNCATE customers; TRUNCATE quote_requests; TRUNCATE expenses;
SET FOREIGN_KEY_CHECKS=1;"
find manage/uploads -type f ! -name .htaccess -delete</code></pre>
        <p class="small text-muted mb-0">The last line removes the demo photo files. Also delete any employee accounts you created on the Users page.</p>
    </div>
</div>

<script>
(function () {
    var key = 'scagsWalkthrough';
    var done = {};
    try { done = JSON.parse(localStorage.getItem(key)) || {}; } catch (e) {}
    var boxes = document.querySelectorAll('.step-check');
    function refresh() {
        var n = 0;
        boxes.forEach(function (b) { if (b.checked) n++; });
        document.getElementById('doneCount').textContent = n;
        document.getElementById('progressBar').style.width = (n / boxes.length * 100) + '%';
    }
    boxes.forEach(function (b) {
        b.checked = !!done[b.dataset.step];
        b.addEventListener('change', function () {
            done[b.dataset.step] = b.checked;
            try { localStorage.setItem(key, JSON.stringify(done)); } catch (e) {}
            refresh();
        });
    });
    refresh();
})();
</script>

<?php include __DIR__ . '/layout_end.php'; ?>
