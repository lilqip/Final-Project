# PickleballVenue

Web application for **court rentals** and **Open Play** pickleball sessions, built on PHP, Microsoft SQL Server (`sqlsrv`), Bootstrap 5.3.3, and vanilla JavaScript.

## Prerequisites
- PHP 8.1+ with the `sqlsrv` extension enabled
- Microsoft SQL Server (Express or Developer/Standard)
- A local web server (PHP built-in server, Apache, IIS, or XAMPP)

## Setup Instructions
1. **Create the database and base schema:**
   - Run `pickleballs.sql` against your SQL Server instance to create `[pickleballs]` and the base tables.
2. **Apply migrations (non-destructive):**
   - Run `migrations/001_schema_hardening_and_features.sql` in SSMS or `sqlcmd`.
3. **Load demo seed data:**
   - Run `migrations/seed.sql` to create demo venues, courts, open play sessions, blocked hours, and demo accounts.
   - Optionally run `php migrations/seed_demo_passwords.php` to refresh bcrypt password hashes on the demo accounts.
4. **Configure environment variables (optional):**
   - Copy `.env.example` to `.env` and adjust if your SQL Server instance differs from `lilqip01\SQLEXPRESS`:
     - `PB_DB_SERVER` (default: `lilqip01\SQLEXPRESS`)
     - `PB_DB_NAME` (default: `pickleballs`)
     - `PB_DB_UID` (default: empty for Windows Authentication)
     - `PB_DB_PWD` (default: empty)
     - `PB_DB_TRUST_CERT` (default: `true`)
5. **Run locally:**
   ```bash
   php -S localhost:8000
   ```
   Open `http://localhost:8000/Welcome_Page.html` or `http://localhost:8000/login.html`.

## Demo Accounts
| Role | Username | Password | Landing Page |
| :--- | :--- | :--- | :--- |
| **Player** | `player_demo` | `PlayerDemo123!` | `user_main_page.php` |
| **Venue Manager** | `manager_demo` | `ManagerDemo123!` | `court_owner_main_page.php` |

## Running Tests
```bash
php tests/BookingLogicTest.php
```
