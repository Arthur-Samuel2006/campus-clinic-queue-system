<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/services/QueueService.php';

function respond(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function requestBody(): array
{
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($data)) {
        throw new InvalidArgumentException('Request body must be valid JSON.');
    }
    return $data;
}

function requireStaff(): void
{
    if (empty($_SESSION['staff'])) {
        respond(401, ['error' => 'Staff sign-in required.']);
    }
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), $csrf)) {
        respond(403, ['error' => 'Your session token is missing or expired. Refresh and sign in again.']);
    }
}

function staffQueue(PDO $db, string $date): array
{
    $query = $db->prepare('SELECT id, token, queue_date AS date, TIME_FORMAT(appointment_time, "%H:%i") AS time,
        student_name AS name, student_id AS studentId, phone, reason, status, is_walk_in AS walkIn,
        consultation_notes AS notes FROM appointments WHERE queue_date = ?
        ORDER BY appointment_time, id');
    $query->execute([$date]);
    return $query->fetchAll();
}

function requestedQueueDate(): string
{
    $date = $_GET['date'] ?? date('Y-m-d');
    $parsed = is_string($date) ? DateTime::createFromFormat('!Y-m-d', $date) : false;
    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
        throw new InvalidArgumentException('Choose a valid queue date.');
    }
    return $date;
}

function handleApi(): never
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = '/' . trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/', '/');
    if (session_status() !== PHP_SESSION_ACTIVE) {
        $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => $isHttps]);
        session_start();
    }

    try {
        $db = database();
        if ($path === '/api/session' && $method === 'GET') {
            respond(200, ['staff' => $_SESSION['staff'] ?? null, 'csrfToken' => $_SESSION['csrf'] ?? null]);
        }
        if ($path === '/api/staff/login' && $method === 'POST') {
            $input = requestBody();
            $username = appEnv('STAFF_USERNAME', 'clinic');
            $passwordHash = appEnv('STAFF_PASSWORD_HASH');
            if ($passwordHash === '') {
                respond(503, ['error' => 'Staff login is not configured. Set STAFF_PASSWORD_HASH in .env.']);
            }
            if (!hash_equals($username, (string)($input['username'] ?? '')) ||
                !password_verify((string)($input['password'] ?? ''), $passwordHash)) {
                respond(401, ['error' => 'Invalid username or password.']);
            }
            session_regenerate_id(true);
            $_SESSION['staff'] = $username;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            respond(200, ['staff' => $username, 'csrfToken' => $_SESSION['csrf']]);
        }
        if ($path === '/api/staff/logout' && $method === 'POST') {
            requireStaff();
            $_SESSION = [];
            session_destroy();
            respond(200, ['ok' => true]);
        }

        if ($path === '/api/slots' && $method === 'GET') {
            $date = requestedQueueDate();
            $dateObj = DateTime::createFromFormat('!Y-m-d', $date);
            if ($date < date('Y-m-d')) {
                throw new InvalidArgumentException('Choose a valid date today or later.');
            }
            $counts = $db->prepare("SELECT TIME_FORMAT(appointment_time, '%H:%i') AS time, COUNT(*) AS booked
                FROM appointments WHERE queue_date = ? AND is_walk_in = 0 AND status NOT IN ('CANCELLED','NO_SHOW')
                GROUP BY appointment_time");
            $counts->execute([$date]);
            $booked = array_column($counts->fetchAll(), 'booked', 'time');
            $slots = [];
            $capacity = max(1, (int)appEnv('SLOT_CAPACITY', '8'));
            $clinicClosed = (int)$dateObj->format('N') > 5;
            for ($minute = 9 * 60; $minute <= 16 * 60 + 45; $minute += 15) {
                $time = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
                $expired = $date === date('Y-m-d') && $time <= date('H:i');
                $slots[] = ['time' => $time, 'available' => ($clinicClosed || $expired) ? 0 : max(0, $capacity - (int)($booked[$time] ?? 0))];
            }
            respond(200, ['slots' => $slots]);
        }
        if ($path === '/api/bookings' && $method === 'POST') {
            $input = requestBody();
            $minute = null;
            if (isset($input['time']) && preg_match('/^(\d{2}):(\d{2})$/', (string)$input['time'], $parts)) {
                $minute = (int)$parts[1] * 60 + (int)$parts[2];
            }
            if ($minute === null || $minute < 540 || $minute > 1005 || ($minute - 540) % 15 !== 0) {
                throw new InvalidArgumentException('Choose an available 15-minute clinic slot between 09:00 and 16:45.');
            }
            $appointmentDate = $input['date'] ?? date('Y-m-d');
            if ($appointmentDate === date('Y-m-d') && (string)$input['time'] <= date('H:i')) {
                throw new DomainException('That appointment time has already passed. Choose a later slot.');
            }
            $appointment = createAppointment($db, $input);
            respond(201, ['appointment' => $appointment]);
        }
        if ($path === '/api/queue' && $method === 'GET') {
            $date = requestedQueueDate();
            $query = $db->prepare("SELECT token, TIME_FORMAT(appointment_time, '%H:%i') AS time, status
                FROM appointments WHERE queue_date = ? ORDER BY appointment_time, id");
            $query->execute([$date]);
            respond(200, ['queue' => $query->fetchAll()]);
        }

        if (str_starts_with($path, '/api/staff/')) {
            requireStaff();
            if ($path === '/api/staff/queue' && $method === 'GET') {
                respond(200, ['queue' => staffQueue($db, requestedQueueDate())]);
            }
            if ($path === '/api/staff/walk-ins' && $method === 'POST') {
                $appointment = createAppointment($db, requestBody(), true);
                respond(201, ['appointment' => $appointment]);
            }
            if (preg_match('#^/api/staff/bookings/(\d+)/status$#', $path, $match) && $method === 'PATCH') {
                $updated = setAppointmentStatus($db, (int)$match[1], (string)(requestBody()['status'] ?? ''));
                respond(200, ['appointment' => $updated]);
            }
            if (preg_match('#^/api/staff/bookings/(\d+)/notes$#', $path, $match) && $method === 'PATCH') {
                $input = requestBody();
                if (!isset($input['notes']) || !is_string($input['notes'])) {
                    throw new InvalidArgumentException('Consultation notes must be text.');
                }
                $notes = trim($input['notes']);
                if (mb_strlen($notes) > 5000) {
                    throw new InvalidArgumentException('Consultation notes must be 5,000 characters or fewer.');
                }
                $update = $db->prepare("UPDATE appointments SET consultation_notes = ? WHERE id = ? AND status = 'IN_CONSULTATION'");
                $update->execute([$notes, (int)$match[1]]);
                if ($update->rowCount() === 0) {
                    $check = $db->prepare("SELECT id FROM appointments WHERE id = ? AND status = 'IN_CONSULTATION'");
                    $check->execute([(int)$match[1]]);
                    if (!$check->fetch()) {
                        throw new DomainException('Notes can only be saved during a consultation.');
                    }
                }
                respond(200, ['ok' => true]);
            }
        }
        respond(404, ['error' => 'API route not found.']);
    } catch (InvalidArgumentException $error) {
        respond(400, ['error' => $error->getMessage()]);
    } catch (DomainException $error) {
        respond(409, ['error' => $error->getMessage()]);
    } catch (OutOfBoundsException $error) {
        respond(404, ['error' => $error->getMessage()]);
    } catch (Throwable $error) {
        error_log((string)$error);
        respond(500, ['error' => 'The request could not be completed. Check the server logs and database configuration.']);
    }
}
