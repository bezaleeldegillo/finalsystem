# MediSched

MediSched is a lightweight PHP + MySQL appointment booking and management app.

## What is included

- Separate login and registration pages
- Client, staff, and admin roles
- Appointment booking and rescheduling
- Staff approval, cancellation, completion, and client messaging
- Admin user, service, and availability management
- Local calendar sync and notification queues
- Responsive dashboard UI with live slot loading and summary refresh

## System Flow

The current MediSched workflow is designed around a simple booking cycle with role-based management:

1. A user registers or logs in through the local authentication pages.
2. After login, the dashboard loads based on the user role:
   - Clients can browse services, select dates, and book appointments.
   - Staff can manage their assigned appointments and availability.
   - Administrators can manage users, services, and schedules.
3. When a client selects a service, date, and optional staff member, the frontend calls `api.php?action=slots` to fetch matching availability in real time.
4. The user picks an open slot or enters a date and time manually.
5. The system validates the service, checks staff availability, and creates the appointment record.
6. Appointments can then be approved, rescheduled, cancelled, completed, or marked as paid by staff or administrators, depending on role access.
7. The dashboard refreshes summary counts and the next appointment automatically so users always see current information.
8. Notification and calendar-related features are queued locally and can be extended later with external services.

### Overall Flow

```text
Registration / Login
        ->
Role-Based Dashboard
        ->
View Services and Availability
        ->
Load Live Slots
        ->
Book Appointment
        ->
Optional Payment Tracking
        ->
Confirmation and Notifications
        ->
Staff / Admin Management
        ->
Live Summary and Status Updates
```

## Requirements

- PHP 8.1 or newer
- MySQL or MariaDB with the `pdo_mysql` extension enabled
- XAMPP or any local PHP web server
- A MySQL database user with permission to create tables, and optionally create the database on first run

## Run locally

1. Put the project in your web root, for example `C:\xampp\htdocs\medisched`.
2. Start Apache and MySQL in XAMPP.
3. Copy `.env.example` to `.env` and add your OAuth credentials:
   - `MS_GOOGLE_CLIENT_ID` and `MS_GOOGLE_CLIENT_SECRET` for Google sign-in
   - `MS_FACEBOOK_APP_ID` and `MS_FACEBOOK_APP_SECRET` for Facebook sign-in
4. Optional database overrides in `.env`:
   - `MS_DB_HOST` defaults to `127.0.0.1`
   - `MS_DB_PORT` defaults to `3306`
   - `MS_DB_NAME` defaults to `medisched`
   - `MS_DB_USER` defaults to `root`
   - `MS_DB_PASS` defaults to an empty password
4. Open `http://localhost/medisched/` in your browser.
5. Use `login.php` to sign in, or `register.php` to create a new client account.

The app creates its MySQL schema automatically on first run and uses MySQL only.

### Google sign-in setup

1. Create an OAuth client in [Google Cloud Console](https://console.cloud.google.com/apis/credentials).
2. Choose **Web application** as the client type.
3. Add this authorized redirect URI:
   - `http://localhost/medisched/login.php`
4. Copy the client ID and secret into `.env`.

### Facebook sign-in setup

1. Create an app in [Meta for Developers](https://developers.facebook.com/).
2. Add the **Facebook Login** product.
3. Under Facebook Login settings, add this valid OAuth redirect URI:
   - `http://localhost/medisched/login.php`
4. Copy the app ID and app secret into `.env`.

## Notes

- Google and Facebook sign-in work once credentials are added to `.env`.
- Google Calendar, Twilio, Stripe, and PayPal are scaffolded for later integration.
- The current code keeps the booking flow small and easy to extend.
