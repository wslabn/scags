# Scags Exterior Services – Management System

Internal CRM and business management system for [scagspressurewashing.com](https://www.scagspressurewashing.com), served from the `/manage` subfolder.

## Stack
- PHP 8+
- MySQL / MariaDB
- Bootstrap 5 (admin pages load it from the jsDelivr CDN) with Bootstrap Icons and Font Awesome Free icons (self-hosted in `manage/assets/vendor/`)
- PHPMailer 6.9 (SMTP email, no Composer)
- No framework, no build step — upload and run

**Requirements:** PHP 8.0 or newer with the `pdo_mysql`, `mbstring`, `fileinfo` and `openssl` extensions, and MySQL or MariaDB. The image library (GD) is **not** needed; photos are resized in the browser.

## What it does, start to finish
1. A visitor fills in the **quote form** on the website. It is saved as an **inquiry** and emailed to the office.
2. You turn the inquiry into a **lead**, follow up (follow-up dates show on the dashboard and schedules), and **convert** it to a **customer**. A customer can have several **locations**, each with **site notes**, and a log of **notes and photos** (for example damage that was already there).
3. You schedule a **job** for the customer (and location), assign a lead person and crew, who get an email. The crew sees the job, the site notes, and any damage on file on **My Schedule**.
4. Employees **clock in and out** on their phones; you review **timesheets** per pay period and export a **CSV** for payroll.
5. When a job is marked **complete**, you are asked whether to invoice it. Invoices start as **drafts**, can bundle several jobs, are **issued** and **emailed** when you are ready, and marking an invoice **paid** marks all its jobs paid.
6. The **dashboard** shows what is ready to bill, what is owed, this month's revenue and expenses, new inquiries and follow-ups.

---

## Public Website

### Homepage (`index.php`)
- Fully data-driven — services section and quote form dropdown are both pulled from the database
- Adding, removing, or reordering a service in the admin panel instantly updates the website
- No hardcoded service lists anywhere on the public site

### Quote Request Form (`index.php` + `submit.php`)
- Service selection, name, phone, email, address, and project description fields
- Submits via fetch (no page reload, no email client popup)
- On success: displays a confirmation modal
- On failure: shows an inline error message
- Server-side: saves the submission to the database and sends an HTML email notification to `sky@scagsexteriorservices.com` via SMTP
- If the email send fails, the submission is still saved to the database, and the failure is recorded on the inquiry in the admin
- The success response is sent to the browser before the email is attempted, so a slow or unreachable mail server never leaves the form stuck on "Sending"
- SMTP connections time out after 10 seconds; failures are written to the PHP error log

---

## Management System (`/manage`)

### Menu
The top menu groups related pages: **Dashboard**, **Customers**, **Jobs** (All Jobs, and the Master Schedule for admins), **Sales** (Leads, Inquiries; a red badge shows new inquiries), **Money** (Invoices and Expenses, admin only; employees see Expenses on its own) and **Admin** (Timesheets, Users, Services; admin only). A **Clock in** button stays in the top bar on every screen size and turns green (**Clocked in**) while you are on the clock. Your name opens a menu with **My Schedule**, **Time Clock** and **Sign Out**.

### Demo walkthrough *(admin only)*
`manage/walkthrough.php` is a step-by-step script for demonstrating every feature, with links to each screen, what to do, what you should see, sample data, and a command to clear the demo data afterwards. Progress ticks are kept in the browser only. It is not linked from the menu; delete the file if you do not want it on the live site.

### Authentication
- Email and password login with PHP sessions
- Two roles: **admin** and **employee**
- Admins only: manage users and services, and delete records (customers, locations, jobs, expenses, inquiries, leads)
- Employees can view, add, and edit customers, locations, inquiries, leads, jobs, and expenses, and can open the Master Schedule by URL (its menu link is shown to admins only)
- Inactive accounts cannot log in
- An admin cannot deactivate their own account

| | Employee | Admin |
|---|---|---|
| Customers, locations, leads, inquiries, jobs, expenses | view, add, edit | also delete |
| Site notes and photos | add and view | also delete |
| Time Clock | clock themselves in and out | also add, edit, void entries, export |
| Timesheets, Invoices | no access | full access |
| Users, Services | no access | full access |
| Master Schedule | opens by URL (no menu link) | menu link |
| Dashboard | yes | yes (with links to invoices) |

---

### Dashboard
Landing page after login. Shows:
- **Jobs This Month** — count of jobs scheduled in the current month
- **Revenue This Month** — invoices paid this month (before tax, by payment date), plus any jobs marked paid by hand that are not on an invoice
- **Ready to Bill** — completed jobs not yet invoiced plus drafts; not counted as outstanding. Links to the invoice list for admins
- **Outstanding Invoices** — issued, unpaid invoices (including tax; drafts are not included), plus any jobs marked invoiced by hand that are not on an invoice. Links to the unpaid invoices for admins
- **Expenses This Month** — sum of expenses logged in the current month
- **New Inquiries** — count of unread website form submissions, links directly to the new inquiries list
- **Open Leads** — count of leads not yet won or lost, links to the leads list
- **Follow-ups Due** — count of open leads with a follow-up date of today or earlier
- **Upcoming Jobs** — jobs scheduled in the next 7 days with date, customer, service, price, and status
- **Recent Expenses** — the 5 most recent expense entries
- **Lead Follow-ups** — overdue follow-ups and those due in the next 7 days, with lead name, service, phone, and assigned employee (overdue in red, due today in yellow)

---

### Workflow: Inquiry → Lead → Customer → Job

The full pipeline from a website visitor to a completed, paid job:

#### 1. Inquiries
Created automatically when someone submits the website quote form.

- Lists all submissions with name, service, phone, email, and status
- Statuses: **new**, **contacted**, **converted**, **closed**
- Opening an inquiry automatically marks it as "contacted"
- Internal notes field for tracking follow-up activity
- **Office Email Notification** status on each inquiry: Sent, Failed (with the error message and time), Pending, or Not recorded for inquiries from before the feature. Failed inquiries also show an "email failed" tag in the list. The inquiry is saved either way
- Quick action buttons: Call, Email, Convert to Lead
- Once converted, the button is replaced with a "Converted" indicator
- Admin-only: delete inquiry (for spam or duplicate submissions). Any lead created from it is kept, with its inquiry link cleared

#### 2. Leads
A lead is a qualified prospect — someone who has been contacted and is worth pursuing.

- Created manually or by converting an inquiry (name, phone, email, address, and service are pre-filled from the inquiry)
- Fields: name, phone, email, property address, service requested, property type (residential/commercial), estimated job value, follow-up date, assigned employee, status, notes
- Statuses: **new**, **contacted**, **quoted**, **won**, **lost**
- Follow-up dates turn **red** when overdue and **yellow** on the day they are due
- Each lead links back to its original inquiry if one exists
- Quick action buttons: Call, Email, Convert to Customer
- Follow-up dates appear on the dashboard, the Master Schedule, and the assigned employee's My Schedule
- Admin-only: delete lead. The original inquiry and any customer created from the lead are kept

#### 3. Convert Lead to Customer
Clicking "Convert to Customer" opens a modal with two options:
- **Convert & Create Job** — creates the customer record and immediately opens a pre-filled job form with customer and service already filled in
- **Convert Only** — creates the customer record and goes to the customer profile

The lead is automatically marked as **won** and linked to the new customer record. A lead whose property type is **commercial** becomes a commercial customer (the lead's name is used as the company name), so locations can be added; residential leads are split into first and last name.

#### 4. Customers
Full customer records with contact information and complete job history.

- **Customer type flag**: residential or commercial — controls the name fields (first/last name or company name)
- **Residential fields**: first name, last name, phone, email, address, city, state, zip, notes
- **Commercial fields**: company name, phone, email, billing address, city, state, zip, notes
- Search by name, phone, email, or city
- Customer detail page shows all jobs with date, start time, location (when the customer has locations), service, price, and status
- Add a new job directly from the customer profile
- Admin-only: delete customer (cascades to all their jobs and locations)

#### 5. Locations *(any customer)*
Every customer, residential or commercial, can have multiple service locations, each tracked separately. Examples: a franchise with several stores, or a homeowner with a rental property or lake house.

- Fields: location name, address, city, state, zip, contact name, contact phone, contact email, billing contact flag, notes
- The **billing contact flag** marks whether a location has its own billing contact or uses the company-level contact — flexible per customer
- Locations appear in a sidebar on the customer profile and in a full manage view
- When adding a job for a customer that has locations, a location picker loads automatically via AJAX
- A customer can have any number of locations (for example, a franchise with several stores). **A job for a customer that has locations must have a location selected**, and the location must belong to that customer
- Location contact details appear on the employee schedule view and job details modal

#### 5a. Site notes and photos
Each location keeps two kinds of information.

- **Site notes** — the location's permanent notes: gate code, parking, pets, hazards. Edit them on the Locations page. They are shown to the crew on **My Schedule** when they open a job at that location
- **Notes & photos** — a dated log for the location, newest first. Any signed-in user (including employees on their phones) can add an entry; only **admins can delete** entries. Each entry has:
  - a **type**: general note, **damage** (including damage that was already there), before, after, or incident / other. Damage entries are marked in red
  - a note, photos, or both. **A note on its own is fine; photos are optional** (up to 10, and the phone offers the camera or the photo library). An entry needs at least a note or one photo
  - an optional **job** it is about. The job is only a reference: **the entry stays with the location**, so deleting a job never removes it
  - who added it and when. Entries cannot be edited after saving, so the record stays honest
- Open the log from a location's camera button on the Locations page or the customer page, from a job's page ("Notes & photos for this job"), or from **Notes & Photos** in the job details on My Schedule. When a location has damage reports on file, My Schedule shows **"Existing damage: review before you start"**
- A customer **with** locations must pick a location for each entry. A customer **without** locations keeps its notes and photos on the customer itself (Notes & photos on the customer page)
- Filter the log by type. Deleting a location or customer removes its notes and photo files too

**How photos are handled**
- The browser shrinks each photo to about 1600 pixels before uploading (about 300 KB), which fits any host's upload limit and works on a mobile connection. It also strips the GPS location phones embed in photos. A small thumbnail is made at the same time
- The server still checks every file itself: it must really be a JPEG, PNG or WebP image under 2 MB and 6000 pixels, and the stored file type is taken from the content, never from the file name. A script renamed to `.jpg` is refused
- Photos are saved under random names in a **private folder** (`manage/uploads` by default, set `UPLOAD_DIR` in `config.php` to move it, for example above the public web folder on cPanel). The folder blocks direct web access and is excluded from git. Photos are only ever shown through a page that requires sign-in
- The uploads folder must be **writable by the web server** and **backed up along with the database**. After resizing, about 1,000 photos is roughly 300 MB, so keep an eye on your hosting storage quota

#### 6. Jobs
Individual service jobs linked to a customer, a service, and optionally a location.

- **Job Name** — free text description of the specific work (e.g. "Front driveway and house wash")
- **Service** — dropdown pulled from the database, matches the website form exactly
- **Service Properties** — dynamic fields that appear based on the selected service (e.g. sqft, stories, surfaces, frequency) — stored per job
- Other fields: customer, location, scheduled date, start time, price, status, lead person, additional crew, notes
- Statuses: **scheduled**, **in progress**, **complete**, **invoiced**, **paid**
- **Lead Person** — the employee responsible for the job
- **Additional Crew** — checkbox list to assign any number of active employees; crew is assembled per job based on availability
- When a job is saved, all assigned crew members receive an **email notification** with the date, time, customer, address, job name, and notes
- When editing a job, only **newly added** crew members are notified
- The Jobs list and the dashboard's Upcoming Jobs show each job's location under the customer name
- Filter by status or search by customer name, service, or location name, address or city
- Admin-only: delete job (not allowed while the job is on an invoice)

---

### Services *(admin only)*
Fully data-driven service management. Changes here update the public website and job form instantly.

- Fields: name, description, icon, active flag, sort order
- **Icon picker** — choose from 164 icons in a searchable grid, filtered by set (All, Bootstrap Icons, Font Awesome), with a live preview in the round blue badge used on the website
- The database stores the set and name (for example `bi:house-door-fill` or `fa:paint-roller`). Only icons listed in `manage/lib/icons.php` are accepted, and a bare name is read as Bootstrap Icons
- Both sets are self-hosted in `manage/assets/vendor/`, so the public site does not depend on a CDN. The home page loads a set's files only when a service uses it
- To offer another icon, add its name and search keywords to `bootstrapIconList()` or `fontAwesomeIconList()` in `manage/lib/icons.php`. Font Awesome icons must be free solid icons
- **Active/inactive toggle** — inactive services are hidden from the website and the job form
- **Sort order** — controls the display order on the website services section and in dropdowns
- Services saved with an older emoji icon still display; picking an icon replaces it
- Pre-seeded with 6 services: Residential Pressure Washing, Commercial Pressure Washing, Irrigation, Landscape, Painting, Epoxy Flooring

#### Service Properties
Each service has its own set of property fields that appear on the job form when that service is selected.

- Field types: text, number, select (dropdown), checkbox (multi-select), textarea
- Select and checkbox types have comma-separated options defined in the admin
- Fields have a sort order to control their display sequence
- Pre-seeded property fields per service:

| Service | Properties |
|---|---|
| Residential Pressure Washing | Stories, Approx Sqft, House Material, Surfaces |
| Commercial Pressure Washing | Approx Sqft, Number of Buildings, Surfaces, Frequency |
| Irrigation | Service Type, Number of Zones, Water Source, Controller Type |
| Landscape | Service Type, Lot Size, Frequency |
| Painting | Interior/Exterior, Approx Sqft, Surfaces, Number of Colors |
| Epoxy Flooring | Surface Type, Approx Sqft, Surface Condition, Finish Type |

---

### Schedule

#### Master Schedule
- The menu link is shown to admins only, but the page is not restricted: any logged-in user can open `schedule/index.php` directly
- Shows all jobs grouped by day in agenda/list format
- Filterable by date range, employee (shows jobs where that person is lead or crew), and status
- Each day shows time, job name, service, customer, location/address, full crew list, price, and status
- Direct link to edit any job
- Lead follow-ups (open leads only) appear on their date alongside jobs; the employee filter matches the lead's assigned employee, and follow-ups are hidden when filtering by job status

#### My Schedule *(all employees)*
- Each employee sees only their own jobs — jobs where they are the lead or a crew member
- Grouped by day, shows time, job name, service, customer, location, address with a **Google Maps link**, and location contact details
- **Details button** on each job opens a modal showing all job info including all service-specific property values (sqft, surfaces, etc.)
- Modal footer includes a call button, directions link, and admin edit link
- Lead follow-ups assigned to the employee appear on their date alongside jobs
- Paid jobs are excluded
- Filterable by date range

---

### Invoices *(admin only)*
One invoice bills one customer for one or more jobs. Marking the invoice paid marks every job on it paid.

- **Create** — Invoices → New Invoice (or New Invoice on a customer's page). Pick the customer, tick the completed jobs to bill, adjust the amount on any line, set an optional sales tax % and notes, then choose **Save as Draft** or **Create & Issue Now**. For customers with several locations you can bill all locations on one invoice or filter to one
- **Draft invoices** — a draft holds an invoice until you are ready to bill. It has its invoice number from the start, but its jobs stay **complete**, it is **not counted as outstanding**, and it has no due date. A draft can be edited (change amounts and tax, remove jobs, add more completed jobs), printed as a preview, or discarded; discarding returns its jobs to Ready to bill
- **Issue** — turns a draft into a real unpaid invoice. Choose **Issue & Email** (sets the dates, bills it, and emails the customer in one step) or **Issue Only** (bills it without emailing; email it later). The jobs become **invoiced**, it counts as outstanding, and the due date (default 15 days) starts. If the email cannot be sent, the invoice is still issued and can be resent
- **Per job or in batches** — you choose each time. Bill one job on its own with a new draft, or keep adding a customer's completed jobs to one draft and issue it when you bill (for example monthly for a customer with several locations)
- **When a job is marked complete** (on Add Job or Edit Job, by an admin) a prompt asks: create a new draft for it, add it to a draft the customer already has, or **Not now**. Nothing is billed or emailed by the prompt. Employees are not prompted
- **Ready to bill** — completed jobs that are not on any invoice, plus drafts. It is shown on the dashboard, on the invoice list (by customer, with links to invoice the jobs or view the drafts), and on each customer's page. It is separate from Outstanding, which only counts issued, unpaid invoices
- Only **complete** jobs that are not already on an invoice or draft can be billed. A job can be on only one invoice or draft at a time
- Invoices are numbered `INV-0001`, `INV-0002`, and so on, assigned when the draft or invoice is created (so discarding a draft leaves a gap in the sequence). Each line keeps a copy of the job's description, date, location and amount, so an invoice does not change if the job is edited later
- **Mark Paid** — enter the date received, method (cash, check, card, bank transfer, other) and an optional reference such as a check number. The invoice and **all** of its jobs become **paid**, in one step
- **Mark Unpaid** — undoes a payment entered by mistake; the jobs go back to invoiced
- **Void** — cancels an unpaid invoice; its jobs go back to complete and can be invoiced again. A voided invoice can then be deleted. Paid invoices must be marked unpaid first
- **Print / PDF** — a clean printable invoice with your company details, the customer, line items (with locations), tax, total, and a PAID or VOID stamp where it applies. Use the browser's Print, or Save as PDF in the print dialog. Company details are set in `invoiceCompany()` in `manage/lib/invoices.php`
- Unpaid invoices past their due date show as **Overdue**. The invoice list has a Ready to bill panel and filters by status (draft, unpaid, overdue, paid, void) and searches by invoice number or customer, and shows unpaid, overdue and paid-this-month totals
- While a job is on an invoice or draft, its customer, price and status are locked on the job page, and the job cannot be deleted (void the invoice, or remove the job from the draft, first). A customer with invoices cannot be deleted
- **Email Invoice** — sends the invoice to the customer in the body of the email (items with locations, tax, total, due date, your notes, and an optional personal message). The address is filled in from the customer record and can be changed for that send. A paid invoice is sent as a receipt. A copy can go to the office address (`NOTIFY_EMAIL`). Voided invoices cannot be emailed
- **Email status** — every attempt is logged. Each invoice shows **Not emailed**, **Emailed** or **Email failed** (the newest attempt), with a history of each send: who sent it, to what address, when, and the error message for failures. The invoice list has an Email column too. Sending waits up to 10 seconds for the mail server, then reports the failure
- Uses the same SMTP settings as the other emails. Optional `SMTP_SECURE` in `config.php` (`'ssl'` by default for port 465, `'tls'` for port 587, or `'none'`) applies to invoice email only

---

### Expenses
Track business expenses by category.

- Fields: date, category, amount, vendor, notes
- Categories: fuel, equipment, supplies, marketing, labor, misc
- Filter by category and/or month
- Category breakdown sidebar shows totals for the current filter
- Running total displayed in the filter bar
- Admin-only: delete expense

---

### Time Clock
Employees and admins clock in and out for payroll. Hours are listed per pay period and exported as CSV for a separate payroll system.

- **Clocking in and out** — the **Time Clock** page (mobile friendly, in the menu for everyone). One big Clock In button; once in, it shows the start time, a running timer, and a Clock Out button. Employees clock out for breaks and meals and clock back in afterwards. A menu badge shows **In** while you are clocked in. The page also shows today's hours, the pay period total, and the last 14 days
- **Times come from the server**, not the phone, and are recorded to the minute. Nobody can be clocked in twice, even with a double tap. The running timer uses the server's clock too
- **Forgotten clock-outs** — a shift open for more than 16 hours cannot be closed by the employee. The page tells them to ask an admin, and the Timesheets page flags it **needs review**. This stops a forgotten clock-out from turning into a huge paid shift
- **Timesheets** *(admin only)* — hours per employee for a **pay period** (every 14 days), with Week 1 and Week 2 columns, a total in decimal hours (7.58) and h:mm, previous and next period buttons, a custom date range (up to 92 days), and an employee filter. Each employee's individual entries are listed below with their hours. An entry counts on the day it **starts**, so an overnight shift counts on the day it began. Open entries are flagged and are not counted until clocked out
- **Corrections are admin only.** Admins can add an entry, edit clock-in and clock-out times, clock someone out, or void an entry (voided entries are kept, struck through, and can be restored). Every change requires a **reason** and is recorded in the entry's history with who made it, when, and the old and new times. Entries cannot overlap, cannot be in the future, and cannot be longer than 24 hours. Entries are never deleted
- **CSV export** — *Export Totals* (one row per employee: payroll ID, name, period, weekly hours, total hours) and *Export All Entries* (one row per clock in and out, in local time, with hours, job and notes). Open and voided entries are left out. Files open in Excel, and cells that could run as spreadsheet formulas are neutralised. There is no payroll-system-specific format yet; add one when you have chosen a provider
- **Payroll ID** — an optional field on each user, included in the CSV so rows match your payroll system
- **Settings** (on the Timesheets page) — the date a pay period starts (periods repeat every 14 days from it; the default is the Monday of the week the feature was first used) and **Track time by job**. Hours are not rounded: times are exact to the minute and hours are shown to two decimals
- **Track time by job** *(off by default)* — when on, clocking in offers an optional job (today's jobs, the employee's own first) and a **Switch job** button that ends one entry and starts the next with no gap. Timesheets show a Job column. Totals are the same whether it is on or off, so it can be turned on later without affecting hours already recorded

#### Time zones and hosting
`TIMEZONE` in `config.php` (default `America/New_York`) is the business time zone. The hosting server and its database can be in any time zone. Clock-in and clock-out times are stored in UTC and shown in the business time zone, so hours are correct across daylight saving changes, and the database connection is set to the same zone so dates in reports and the dashboard follow it as well.

---

### Users *(admin only)*
Manage who can log in to the system.

- Fields: full name, email, role (admin/employee), active status, payroll ID (optional), password
- Password change is optional on edit — leave blank to keep the current password
- Deactivated users cannot log in but their records and job history are preserved
- An admin cannot deactivate their own account

---

## Database Schema

| Table | Purpose |
|---|---|
| `users` | Login accounts and roles |
| `customers` | Residential and commercial customer records |
| `locations` | Service locations for any customer (with their site notes) |
| `site_entries` | Dated notes kept with a location or customer (damage, before/after, incidents) |
| `site_entry_photos` | The photos on an entry; the image files are in the private uploads folder |
| `services` | Data-driven service catalog |
| `service_properties` | Field definitions per service |
| `jobs` | Individual service jobs |
| `job_crew` | Junction table linking multiple employees to a job |
| `job_properties` | Stored property values per job |
| `leads` | Qualified prospects in the sales pipeline |
| `quote_requests` | Website form submissions |
| `invoices` | Invoices: customer, dates, tax, total, payment details |
| `invoice_emails` | Log of each attempt to email an invoice: sent or failed, to whom, and the error |
| `invoice_items` | The jobs billed on each invoice, with a copy of the description, date, location and amount |
| `time_entries` | Clock in and out entries (stored in UTC; voided, never deleted) |
| `time_entry_log` | History of every admin change to a time entry |
| `app_settings` | Settings changed from the admin pages (pay period start, track time by job) |
| `expenses` | Business expense log |

---

## Deployment

### 1. Create the database
In Namecheap cPanel → MySQL Databases: create a database, a user, and grant the user full privileges on that database.

### 2. Import the schema
In phpMyAdmin: select the database → Import → choose `manage/install.sql` → Go.

Or from the command line: `mysql -u USER -p DBNAME < manage/install.sql`

The script disables foreign key checks while it runs so tables can be created in any order. If an import fails partway, drop and recreate the database before importing again, otherwise you will get "table already exists" errors.

#### Upgrading an existing database
A new install needs only `install.sql`; **skip the migrations**. They are for a database that was created from an older `install.sql`. Run them once each, in order, and only the ones you have not run yet:
```
mysql -u USER -p DBNAME < manage/migrations/001_service_icon_names.sql
mysql -u USER -p DBNAME < manage/migrations/002_service_icon_set_prefix.sql
mysql -u USER -p DBNAME < manage/migrations/003_inquiry_email_status.sql
mysql -u USER -p DBNAME < manage/migrations/004_invoices.sql
mysql -u USER -p DBNAME < manage/migrations/005_invoice_emails.sql
mysql -u USER -p DBNAME < manage/migrations/006_invoice_drafts.sql
mysql -u USER -p DBNAME < manage/migrations/007_time_clock.sql
mysql -u USER -p DBNAME < manage/migrations/008_site_entries.sql
```
`001` widens `services.icon` and converts the six default services from emoji to icon names. `002` adds the `bi:` set prefix. `003` adds the inquiry email status columns; run it once only. Until it is run, the quote form still works but email results are not shown. `004` adds the invoice tables and must be run before the Invoices pages, the dashboard totals or the job pages are used; they depend on it. `005` adds the invoice email log and must be run before the Invoices pages are used. `006` adds the draft status and must be run before drafts are used. `007` adds the time clock tables and the payroll ID on users; run it once only, before the Time Clock and Timesheets pages and the Users pages are used. `008` adds the site notes and photos tables; run it before the Locations, customer, job and My Schedule pages are used (they link to them).

### 3. Upload files
FTP the project to `public_html/`. Structure on the server:
```
public_html/
├── index.php
├── submit.php
├── assets/
├── docs/                 (reference copies of the older home pages; optional, can be left out)
└── manage/
    ├── lib/              (PHPMailer and the shared code)
    ├── migrations/
    ├── customers/
    ├── jobs/
    ├── leads/
    ├── inquiries/
    ├── expenses/
    ├── invoices/
    ├── schedule/
    ├── time/
    ├── files/            (serves site photos to signed-in users)
    ├── services/
    ├── users/
    ├── uploads/          (created on the first photo upload; private; never in git)
    └── assets/           (css, js, vendor icon files)
```

**If an old `index.html` is still on the server, rename or delete it.** Web servers serve `index.html` before `index.php`, so the old static page would hide the new database-driven one. Reference copies of the old pages are in `docs/`.

### 4. Configure
Copy `manage/config.example.php` to `manage/config.php` and fill in:
```php
define('DB_NAME', 'cpanelusername_dbname');
define('DB_USER', 'cpanelusername_dbuser');
define('DB_PASS', 'your_db_password');
define('APP_URL', 'https://www.scagspressurewashing.com/manage');
define('SMTP_PASS', 'your_email_password');
```
Namecheap prefixes database and user names with your cPanel username (e.g. `username_dbname`).

The SMTP host, port, from address, and notification address are pre-configured for `scagsexteriorservices.com` in `config.example.php`. Only the password needs to be added.

Other settings in `config.php`:
- `TIMEZONE` — the **business** time zone (default `America/New_York`). The hosting server and database can be in any time zone; dates, reports and the time clock all follow this setting. If you create `config.php` from an older copy of the example file, make sure `getDB()` also sets the database time zone (see `config.example.php`)
- `UPLOAD_DIR` *(optional)* — where site photos are stored. Defaults to `manage/uploads`. Use a folder **outside** the public web folder if your host allows it. The web server must be able to write to it, and it must be included in backups
- `SMTP_SECURE` *(optional)* — `'ssl'` (default, port 465), `'tls'` (port 587) or `'none'`; used for invoice email

### 5. First login
- URL: `https://www.scagspressurewashing.com/manage`
- Email: `admin@scagspressurewashing.com`
- Password: `Admin1234!`
- **Change the password immediately after first login.**

### 6. Go-live checklist
- [ ] Change the default admin password, and add real users
- [ ] Put the real SMTP password in `config.php`, and send a test quote and a test invoice email; check the **Email** status on each
- [ ] Set `TIMEZONE`, and the pay period start date (Timesheets → Settings)
- [ ] Make sure `manage/uploads` (or `UPLOAD_DIR`) is writable by the web server, and add it to your backups along with the database
- [ ] Use HTTPS, and set `APP_URL` to the exact address people use
- [ ] Block web access to `manage/install.sql`, `manage/migrations/` and `manage/config.example.php` (for example with a deny rule in cPanel), or delete them from the live server after installing
- [ ] Delete `manage/walkthrough.php` and `docs/` if you do not want them on the live site
- [ ] Rename or delete any old `index.html`
- [ ] Set up `scripts/deploy.sh` (step 7) and do a `--dry-run` before the first real deploy; back up the site folder and database first
- [ ] Remove demo customers, jobs and entries (the walkthrough page ends with the command)

### 7. Deploying updates
After the first upload, push changes to the live server with `scripts/deploy.sh` (run from this project folder on your development machine):

1. **One time:** in cPanel create an SSH key (Manage SSH Keys), authorize it, and save the private key on your development machine, for example as `~/.ssh/namecheap_deploy` with `chmod 600`. Test it: `ssh -i ~/.ssh/namecheap_deploy -p 21098 CPANELUSER@SERVERNAME` (Namecheap uses port 21098)
2. **One time:** copy `scripts/deploy.env.example` to `scripts/deploy.env` and fill in the user, server name, key path and the folder the live site is in. This file stays on your machine and is never committed
3. **Each update:** commit your changes, then `scripts/deploy.sh --dry-run` to see what would change, then `scripts/deploy.sh` and confirm. Also `git push` so GitHub matches the live site
4. **If it prints "DATABASE: run these new migration files"**, run them on the live database. A deploy never changes the database

What the script does and does not do:
- It sends **only committed files** (it exports the last commit), so uncommitted edits, your local `config.php` and the photos folder can never go live by accident. It refuses to run with uncommitted changes or from any branch except `main`
- It leaves out `install.sql`, the migrations, `docs/`, the design mockup in `assets/`, the demo walkthrough, the README and the scripts themselves
- It **never deletes anything** on the server, so the live `config.php` and photos are safe. A file you delete from the project must be deleted on the server by hand
- Files arrive with the right permissions (644 for files, 755 for folders)
- Your SSH key has a passphrase, so you type it when the script connects

---

## Credits
- [Bootstrap Icons](https://icons.getbootstrap.com/) — MIT license
- [Font Awesome Free](https://fontawesome.com/) 6.5.2 (solid style) — icons CC BY 4.0, fonts SIL OFL 1.1, code MIT. License text is in `manage/assets/vendor/fontawesome/LICENSE.txt`

---

## Security Notes
- `config.php` is excluded from git via `.gitignore` — never commit live credentials (`.env`, `*.log`, and `*.bak` files are also ignored)
- The default admin password in `install.sql` is public in this repo; change it on every install
- All database queries use PDO prepared statements
- All output is escaped with `htmlspecialchars`
- Passwords are hashed with `password_hash` (bcrypt)
- Sessions are regenerated on login
- Every management page requires login; admin-only pages and delete actions are checked server-side
- Employees can see all jobs and the full schedule; My Schedule is a filtered view of their own jobs, not an access restriction
- Site photos are stored under random names in a private folder, checked on upload (real image type, size and pixel limits), and only sent to signed-in users with headers that stop the browser treating them as anything but images
- Time clock entries are never deleted, and every admin correction is logged with who, when, old and new values, and a reason; invoices keep a copy of what was billed, and voided invoices are kept until an admin deletes them
- CSV exports neutralise cells that a spreadsheet could run as formulas
