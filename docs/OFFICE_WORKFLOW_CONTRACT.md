# R19 implementation contract — September 19, 2026

Implemented and verified September 20, 2026. This contract describes manual office records; official institutional forms and AI/clinical automation are not included. Current test evidence and remaining limits are in OFFICE_WORKFLOW_HANDOFF.md.

## Data and behavior

One new `office_case_records` table/model `OfficeCaseRecord`: case_id via `consultation_case_id`, nullable exact `referral_id`, created_by, record_type (`dean_decision` / `guidance_intervention`), revision1, status (`draft`, `published`, `completed`, `cancelled`), encrypted title/private_details/student_summary/staff_summary/private_result, outcome, recorded_on Philippine date, optional follow_up_on Philippine date, published/completed/cancelled timestamps and actors. Encrypted summaries are separately and explicitly released. Preserve records with model/SQLite deletion guards.

Dean outcomes: approved / declined / clarification_requested. Guidance outcomes: support_provided / follow_up_planned. Follow-up date is required exactly for guidance follow_up_planned and forbidden otherwise. Recorded date cannot be future; due date cannot be earlier than today's Philippine date when drafting/updating/publishing. Title3–180, private_details5–5000, optional shared summaries5–2000, result/reason5–5000.

Draft → edit or cancel, then explicit publish. Published instructions/messages are immutable. Publishing a decision or intervention with no aftercare marks it completed; guidance follow_up_planned becomes published with pending follow-up. Completing follow-up requires private result and marks completed. Cancellation requires private reason and preserves already published history; cancellation of a completed published record is allowed on an open case to correct an erroneous record. No automatic case closure, referral resolution or appointment scheduling. One unfinished draft/published record per case + type + referral context (null = owning-office context); enforce under case locks and SQLite unique partial index using coalesce(referral_id,0).

Student sees only a published record's student_summary when nonempty. Referrer sees only published staff_summary for their exact linked referral; a current assigned full-case owner also sees staff_summary. Neither receives private details/results or private title. Private read: correct office role plus current full-case management, or the exact current named recipient for this record's bound referral (accepted/in_progress/resolved/declined history). Private write: active correct office role, open case, full management for unbound records or exact bound recipient with accepted/in_progress referral. Pending/unclaimed referrals, unrelated offices, Faculty, Admin and students cannot author office work. A bound referral must belong to the exact case and office role; it never grants full case access. Recheck current account/role/permissions under participant→request→case→appointment→referral→office-record locks. Required record_revision rejects stale actions.

Drafts and private-only office records produce generic audit entries, not case events visible to the parent office. Only explicitly shared published changes may produce generic case events; never copy any title, reason, summary, private details/result into events, audit or notices. Student notices only for nonempty student_summary; staff notices only to current eligible case owner / exact referrer for nonempty staff_summary. Limited recipients require exact referral_id in notice. All writes/audit/events/notices are transactional and roll back together.

## Integration/API contract

`OfficeRecordService`: createDraft(case,user,data), updateDraft(record,user,data,expectedRevision), publish(record,user,expectedRevision), completeFollowUp(record,user,privateResult,expectedRevision), cancel(record,user,privateReason,expectedRevision), forCase(case,user), hasOutstandingForCase(case), hasOutstandingForReferral(referral). Controller `OfficeRecordController`: store, update, publish, complete, cancel. `record_revision` is the hidden revision field; `private_result` for completion, `private_reason` for cancellation.

Draft payload: record_type, optional referral_id, title, outcome, recorded_on, private_details, optional student_summary/staff_summary, optional follow_up_on. Context/type cannot change when editing.

Implemented routes:
- POST /workflow/cases/{consultationCase}/office-records → workflow.office-records.store
- PATCH /workflow/office-records/{officeCaseRecord} → workflow.office-records.update
- POST /workflow/office-records/{officeCaseRecord}/publish → workflow.office-records.publish
- POST /workflow/office-records/{officeCaseRecord}/complete → workflow.office-records.complete
- POST /workflow/office-records/{officeCaseRecord}/cancel → workflow.office-records.cancel

forCase returns `{records: [...], create: null|{record_type, can_create_owned:bool, referrals:[{id,number}]}}`. Creation includes only available contexts without an unfinished record. Full readable office rows: id,record_type,status,revision,title,outcome,recorded_on,private_details,student_summary,staff_summary,follow_up_on,private_result,published_at,completed_at,cancelled_at (ISO or null),referral_number,is_private:true,is_overdue,is_due_today,can_edit,can_publish,can_complete,can_cancel. Shared-only rows include id,record_type,status,is_private:false,summary,follow_up_on,published_at,completed_at,cancelled_at,is_overdue,is_due_today; no title/outcome/private fields or revision/edit flags. Return [] records/create null for unauthorized roles/cases. Preserve published cancelled records in eligible shared history; unpublished cancelled drafts stay office-only. Case permissions can revoke historical access.

Root owns lifecycle integration: outstanding draft/published office records block manual case closure; student appointment cancellation keeps the case open while office work exists; linked pending office records block referral resolved/declined transitions. Root owns controller showCase integration, routes, schema count, sample fixture, browser verification, final full suite and guarded working migration.

UI agent owns only new `proposal/partials/office-records.blade.php`, `office-record-fields.blade.php`, `public/js/office-records.js` and scoped CSS in new `public/css/office-records.css`. Parent passes `$officeWork` from forCase. Render beside notes on both full and limited case contexts. Headings/labels/controls only; explanatory copy stays landing. Form contexts must scope and scalar-check old input and reopen only the matching failed form. Root inserts partial/assets and updates landing.

Backend agent owns migration/model/service/support access class/controller, tests, AuditService allowlist and NotificationService office hooks, and OFFICE_WORKFLOW_HANDOFF.md. Do not edit root lifecycle/controller/routes or UI files. Focused tests use separate memory DB/storage; never reset/migrate working databases.
