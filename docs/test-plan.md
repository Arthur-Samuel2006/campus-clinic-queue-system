# Test Plan

## Automated

Run `node --test tests/queue.test.js` to verify that the SMS sandbox:

- accepts authenticated valid SMS requests and records them;
- rejects unauthenticated and invalid requests without recording them;
- reports sandbox health.

## Manual acceptance checks

1. Configure MySQL, initialize `src/config/schema.sql`, set `.env`, and start both PHP and Node services.
2. Book a valid appointment; confirm the daily token, selected slot, and confirmation message in the SMS sandbox inbox.
3. Fill a slot to `SLOT_CAPACITY`; confirm it no longer appears as available and a direct over-capacity request is rejected.
4. Open the public queue in a second browser and confirm status refreshes without exposing student details or consultation notes.
5. Sign in as staff; check in a booking, add a walk-in, start a consultation, save notes, and complete the visit.
6. Confirm valid status transitions work, invalid transitions are rejected, and near-turn alerts are logged once.
7. Stop the SMS sandbox, submit a booking, and confirm the booking persists while a delivery warning is shown.
8. Sign out and confirm staff data endpoints reject unauthenticated requests.

## Data safety checks

- Verify public queue JSON contains only token, time, and status.
- Verify staff routes reject missing/invalid CSRF tokens after authentication.
- Verify invalid form values and past appointment dates are rejected server-side.
