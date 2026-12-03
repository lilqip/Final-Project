# PickleballVenue

Web application for **court rentals** and **Open Play** pickleball sessions, built on PHP, Microsoft SQL Server (`sqlsrv`), Bootstrap 5.3.3, and vanilla JavaScript.

## Prerequisites
- PHP 8.1+ with the `sqlsrv` extension enabled
- Microsoft SQL Server (Express or Developer/Standard)
- A local web server (PHP built-in server, Apache, IIS, or XAMPP)

## Setup Instructions
1. **Create the database and base schema:**
   - Run `pickleballs.sql` against your SQL Server instance to create `[pickleballs]` and the base tables.

## Demo Accounts
| Role | Username | Password | Landing Page |
| :--- | :--- | :--- | :--- |
| **Player** | `player_demo` | `PlayerDemo123!` | `user_main_page.php` |
| **Venue Manager** | `manager_demo` | `ManagerDemo123!` | `court_owner_main_page.php` |


