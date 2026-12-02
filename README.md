# Campus Clinic Appointment & Queue Management

A compact student booking site and staff queue dashboard. The application uses HTML, CSS and browser JavaScript, a PHP JSON API, MySQL storage, and a local Node.js SMS sandbox. SMS messages are simulated and logged; no real messages are sent.

## Requirements

- PHP 8.1+ with PDO MySQL and `mbstring`
- MySQL 8+
- Node.js 18+ (for the SMS sandbox and tests)

## Setup

1. Copy `.env.example` to `.env` and set your MySQL credentials. Set `SMS_SANDBOX_TOKEN` to a private local value and use the same value for both services.
2. Create the database tables by running `src/config/schema.sql` in MySQL.
3. Configure the staff account:

   ```powershell
   php -r "echo password_hash('choose-a-password', PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Put the output in `.env` as `STAFF_PASSWORD_HASH`; set `STAFF_USERNAME` to the desired username.
4. In one terminal, start the sandbox:

   ```powershell
   node src/services/sms-sandbox.js
   ```

5. In another terminal, start the PHP app from the project root:

   ```powershell
   php -S 127.0.0.1:8000 -t src/public src/public/router.php
   ```

6. Open <http://127.0.0.1:8000>. Staff use the **Staff dashboard** link.

If the sandbox is stopped, booking and queue operations still work; the interface reports SMS delivery failure. The sandbox message log is available from PowerShell while the sandbox is running:

```powershell
Invoke-RestMethod -Uri http://127.0.0.1:3100/messages -Headers @{ Authorization = "Bearer your-SMS_SANDBOX_TOKEN" }
```

## Features

- Students select a date and available 15-minute appointment slot; daily queue tokens are generated as `Q-001`, `Q-002`, and so on.
- A public live board refreshes every 10 seconds and exposes only queue token, time, and status.
- Staff sign in to check in appointments, register walk-ins, start and complete consultations, and save consultation notes.
- SMS sandbox confirmations are attempted on booking/walk-in creation. When a visit is completed, checked-in students within the configured near-turn threshold are notified once.
- Staff endpoints require a session and CSRF token. Configure the initial staff password hash before using the dashboard.

## Tests

Run the SMS sandbox tests with Node.js 18 or later:

```powershell
node --test tests/queue.test.js
```

## Project map

- `src/public/` — student booking page, public queue, staff dashboard, and PHP development router
- `src/routes/`, `src/controllers/` — JSON API routing and request handling
- `src/services/` — appointment/queue rules, SMS sender, and Node SMS sandbox
- `src/config/` — environment and database configuration plus MySQL schema
- `docs/` — requirements, test plan, risks, and a use-case diagram
