# Risk Register

| Risk | Impact | Mitigation / status |
|---|---|---|
| Default or weak staff credentials | Unauthorized access to identifiable clinic records | Require a configured password hash; use a strong password and private `.env`; do not commit `.env`. |
| SMS sandbox mistaken for a real provider | Messages are not delivered to students | UI and documentation identify delivery as simulated; integrate a provider only with explicit production configuration and consent. |
| Personal or health data exposure | Privacy breach | Public board returns token/time/status only; staff routes require session and CSRF checks; production deployment still needs TLS, access controls, retention policy, and audit logging. |
| Database or sandbox unavailable | Booking disruption or missed alerts | Booking operations report database errors; SMS failure is surfaced while preserving successfully saved appointments. |
| Queue race / duplicate daily token | Conflicting queue identities | Daily counter is incremented under a MySQL row lock within the booking transaction and is protected by a unique key. |
| Near-turn alert is missed after sandbox outage | Student does not receive an alert | Failed attempts are recorded and shown in server logs; current prototype sends each alert at most once and does not retry automatically. |
