# Scags Exterior Services – Management System

Internal CRM and business management system for [scagspressurewashing.com](https://www.scagspressurewashing.com), served from the `/manage` subfolder.

## Stack
- PHP 8+
- MySQL / MariaDB
- Bootstrap 5 + Bootstrap Icons
- PHPMailer 6.9 (SMTP email, no Composer)
- No framework, no build step — upload and run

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
- If the email send fails, the submission is still saved to the database
- The success response is sent to the browser before the email is attempted, so a slow or unreachable mail server never leaves the form stuck on "Sending"
- SMTP connections time out after 10 seconds; failures are written to the PHP error log

---

## Management System (`/manage`)

### Authentication
- Email and password login with PHP sessions
- Two roles: **admin** and **employee**
- Admins only: manage users and services, and delete records (customers, locations, jobs, expenses, inquiries, leads)
- Employees can view, add, and edit customers, locations, inquiries, leads, jobs, and expenses, and can open the Master Schedule by URL (its menu link is shown to admins only)
- Inactive accounts cannot log in
- An admin cannot deactivate their own account

---

### Dashboard
Landing page after login. Shows:
- **Jobs This Month** — count of jobs scheduled in the current month
- **Revenue This Month** — sum of jobs marked as paid this month
- **Outstanding Invoices** — sum of all jobs with status "invoiced"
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

The lead is automatically marked as **won** and linked to the new customer record.

#### 4. Customers
Full customer records with contact information and complete job history.

- **Customer type flag**: residential or commercial — controls which fields and tabs are shown
- **Residential fields**: first name, last name, phone, email, address, city, state, zip, notes
- **Commercial fields**: company name, phone, email, billing address, city, state, zip, notes — plus a Locations tab
- Search by name, phone, email, or city
- Customer detail page shows all jobs with date, start time, location (commercial), service, price, and status
- Add a new job directly from the customer profile
- Admin-only: delete customer (cascades to all their jobs and locations)

#### 5. Locations *(commercial customers only)*
Commercial customers can have multiple service locations, each tracked separately.

- Fields: location name, address, city, state, zip, contact name, contact phone, contact email, billing contact flag, notes
- The **billing contact flag** marks whether a location has its own billing contact or uses the company-level contact — flexible per customer
- Locations appear in a sidebar on the customer profile and in a full manage view
- When adding a job for a commercial customer, a location picker loads automatically via AJAX
- Location contact details appear on the employee schedule view and job details modal

#### 6. Jobs
Individual service jobs linked to a customer, a service, and optionally a location.

- **Job Name** — free text description of the specific work (e.g. "Front driveway and house wash")
- **Service** — dropdown pulled from the database, matches the website form exactly
- **Service Properties** — dynamic fields that appear based on the selected service (e.g. sqft, stories, surfaces, frequency) — stored per job
- Other fields: customer, location (commercial), scheduled date, start time, price, status, lead person, additional crew, notes
- Statuses: **scheduled**, **in progress**, **complete**, **invoiced**, **paid**
- **Lead Person** — the employee responsible for the job
- **Additional Crew** — checkbox list to assign any number of active employees; crew is assembled per job based on availability
- When a job is saved, all assigned crew members receive an **email notification** with the date, time, customer, address, job name, and notes
- When editing a job, only **newly added** crew members are notified
- Filter by status or search by customer name or service
- Admin-only: delete job

---

### Services *(admin only)*
Fully data-driven service management. Changes here update the public website and job form instantly.

- Fields: name, description, icon (emoji/unicode), active flag, sort order
- **Active/inactive toggle** — inactive services are hidden from the website and the job form
- **Sort order** — controls the display order on the website services section and in dropdowns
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

### Expenses
Track business expenses by category.

- Fields: date, category, amount, vendor, notes
- Categories: fuel, equipment, supplies, marketing, labor, misc
- Filter by category and/or month
- Category breakdown sidebar shows totals for the current filter
- Running total displayed in the filter bar
- Admin-only: delete expense

---

### Users *(admin only)*
Manage who can log in to the system.

- Fields: full name, email, role (admin/employee), active status, password
- Password change is optional on edit — leave blank to keep the current password
- Deactivated users cannot log in but their records and job history are preserved
- An admin cannot deactivate their own account

---

## Database Schema

| Table | Purpose |
|---|---|
| `users` | Login accounts and roles |
| `customers` | Residential and commercial customer records |
| `locations` | Service locations for commercial customers |
| `services` | Data-driven service catalog |
| `service_properties` | Field definitions per service |
| `jobs` | Individual service jobs |
| `job_crew` | Junction table linking multiple employees to a job |
| `job_properties` | Stored property values per job |
| `leads` | Qualified prospects in the sales pipeline |
| `quote_requests` | Website form submissions |
| `expenses` | Business expense log |

---

## Deployment

### 1. Create the database
In Namecheap cPanel → MySQL Databases: create a database, a user, and grant the user full privileges on that database.

### 2. Import the schema
In phpMyAdmin: select the database → Import → choose `manage/install.sql` → Go.

Or from the command line: `mysql -u USER -p DBNAME < manage/install.sql`

The script disables foreign key checks while it runs so tables can be created in any order. If an import fails partway, drop and recreate the database before importing again, otherwise you will get "table already exists" errors.

### 3. Upload files
FTP the entire project to `public_html/`. Structure on the server:
```
public_html/
├── index.php
├── submit.php
├── assets/
└── manage/
    ├── lib/phpmailer/
    ├── customers/
    ├── jobs/
    ├── leads/
    ├── inquiries/
    ├── expenses/
    ├── schedule/
    ├── services/
    ├── users/
    └── assets/
```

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

### 5. First login
- URL: `https://www.scagspressurewashing.com/manage`
- Email: `admin@scagspressurewashing.com`
- Password: `Admin1234!`
- **Change the password immediately after first login.**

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
