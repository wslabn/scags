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

### Quote Request Form (`index.html` + `submit.php`)
- Service selection, name, phone, email, address, and project description fields
- Submits via fetch (no page reload, no email client popup)
- On success: displays a confirmation modal
- On failure: shows an inline error message
- Server-side: saves the submission to the database and sends an HTML email notification to `sky@scagsexteriorservices.com` via SMTP
- If the email send fails, the submission is still saved to the database

---

## Management System (`/manage`)

### Authentication
- Email and password login with PHP sessions
- Two roles: **admin** and **employee**
- Admins can manage users; employees cannot
- Inactive accounts cannot log in
- An admin cannot deactivate their own account

---

### Dashboard
Landing page after login. Shows:
- **Jobs This Month** — count of jobs scheduled in the current month
- **Revenue This Month** — sum of jobs marked as paid this month
- **Outstanding Invoices** — sum of all jobs with status "invoiced"
- **Expenses This Month** — sum of expenses logged in the current month
- **New Inquiries** — count of unread website form submissions, links to the new inquiries list
- **Upcoming Jobs** — jobs scheduled in the next 7 days with date, customer, service, price, and status
- **Recent Expenses** — the 5 most recent expense entries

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

#### 2. Leads
A lead is a qualified prospect — someone who has been contacted and is worth pursuing.

- Created manually or by converting an inquiry (name, phone, email, address, and service are pre-filled)
- Fields: name, phone, email, property address, service requested, property type (residential/commercial), estimated job value, follow-up date, assigned employee, status, notes
- Statuses: **new**, **contacted**, **quoted**, **won**, **lost**
- Follow-up dates turn **red** when overdue and **yellow** on the day they are due
- Leads list is sortable by follow-up date
- Each lead links back to its original inquiry if one exists
- Quick action buttons: Call, Email, Convert to Customer

#### 3. Convert Lead to Customer
Clicking "Convert to Customer" opens a modal with two options:
- **Convert & Create Job** — creates the customer record and immediately opens a pre-filled job form
- **Convert Only** — creates the customer record and goes to the customer profile

The lead is automatically marked as **won** and linked to the new customer record.

#### 4. Customers
Full customer records with contact information and complete job history.

- Fields: first name, last name, phone, email, address, city, state, zip, notes
- Search by name, phone, email, or city
- Customer detail page shows all jobs with dates, service, price, assigned employee, and status
- Add a new job directly from the customer profile
- Admin-only: delete customer (cascades to their jobs)

#### 5. Jobs
Individual service jobs linked to a customer.

- Fields: customer, assigned employee, service type, scheduled date, price, status, notes
- Service types: House Wash, Driveway/Concrete, Roof Wash, Deck/Fence, Gutter Cleaning, Fleet Wash, Other (free text)
- Statuses: **scheduled**, **in progress**, **complete**, **invoiced**, **paid**
- Filter by status or search by customer name or service
- Admin-only: delete job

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
- Password change is optional on edit — leave blank to keep current password
- Deactivated users cannot log in but their records are preserved
- An admin cannot deactivate their own account

---

## Deployment

### 1. Create the database
In Namecheap cPanel → MySQL Databases: create a database, a user, and grant the user full privileges on that database.

### 2. Import the schema
In phpMyAdmin: select the database → Import → choose `manage/install.sql` → Go.

### 3. Upload files
FTP the entire project to `public_html/`. Structure on the server:
```
public_html/
├── index.html
├── submit.php
├── assets/
└── manage/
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

### 5. First login
- URL: `https://www.scagspressurewashing.com/manage`
- Email: `admin@scagspressurewashing.com`
- Password: `Admin1234!`
- **Change the password immediately after first login.**

---

## Security Notes
- `config.php` is excluded from git via `.gitignore` — never commit live credentials
- All database queries use PDO prepared statements
- All output is escaped with `htmlspecialchars`
- Passwords are hashed with `password_hash` (bcrypt)
- Sessions are regenerated on login
- Role checks are enforced server-side on every page
