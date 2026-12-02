<?php
declare(strict_types=1);

require_once __DIR__ . '/SmsSender.php';

const QUEUE_STATUSES = ['BOOKED', 'CHECKED_IN', 'IN_CONSULTATION', 'COMPLETED', 'CANCELLED', 'NO_SHOW'];

function createAppointment(PDO $db, array $input, bool $walkIn = false): array
{
    $date = $input['date'] ?? date('Y-m-d');
    $time = $input['time'] ?? date('H:i');
    if (!is_string($date) || (!$walkIn && !is_string($time))) {
        throw new InvalidArgumentException('Choose a valid date and appointment time.');
    }
    foreach (['name', 'studentId', 'phone', 'reason'] as $field) {
        if (!isset($input[$field]) || !is_string($input[$field])) {
            throw new InvalidArgumentException('Enter all required student and visit details.');
        }
    }
    $name = trim($input['name']);
    $studentId = trim($input['studentId']);
    $phone = trim($input['phone']);
    $reason = trim($input['reason']);

    $parsedDate = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date || $date < date('Y-m-d')) {
        throw new InvalidArgumentException('Choose a valid date today or later.');
    }
    if ((int)$parsedDate->format('N') > 5) {
        throw new DomainException('The clinic is open Monday through Friday only.');
    }
    if ($walkIn) {
        $time = date('H:i');
    } elseif (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
        throw new InvalidArgumentException('Choose a valid appointment time.');
    }
    if ($name === '' || mb_strlen($name) > 120 || $studentId === '' || mb_strlen($studentId) > 40) {
        throw new InvalidArgumentException('Enter a valid student name and ID.');
    }
    if (!preg_match('/^\+?[0-9][0-9 ()-]{6,28}$/', $phone) || $reason === '' || mb_strlen($reason) > 500) {
        throw new InvalidArgumentException('Enter a valid phone number and visit reason.');
    }

    $db->beginTransaction();
    try {
        $sequence = $db->prepare('INSERT IGNORE INTO queue_sequences (queue_date, last_number) VALUES (?, 0)');
        $sequence->execute([$date]);
        $lock = $db->prepare('SELECT last_number FROM queue_sequences WHERE queue_date = ? FOR UPDATE');
        $lock->execute([$date]);
        $number = (int)$lock->fetchColumn() + 1;
        if (!$walkIn) {
            $capacity = max(1, (int)appEnv('SLOT_CAPACITY', '8'));
            $count = $db->prepare("SELECT COUNT(*) FROM appointments
                WHERE queue_date = ? AND is_walk_in = 0 AND appointment_time = ?
                AND status NOT IN ('CANCELLED','NO_SHOW')");
            $count->execute([$date, $time . ':00']);
            if ((int)$count->fetchColumn() >= $capacity) {
                throw new DomainException('That appointment slot is full. Please choose another time.');
            }
        }
        $db->prepare('UPDATE queue_sequences SET last_number = ? WHERE queue_date = ?')->execute([$number, $date]);
        $token = sprintf('Q-%03d', $number);

        $insert = $db->prepare('INSERT INTO appointments
            (token, queue_date, appointment_time, student_name, student_id, phone, reason, is_walk_in, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $insert->execute([
            $token, $date, $time . ':00', $name, $studentId, $phone, $reason,
            $walkIn ? 1 : 0, $walkIn ? 'CHECKED_IN' : 'BOOKED',
        ]);
        $appointment = [
            'id' => (int)$db->lastInsertId(), 'token' => $token, 'date' => $date,
            'time' => substr($time, 0, 5), 'status' => $walkIn ? 'CHECKED_IN' : 'BOOKED',
            'name' => $name, 'studentId' => $studentId, 'phone' => $phone,
        ];
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }

    $message = $walkIn
        ? "Campus clinic: walk-in token {$token} registered. Please wait for your turn."
        : "Campus clinic: booking confirmed for {$date} at " . substr($time, 0, 5) . ". Your token is {$token}.";
    $sent = sendSandboxSms($phone, $message);
    $db->prepare('INSERT INTO sms_notifications (appointment_id, notification_type, delivery_status)
        VALUES (?, ?, ?)')->execute([$appointment['id'], 'BOOKING_CONFIRMATION', $sent ? 'SENT' : 'FAILED']);
    $appointment['smsStatus'] = $sent ? 'SENT' : 'FAILED';
    return $appointment;
}

function setAppointmentStatus(PDO $db, int $id, string $status): array
{
    $transitions = [
        'BOOKED' => ['CHECKED_IN', 'CANCELLED', 'NO_SHOW'],
        'CHECKED_IN' => ['IN_CONSULTATION', 'CANCELLED', 'NO_SHOW'],
        'IN_CONSULTATION' => ['COMPLETED'],
    ];
    if (!in_array($status, QUEUE_STATUSES, true)) {
        throw new InvalidArgumentException('Unknown queue status.');
    }
    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT * FROM appointments WHERE id = ? FOR UPDATE');
        $query->execute([$id]);
        $appointment = $query->fetch();
        if (!$appointment) {
            throw new OutOfBoundsException('Queue entry not found.');
        }
        if (!in_array($status, $transitions[$appointment['status']] ?? [], true)) {
            throw new DomainException('That status change is not allowed.');
        }
        $db->prepare('UPDATE appointments SET status = ? WHERE id = ?')->execute([$status, $id]);
        $db->commit();
        $appointment['status'] = $status;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }

    if ($status === 'CHECKED_IN' || $status === 'COMPLETED') {
        alertNearTurnPatients($db, $appointment['queue_date']);
    }
    return $appointment;
}

function alertNearTurnPatients(PDO $db, string $date): void
{
    $limit = max(1, (int)appEnv('SMS_NEAR_TURN_POSITION', '3'));
    $query = $db->prepare("SELECT a.id, a.token, a.phone FROM appointments a
        WHERE a.queue_date = ? AND a.status = 'CHECKED_IN'
        ORDER BY a.appointment_time, a.id");
    $query->execute([$date]);
    $entries = $query->fetchAll();
    $insert = $db->prepare("INSERT IGNORE INTO sms_notifications
        (appointment_id, notification_type, delivery_status) VALUES (?, 'NEAR_TURN', 'FAILED')");
    foreach (array_slice($entries, 0, $limit) as $position => $entry) {
        $insert->execute([$entry['id']]);
        if ($insert->rowCount() === 0) {
            continue;
        }
        $sent = sendSandboxSms(
            $entry['phone'],
            "Campus clinic: your turn is approaching. You are currently #".($position + 1)." in the checked-in queue ({$entry['token']})."
        );
        $db->prepare("UPDATE sms_notifications SET delivery_status = ? WHERE appointment_id = ? AND notification_type = 'NEAR_TURN'")
            ->execute([$sent ? 'SENT' : 'FAILED', $entry['id']]);
    }
}
