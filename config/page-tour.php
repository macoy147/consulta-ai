<?php

// Public walkthrough: captions describe the current pages, with fictional screenshots only.
// Image filenames follow {role}-{page key}.jpg. Keep this inventory in sync with GET routes.
return [
    'student' => [
        'label' => 'Student',
        'description' => 'Request a consultation, review your study load, and follow your appointments and cases.',
        'pages' => [
            'dashboard' => ['title' => 'Student overview', 'description' => 'See recent requests, pending decisions, and your next appointment. Start a new consultation from the main action.'],
            'study-load' => ['title' => 'Verified study load', 'description' => 'Check your registered subjects, EDP codes, class times, and assigned faculty. These verified academic records support routing and schedule conflict checks.'],
            'study-load-ocr' => ['title' => 'Study-load OCR', 'description' => 'Read a printed study-load image, compare the extracted details with the original, and correct any mistakes. Save or download a reviewed, unverified draft; it does not replace your verified study load.'],
            'requests' => ['title' => 'My requests', 'description' => 'Find your consultation requests and their current status. Open a request to review its faculty assignment and scheduling decisions.'],
            'request-create' => ['title' => 'New consultation request', 'description' => 'Describe your concern, optionally select a current verified subject, and choose a meeting preference. Academic requests use the exact instructor assignment; policy and welfare concerns go to the designated office for review.'],
            'request-show' => ['title' => 'Request details', 'description' => 'Review your concern, meeting preferences, routing result, suggested assessment, and request status. Open Appointments to confirm a proposed time or request rescheduling.'],
            'appointments' => ['title' => 'My appointments', 'description' => 'Review proposed and confirmed meetings. Confirm an offered time, ask to reschedule, or cancel when the appointment status allows it.'],
            'cases' => ['title' => 'Case history', 'description' => 'Search your consultation cases and filter them by status. Each case connects the original request with its follow-up record.'],
            'case-show' => ['title' => 'Case details', 'description' => 'Review case status, appointments, shared notes, and published action plans with task deadlines. Read messages explicitly shared by the Dean or Guidance / SAO and track follow-up status. Office drafts, private reasons/results, and staff messages remain restricted.'],
            'notifications' => ['title' => 'Notifications', 'description' => 'Review your request, appointment, and case updates in one inbox. Filter unread items, open an available record, and see when each notice was delivered and read.'],
            'profile' => ['title' => 'My profile', 'description' => 'Update your account details or change your password. Your institutional identity and academic records remain separate from an OCR draft.'],
        ],
    ],
    'faculty' => [
        'label' => 'Faculty',
        'description' => 'Review assigned concerns, manage consultation times, and document the support you provide.',
        'pages' => [
            'dashboard' => ['title' => 'Faculty overview', 'description' => 'See pending requests, active cases, higher-priority concerns, and today’s appointments. Use the queue to review the next request.'],
            'teaching-load-ocr' => ['title' => 'Teaching-load OCR', 'description' => 'Read a teaching-load image or selected PDF page and review faculty details, class sections, days, times and rooms. Correct and save or download a private, unverified draft. Verified teaching assignments, schedules and consultation availability remain separate.'],
            'queue' => ['title' => 'Consultation queue', 'description' => 'Review requests assigned to you, with student, subject, priority, and status information together. Open a record to assess the concern.'],
            'request-show' => ['title' => 'Review a request', 'description' => 'Accept or adjust the suggested assessment before proposing a schedule. The request includes academic routing context and available meeting times.'],
            'appointments' => ['title' => 'Appointments', 'description' => 'Track meetings and student confirmations. After a confirmed meeting ends, its assigned provider records completion or a no-show. Attendance preserves the case for follow-up.'],
            'cases' => ['title' => 'My cases', 'description' => 'Search and filter the cases assigned to you. Open a case to document the consultation or continue follow-up.'],
            'case-show' => ['title' => 'Case workspace', 'description' => 'Document consultations and prepare a private action-plan draft with task deadlines. Publish it for student acknowledgment, then record task outcomes. Closing requires a reason, resolved referrals, and finished or cancelled plans; future appointments are cancelled. Reopening retains earlier history.'],
            'referrals' => ['title' => 'My referrals', 'description' => 'Follow the referrals you have sent, including the target office and current response. Open the related case when further context is needed.'],
            'reports' => ['title' => 'Faculty reports', 'description' => 'Choose Philippine calendar dates to review your own case openings, current status, priority, and referral activity. Download the aggregate totals and daily activity as an Excel workbook; exported sheets contain no student names or case narratives.'],
            'notifications' => ['title' => 'Notifications', 'description' => 'Review incoming requests, appointment changes, and referral updates. Filter unread notices and open an authorized record; delivery and read times remain visible.'],
            'availability' => ['title' => 'Consultation availability', 'description' => 'Set recurring consultation windows, meeting modes, and locations. Scheduling uses these windows with class times and existing bookings to suggest suitable slots.'],
            'profile' => ['title' => 'Faculty profile', 'description' => 'Keep your account information current and change your password from the profile page.'],
        ],
    ],
    'dean' => [
        'label' => 'Dean',
        'description' => 'Monitor academic cases, respond to escalations, and review consultation activity.',
        'pages' => [
            'dashboard' => ['title' => 'Dean overview', 'description' => 'Review case and request totals and appointment activity. Use the shortcuts to open academic cases, referrals, or reports.'],
            'cases' => ['title' => 'Academic cases', 'description' => 'Find academic cases by student, reference, or concern, and filter them by status before opening a record.'],
            'case-show' => ['title' => 'Academic case workspace', 'description' => 'The Dean drafts a decision and private reason, then publishes any separately written messages for the student and case staff. Published decisions retain their history; cancellation requires a private reason. Action plans and pending office work must be finished before case closure.'],
            'referrals' => ['title' => 'Referral inbox', 'description' => 'Review referrals addressed to the Dean and update their handling status. Each referral links back to its consultation case.'],
            'reports' => ['title' => 'Department reports', 'description' => 'Filter permitted department academic cases by opening date and review their current status, priority, and trend. Referral totals follow your referral permissions. The Excel download contains aggregates without identifying case content.'],
            'notifications' => ['title' => 'Notifications', 'description' => 'Review updates addressed to your account, including assigned requests and referrals. Open records within your authority and keep track of unread notices and delivery times.'],
            'profile' => ['title' => 'Dean profile', 'description' => 'Manage account details and password settings for the Dean’s account.'],
        ],
    ],
    'guidance' => [
        'label' => 'Guidance / SAO',
        'description' => 'Handle referred support cases, record follow-up, and monitor case outcomes.',
        'pages' => [
            'dashboard' => ['title' => 'Guidance / SAO overview', 'description' => 'Review consultation activity and use the navigation to open the office’s cases, referrals, and reports.'],
            'cases' => ['title' => 'Support cases', 'description' => 'Search cases assigned or referred to Guidance / SAO. Filter by case status to find records needing follow-up.'],
            'case-show' => ['title' => 'Intervention and follow-up', 'description' => 'The named Guidance / SAO recipient records an intervention after accepting the referral. Private notes and follow-up results remain restricted; separate messages may be published to the student and referring staff. Pending follow-up blocks referral completion. The originating office’s private case details remain hidden.'],
            'referrals' => ['title' => 'Referral inbox', 'description' => 'Review referrals addressed to Guidance / SAO and mark their progress from receipt through resolution.'],
            'reports' => ['title' => 'Support reports', 'description' => 'Review assigned support cases and separately counted referrals for a selected Philippine date range. Receiving a limited referral does not add the originating office’s case to these analytics. Download aggregate results in Excel.'],
            'notifications' => ['title' => 'Notifications', 'description' => 'Review notices for your assigned support work and named referrals. Links preserve case and referral permissions; each notice records delivery and read times.'],
            'profile' => ['title' => 'Guidance / SAO profile', 'description' => 'Manage the account’s contact details and password settings.'],
        ],
    ],
    'admin' => [
        'label' => 'Administrator',
        'description' => 'Manage academic records and accounts, verify enrollment, and review aggregate system activity.',
        'pages' => [
            'dashboard' => ['title' => 'Administrator overview', 'description' => 'Review system-level case, pending-request, and appointment totals, then open account management or reports using the shortcuts.'],
            'users' => ['title' => 'Users and roles', 'description' => 'Find student and faculty accounts by name, role, or status. Create accounts, change their active status, and remove accounts through the available controls.'],
            'academic-routing' => ['title' => 'Classes and instructors', 'description' => 'Maintain exact academic-term and EDP class offerings, schedules, and active instructor assignments. Referenced class identities remain fixed so existing enrollment and consultation records keep their links.'],
            'academic-terms' => ['title' => 'Academic terms', 'description' => 'Maintain academic-year and semester dates, and select the current term. Switching the current term preserves historical records.'],
            'academic-subjects' => ['title' => 'Subject catalog', 'description' => 'Create and update subject titles, units, and availability. A subject code stays fixed after class offerings refer to it.'],
            'academic-enrollments' => ['title' => 'Verified enrollment', 'description' => 'Select an active student and current-term classes, record the institutional source, and explicitly confirm verification. Removed classes retain their historical item records. Personal OCR drafts do not verify enrollment.'],
            'reports' => ['title' => 'System reports', 'description' => 'Select a Philippine date range for system totals, case-opening trends, current status, and priority counts. Download an Excel workbook of aggregate results. Administrator reports and exports omit identifiable case records and confidential notes.'],
            'audit-logs' => ['title' => 'Audit logs', 'description' => 'Review recorded account, academic, scheduling, and case actions by date, action, or account ID. Entries preserve the actor and time without exposing private case text or passwords.'],
            'scheduling-settings' => ['title' => 'Scheduling settings', 'description' => 'An administrator interface for scheduling rules and reminder settings is planned. This page does not change the scheduling rules currently in use.', 'status' => 'Coming soon'],
            'notifications' => ['title' => 'Notifications', 'description' => 'Review notices addressed to your administrator account. Filter unread items or mark them as read, with recorded delivery and read times. This personal inbox does not expose other users’ notifications or confidential case records.'],
            'profile' => ['title' => 'Administrator profile', 'description' => 'Update account details and change the administrator account’s password.'],
        ],
    ],
    'guest' => [
        'label' => 'Account access',
        'description' => 'Sign in to an existing account or register as a student.',
        'pages' => [
            'login' => ['title' => 'Sign in', 'description' => 'Enter your account email and password. After signing in, CONSULTA.AI opens the workspace for your assigned role.'],
            'register' => ['title' => 'Student registration', 'description' => 'Create a student account with your name, eight-digit student ID, email, and password. Registration does not verify a study load or grant a staff role.'],
        ],
    ],
];
