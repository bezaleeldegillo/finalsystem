<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/views.php';

function ms_post_int(string $key, int $default = 0): int
{
    return isset($_POST[$key]) ? (int) $_POST[$key] : $default;
}

function ms_post_string(string $key, string $default = ''): string
{
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
}

function ms_appointment_scope_check(array $user, array $appointment): bool
{
    return ms_can_manage_appointment($user, $appointment);
}

function ms_resolve_booking_slot(PDO $pdo, array $post, ?int $excludeAppointmentId = null): array
{
    $serviceId = (int) ($post['service_id'] ?? 0);
    $service = ms_service_by_id($pdo, $serviceId);
    if (!$service || (int) $service['active'] !== 1) {
        throw new RuntimeException('Please choose an active service.');
    }

    $serviceDuration = (int) $service['duration_minutes'];
    $selectedStart = trim((string) ($post['selected_slot_start'] ?? ''));
    $selectedStaffId = (int) ($post['selected_slot_staff_id'] ?? 0);

    if ($selectedStart !== '') {
        $start = ms_parse_datetime($selectedStart);
        $end = $start->modify('+' . $serviceDuration . ' minutes');
        $staff = $selectedStaffId > 0
            ? ms_pick_staff_for_window($pdo, $start, $end, $selectedStaffId, $excludeAppointmentId)
            : ms_pick_staff_for_window($pdo, $start, $end, null, $excludeAppointmentId);

        if (!$staff) {
            throw new RuntimeException('The selected slot is no longer available.');
        }

        return [
            'start' => $start,
            'end' => $end,
            'staff_id' => (int) $staff['id'],
        ];
    }

    $date = ms_post_string('appointment_date');
    $time = ms_post_string('appointment_time');
    if ($date === '' || $time === '') {
        throw new RuntimeException('Please choose a date and time.');
    }

    $start = ms_parse_datetime($date . ' ' . $time . ':00');
    $end = $start->modify('+' . $serviceDuration . ' minutes');
    $preferredStaffId = ms_post_int('staff_id', 0);
    $staff = $preferredStaffId > 0
        ? ms_pick_staff_for_window($pdo, $start, $end, $preferredStaffId, $excludeAppointmentId)
        : ms_pick_staff_for_window($pdo, $start, $end, null, $excludeAppointmentId);

    if (!$staff) {
        throw new RuntimeException($preferredStaffId > 0 ? 'Preferred staff is unavailable at that time.' : 'No staff are available for the requested time.');
    }

    return [
        'start' => $start,
        'end' => $end,
        'staff_id' => (int) $staff['id'],
    ];
}

function ms_handle_post(PDO $pdo): void
{
    $action = ms_post_string('action');
    if ($action === '') {
        return;
    }

    try {
        ms_require_csrf();
        $returnTo = ms_internal_redirect_target((string) ($_POST['return_to'] ?? 'portal.php'));
        $user = $action === 'logout' ? null : ms_require_login($pdo);

        switch ($action) {
            case 'logout':
                ms_logout_user();
                ms_flash('success', 'You have been signed out.');
                ms_redirect('portal.php');

            case 'create_appointment':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if (($user['role'] ?? '') === 'admin') {
                    throw new RuntimeException('Administrators cannot book appointments from this panel.');
                }

                $serviceId = ms_post_int('service_id');
                $slot = ms_resolve_booking_slot($pdo, $_POST);
                $notes = ms_post_string('notes');
                $paymentProvider = ms_post_string('payment_provider', 'stripe');
                $payNow = isset($_POST['pay_now']) && (string) $_POST['pay_now'] === '1';

                $appointmentId = ms_create_appointment(
                    $pdo,
                    (int) $user['id'],
                    $serviceId,
                    $slot['staff_id'],
                    ms_datetime_string($slot['start']),
                    ms_datetime_string($slot['end']),
                    $notes,
                    $paymentProvider,
                    $payNow
                );

                ms_flash('success', 'Appointment #' . $appointmentId . ' has been booked.');
                ms_redirect($returnTo);

            case 'reschedule_appointment':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if (($user['role'] ?? '') === 'admin') {
                    throw new RuntimeException('Administrators cannot reschedule appointments from the booking form.');
                }

                $appointmentId = ms_post_int('appointment_id');
                $appointment = ms_appointment_by_id($pdo, $appointmentId);
                if (!$appointment || !ms_appointment_scope_check($user, $appointment)) {
                    throw new RuntimeException('You cannot edit that appointment.');
                }

                $serviceId = ms_post_int('service_id');
                $slot = ms_resolve_booking_slot($pdo, $_POST, $appointmentId);
                $notes = ms_post_string('notes', (string) $appointment['notes']);
                $paymentProvider = ms_post_string('payment_provider', (string) $appointment['payment_provider']);
                $payNow = isset($_POST['pay_now']) && (string) $_POST['pay_now'] === '1';

                ms_reschedule_appointment(
                    $pdo,
                    $appointmentId,
                    $serviceId,
                    $slot['staff_id'],
                    ms_datetime_string($slot['start']),
                    ms_datetime_string($slot['end']),
                    $notes,
                    $paymentProvider,
                    $payNow
                );

                ms_flash('success', 'Appointment #' . $appointmentId . ' has been updated.');
                ms_redirect($returnTo);

            case 'approve_appointment':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if (!in_array($user['role'], ['staff', 'admin'], true)) {
                    throw new RuntimeException('Only staff and administrators can approve appointments.');
                }

                $appointmentId = ms_post_int('appointment_id');
                $appointment = ms_appointment_by_id($pdo, $appointmentId);
                if (!$appointment || !ms_appointment_scope_check($user, $appointment)) {
                    throw new RuntimeException('That appointment is outside your scope.');
                }

                ms_update_appointment_status($pdo, $appointmentId, 'approved');
                ms_flash('success', 'Appointment #' . $appointmentId . ' approved.');
                ms_redirect($returnTo);

            case 'complete_appointment':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if (!in_array($user['role'], ['staff', 'admin'], true)) {
                    throw new RuntimeException('Only staff and administrators can complete appointments.');
                }

                $appointmentId = ms_post_int('appointment_id');
                $appointment = ms_appointment_by_id($pdo, $appointmentId);
                if (!$appointment || !ms_appointment_scope_check($user, $appointment)) {
                    throw new RuntimeException('That appointment is outside your scope.');
                }

                ms_update_appointment_status($pdo, $appointmentId, 'completed');
                ms_flash('success', 'Appointment #' . $appointmentId . ' marked complete.');
                ms_redirect($returnTo);

            case 'cancel_appointment':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }

                $appointmentId = ms_post_int('appointment_id');
                $appointment = ms_appointment_by_id($pdo, $appointmentId);
                if (!$appointment || !ms_appointment_scope_check($user, $appointment)) {
                    throw new RuntimeException('That appointment is outside your scope.');
                }

                ms_update_appointment_status($pdo, $appointmentId, 'cancelled');
                ms_flash('success', 'Appointment #' . $appointmentId . ' cancelled.');
                ms_redirect($returnTo);

            case 'delete_appointment':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }

                $appointmentId = ms_post_int('appointment_id');
                $appointment = ms_appointment_by_id($pdo, $appointmentId);
                if (!$appointment || !ms_can_delete_appointment($user, $appointment)) {
                    throw new RuntimeException('That appointment cannot be deleted.');
                }

                ms_delete_appointment($pdo, $appointmentId);
                ms_flash('success', 'Appointment #' . $appointmentId . ' deleted.');
                ms_redirect($returnTo);

            case 'mark_paid':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if (!in_array($user['role'], ['staff', 'admin'], true)) {
                    throw new RuntimeException('Only staff and administrators can mark payments.');
                }

                $appointmentId = ms_post_int('appointment_id');
                $appointment = ms_appointment_by_id($pdo, $appointmentId);
                if (!$appointment || !ms_appointment_scope_check($user, $appointment)) {
                    throw new RuntimeException('That appointment is outside your scope.');
                }

                ms_update_appointment_payment($pdo, $appointmentId, ms_post_string('payment_provider', 'stripe'), 'paid');
                ms_flash('success', 'Payment recorded for appointment #' . $appointmentId . '.');
                ms_redirect($returnTo);

            case 'send_message':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if (!in_array($user['role'], ['staff', 'admin'], true)) {
                    throw new RuntimeException('Only staff and administrators can message clients from this panel.');
                }

                $appointmentId = ms_post_int('appointment_id');
                $appointment = ms_appointment_by_id($pdo, $appointmentId);
                if (!$appointment || !ms_appointment_scope_check($user, $appointment)) {
                    throw new RuntimeException('That appointment is outside your scope.');
                }

                $message = ms_post_string('message');
                if ($message === '') {
                    throw new RuntimeException('Please write a message first.');
                }

                ms_send_client_message($pdo, $appointmentId, $message, (int) $user['id']);
                ms_flash('success', 'Message sent for appointment #' . $appointmentId . '.');
                ms_redirect($returnTo);

            case 'reply_message':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }

                $notificationId = ms_post_int('notification_id');
                $notification = ms_notification_by_id($pdo, $notificationId);
                if (!$notification || !ms_can_manage_notification($user, $notification)) {
                    throw new RuntimeException('That message is not available for replying.');
                }

                $message = ms_post_string('message');
                if ($message === '') {
                    throw new RuntimeException('Please write a reply first.');
                }

                ms_reply_to_notification($pdo, $user, $notificationId, $message);
                ms_flash('success', 'Reply sent.');
                ms_redirect($returnTo);

            case 'delete_notification':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }

                $notificationId = ms_post_int('notification_id');
                $notification = ms_notification_by_id($pdo, $notificationId);
                if (!$notification || !ms_can_manage_notification($user, $notification)) {
                    throw new RuntimeException('That message is not available for deleting.');
                }

                ms_hide_notification($pdo, $notificationId, (int) $user['id']);
                ms_flash('success', 'Message deleted from your feed.');
                ms_redirect($returnTo);

            case 'update_profile':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }

                $name = ms_post_string('name');
                $email = ms_post_string('email');
                $phone = ms_post_string('phone');
                $birthdate = ms_post_string('birthdate');
                $countryCode = ms_post_string('country_code');
                $password = (string) ($_POST['password'] ?? '');
                $passwordConfirmation = (string) ($_POST['password_confirmation'] ?? '');

                if ($password !== '' || $passwordConfirmation !== '') {
                    if ($password === '' || $passwordConfirmation === '') {
                        throw new RuntimeException('Please confirm your new password.');
                    }
                    if ($password !== $passwordConfirmation) {
                        throw new RuntimeException('The password confirmation does not match.');
                    }
                }

                $currentAvatarPath = ms_user_avatar_path($user);
                $newAvatarPath = null;
                if (isset($_FILES['avatar']) && is_array($_FILES['avatar'])) {
                    $avatarError = (int) ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE);
                    if ($avatarError !== UPLOAD_ERR_NO_FILE) {
                        $newAvatarPath = ms_store_avatar_upload($_FILES['avatar'], (int) $user['id']);
                    }
                }

                $updated = ms_update_user_profile(
                    $pdo,
                    (int) $user['id'],
                    $name,
                    $email,
                    $phone,
                    $countryCode,
                    $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null,
                    $newAvatarPath,
                    $birthdate
                );

                if ($newAvatarPath !== null && $currentAvatarPath !== null && $currentAvatarPath !== $newAvatarPath) {
                    ms_delete_avatar_file($currentAvatarPath);
                }

                ms_flash('success', 'Profile updated for ' . $updated['name'] . '.');
                ms_redirect($returnTo);

            case 'create_user':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if ($user['role'] !== 'admin') {
                    throw new RuntimeException('Only administrators can create users.');
                }

                $created = ms_create_admin_user(
                    $pdo,
                    ms_post_string('name'),
                    ms_post_string('email'),
                    ms_post_string('role', 'client'),
                    'local'
                );
                ms_flash('success', 'User ' . $created['name'] . ' has been created.');
                ms_redirect(ms_manage_url('users'));

            case 'update_user':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if ($user['role'] !== 'admin') {
                    throw new RuntimeException('Only administrators can update roles.');
                }

                $targetUserId = ms_post_int('user_id');
                $targetRole = ms_post_string('role', 'client');
                if ((int) $user['id'] === $targetUserId && $targetRole !== 'admin') {
                    throw new RuntimeException('You cannot remove your own admin role from the only logged-in account.');
                }

                $updated = ms_admin_update_user(
                    $pdo,
                    $targetUserId,
                    ms_post_string('name'),
                    ms_post_string('email'),
                    $targetRole,
                    ms_post_string('phone'),
                    ms_post_string('password')
                );
                ms_flash('success', 'User ' . $updated['name'] . ' has been updated.');
                ms_redirect(ms_manage_url('users'));

            case 'delete_user':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if ($user['role'] !== 'admin') {
                    throw new RuntimeException('Only administrators can delete users.');
                }

                $targetUserId = ms_post_int('user_id');
                $target = ms_user_by_id($pdo, $targetUserId);
                $targetName = $target !== null ? (string) $target['name'] : 'User';
                ms_admin_delete_user($pdo, $targetUserId, (int) $user['id']);
                ms_flash('success', $targetName . ' has been deleted.');
                ms_redirect(ms_manage_url('users'));

            case 'add_service':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if ($user['role'] !== 'admin') {
                    throw new RuntimeException('Only administrators can manage services.');
                }

                ms_upsert_service(
                    $pdo,
                    ms_post_string('name'),
                    ms_post_string('description'),
                    max(15, ms_post_int('duration_minutes', 30)),
                    max(0, ms_post_int('price_cents', 0)),
                    1
                );
                ms_flash('success', 'Service saved.');
                ms_redirect($returnTo);

            case 'toggle_service':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if ($user['role'] !== 'admin') {
                    throw new RuntimeException('Only administrators can manage services.');
                }

                ms_toggle_service($pdo, ms_post_int('service_id'), ms_post_int('active', 1));
                ms_flash('success', 'Service status updated.');
                ms_redirect($returnTo);

            case 'save_availability':
                if ($user === null) {
                    throw new RuntimeException('Please sign in first.');
                }
                if (!in_array($user['role'], ['staff', 'admin'], true)) {
                    throw new RuntimeException('Only staff and administrators can edit availability.');
                }

                $staffId = $user['role'] === 'admin' ? ms_post_int('staff_id') : (int) $user['id'];
                if ($staffId <= 0) {
                    throw new RuntimeException('Please choose a staff account.');
                }

                ms_create_or_update_availability(
                    $pdo,
                    $staffId,
                    ms_post_int('weekday'),
                    ms_post_string('start_time', '09:00'),
                    ms_post_string('end_time', '17:00'),
                    1
                );
                ms_flash('success', 'Availability saved.');
                ms_redirect($returnTo);

            default:
                throw new RuntimeException('Unknown action: ' . $action);
        }
    } catch (Throwable $exception) {
        ms_flash('error', $exception->getMessage());
        ms_redirect($returnTo ?? 'portal.php');
    }
}

$pdo = ms_db();
ms_handle_post($pdo);
ms_dispatch_notifications($pdo);

$user = ms_current_user($pdo);
if ($user === null) {
    ms_render_page(null, [
        'flashes' => ms_consume_flash(),
    ]);
    exit;
}

$appointments = ms_appointments($pdo, $user);
$summary = ms_summary($pdo, $user);
$services = ms_services($pdo, true);
$allServices = ms_services($pdo, false);
$staffMembers = ms_staff_members($pdo);
$notifications = ms_notifications($pdo, $user);
$users = ms_users($pdo);
$availability = ms_availability_rows($pdo);
$today = ms_now()->format('Y-m-d');
$todayAppointments = array_values(array_filter($appointments, static function (array $appointment) use ($today): bool {
    return substr((string) $appointment['appointment_start'], 0, 10) === $today;
}));
$dashboardView = ms_dashboard_current_view($user);
$selectedServiceId = isset($_GET['service_id']) && (int) $_GET['service_id'] > 0 ? (int) $_GET['service_id'] : null;
$calendarMonth = isset($_GET['month']) ? (string) $_GET['month'] : null;
$calendarDay = isset($_GET['day']) ? (string) $_GET['day'] : null;
$calendarAppointments = $dashboardView === 'calendar' ? ms_appointments($pdo, $user, 'asc') : $appointments;
$calendarReference = ms_dashboard_calendar_reference($calendarMonth, $calendarDay);
$calendarSelectedDay = ms_dashboard_calendar_selected_day($calendarReference, $calendarAppointments, $calendarDay);

$editAppointment = null;
if (isset($_GET['edit'])) {
    $candidate = ms_appointment_by_id($pdo, (int) $_GET['edit']);
    if ($candidate && ms_appointment_scope_check($user, $candidate)) {
        $editAppointment = $candidate;
        if (!in_array((int) $candidate['service_id'], array_map(static fn (array $service): int => (int) $service['id'], $services), true)) {
            $services = $allServices;
        }
    } else {
        ms_flash('error', 'That appointment is not available for editing.');
    }
}

$editUser = null;
if (($user['role'] ?? '') === 'admin' && isset($_GET['edit_user'])) {
    $candidate = ms_user_by_id($pdo, (int) $_GET['edit_user']);
    if ($candidate !== null) {
        $editUser = $candidate;
    } else {
        ms_flash('error', 'That user could not be found.');
    }
}

ms_render_page($user, [
    'flashes' => ms_consume_flash(),
    'summary' => $summary,
    'appointments' => $appointments,
    'services' => $services,
    'staff' => $staffMembers,
    'notifications' => $notifications,
    'users' => $users,
    'availability' => $availability,
    'today_appointments' => $todayAppointments,
    'edit_appointment' => $editAppointment,
    'edit_user' => $editUser,
    'dashboard_view' => $dashboardView,
    'selected_service_id' => $selectedServiceId,
    'calendar_appointments' => $calendarAppointments,
    'calendar_reference' => $calendarReference,
    'calendar_selected_day' => $calendarSelectedDay,
]);
