# CONSULTA.AI 3.0 development

Read PROJECT_CONTEXT.md and docs/VERSION_HANDOFF.md first, then docs/READINESS_PLAN.md and the relevant feature handoff.

Work on version-3.0. The user froze the approximately 60% planning checkpoint as version-2.0 / tag v2.0.1 on September 19, 2026. Never rewrite that tag or modify the preserved older copies. A planning percentage is not an approved acceptance result; the target remains tested readiness before September 21.

Use this app's own SQLite database, private storage, consulta30_session cookie and port8002. The user deleted the old port8001 `90 Percent Development` copy on September20 after a verified private archive was saved in this app's ignored storage/app/private/development-backups. Do not recreate or restart that retired copy. The GitHub2.0 milestone and older port8000/MySQL copy remain preserved. Tests must use SQLite in memory or an explicitly isolated disposable fixture. Never reset, reseed or run tests against a working database.

Keep credentials, databases, sessions, logs, private drafts and backups out of Git. Preserve existing edits and records. Save truthful progress and test evidence in the checkpoint/handoffs before finishing because usage limits can interrupt a session.

Only the landing page contains system explanations and the fictional screenshot walkthrough. All other pages use concise headings, labels, controls, real record content and necessary status/error messages. Preserve permissions and accessibility. Do not expose private records or present Tesseract OCR, manual planning or rule-based classification as unimplemented AI models.

Project-facing descriptions must read as standalone professional documentation. Describe the system, users, features and workflow directly. Keep conversation references, instructions-followed commentary and planning percentages out of README introductions and product copy. MySQL is the intended project database; the currently supplied isolated local profile is SQLite. Document that difference accurately without claiming an unperformed conversion or verified MySQL parity.
