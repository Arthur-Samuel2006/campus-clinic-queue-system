# Software Requirements Specification

## Purpose and scope

Campus Clinic Appointment & Queue Management provides students with appointment booking and queue visibility, and gives clinic staff a private worklist for check-ins, walk-ins, consultation notes, and visit completion.

## Users

- **Student:** books a clinic slot and checks the public queue using a generated token.
- **Reception staff:** reviews bookings, checks students in, and adds walk-ins.
- **Clinician:** views checked-in patients, records consultation notes, and completes visits.

## Functional requirements

1. A student can submit their name, student ID, phone number, visit reason, date, and an available time slot.
2. The system assigns a daily sequential token in `Q-001` format and rejects full appointment slots.
3. Appointment records support `BOOKED`, `CHECKED_IN`, `IN_CONSULTATION`, `COMPLETED`, `CANCELLED`, and `NO_SHOW`.
4. A public queue view refreshes periodically and shows only token, time, and status.
5. Authorized staff can check students in, add walk-ins, transition visits through consultation and completion, and save notes while a visit is in consultation.
6. The system attempts an SMS sandbox confirmation after a booking and near-turn alerts to checked-in students within the configured position threshold after a visit is completed.
7. Staff data changes require an authenticated session and matching CSRF token.

## Non-functional requirements

- Use prepared SQL statements and server-side validation.
- Keep personal identifiers, phone numbers, reasons, and consultation notes off the public queue.
- Display a clear delivery warning when the local SMS sandbox cannot be reached without losing the booking.
- Support modern mobile and desktop browsers with a responsive interface.

## Constraints and assumptions

- PHP 8.1+, MySQL 8+, Node.js 18+.
- Clinic slots are 15 minutes, between 09:00 and 16:45, with capacity configured through `SLOT_CAPACITY`.
- Date interpretation uses the application server's local timezone.
- The SMS service is a development sandbox, not a production SMS gateway.
