# CONSULTA.AI — Proposed Presentation Demo

This is a separate, presentation-safe revision of the CONSULTA.AI prototype. The existing `version 1.0` and `10 Percent Prototype` folders were not modified.

## Demonstrated transaction

1. Student submits a consultation request.
2. The system routes it through the verified study load, EDP code, and official faculty assignment.
3. The system automatically generates the advisory category and priority; faculty accepts it or opens the optional override form with a reason.
4. Faculty accepts the request and proposes a smart, conflict-free appointment.
5. Student confirms or requests rescheduling.
6. Faculty accepts the reschedule by proposing another conflict-free slot, or declines it with a reason.
7. Student confirms the final appointment.

Smart scheduling checks student classes, faculty teaching assignments, existing appointments, availability windows, preferred date/time, and preferred mode.

## First-time MySQL setup

Start **MySQL only** in XAMPP, then run this once in MySQL Workbench:

```sql
CREATE DATABASE consulta_ai_proposal_demo
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

Open a terminal in this `Consulta.AI` folder and run:

```powershell
php artisan config:clear
php artisan migrate:fresh --seed
php artisan serve
```

Open `http://127.0.0.1:8000`.

No `composer create-project`, database import, NPM command, or separate background service is required. The dependencies and static frontend files are already included.

## Demo accounts

All passwords are `password123`.

- Student: `student@consulta.ai`
- Faculty: `faculty@consulta.ai`
- Dean: `dean@consulta.ai`
- Guidance/SAO: `guidance@consulta.ai`
- Administrator: `admin@consulta.ai`

Student and Faculty contain the fully working proposal transaction. The Administrator can also create, activate, deactivate, and safely delete Student and Faculty accounts. Dean, Guidance/SAO, and the remaining post-MVP tools stay visible as **WIP**.

## Verification

```powershell
php artisan test
```

The automated suite verifies the five roles, password changes, 18-table schema, route protection, request rejection, both reschedule decisions, class-conflict filtering, and final student confirmation.
