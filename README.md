# Scags Pressure Washing – Management System

Internal management system for [scagspressurewashing.com](https://www.scagspressurewashing.com), served from `/manage`.

## Stack
- PHP 8+
- MySQL / MariaDB
- Bootstrap 5
- No framework, no Composer, no build step

## Modules
- **Dashboard** – jobs this month, revenue, outstanding invoices, expenses
- **Customers** – full CRUD, search, job history per customer
- **Jobs** – full CRUD, filter by status, linked to customers and employees
- **Expenses** – full CRUD, filter by category and month, category totals
- **Users** – admin-only, add/edit/deactivate employees

## Setup

### 1. Database
Create a MySQL database and import the schema:
```bash
mysql -u root -p your_database < manage/install.sql
```

### 2. Config
Copy the example config and fill in your credentials:
```bash
cp manage/config.example.php manage/config.php
```
Edit `manage/config.php` with your DB credentials and `APP_URL`.

### 3. Deploy
Upload the `manage/` folder to `public_html/manage/` on the server.

## Default Login
- **Email:** admin@scagspressurewashing.com
- **Password:** Admin1234!
- Change the password immediately after first login.
