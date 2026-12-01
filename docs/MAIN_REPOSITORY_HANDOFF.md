# Main development repository

December 1, 2026. Version 3.0 source is published in the private repository [tanocarlfrance-debug/Capstone-Project-CONSULTA.AI](https://github.com/tanocarlfrance-debug/Capstone-Project-CONSULTA.AI), with `main` as the development branch. GitHub confirmed private visibility and `main` as the default branch. This checkout is connected on `main`, tracking `origin/main`. This handoff does not establish deployment or production acceptance.

## Source and history

The main source tree is the current `C:/Capstone-Project-CONSULTA.AI-version-3.0` workspace. Its closest original history checkpoint is `version-3.0`, commit `3e0b4a6854367f536aeff22032dc230e47a09dd5`. The new main snapshot retains that ancestry and the original authorship of prior commits.

Original branches `version-1.0`, `version-2.0`, `version-3.0`, `develop`, `feature/ai-integration`, `feature/ui-fixes` and `proposed-presentation-demo`, together with tags `v2.0.0` and `v2.0.1`, are preserved at their existing object IDs. They are historical branches; create new work from current `main`. No original repository branch, default branch, tag or history is rewritten.

The original `TagoJustin/Capstone-Project-CONSULTA.AI` repository and the earlier `tanocarlfrance-debug/Consulta-AI` repository remain separate and unchanged. The new repository is private. Local `origin` identifies the new repository; any original-repository `upstream` is read-only for publication purposes. Existing `D:` clones are not switched or repointed.

The current source replaces the older default-link policy test with the existing broader code/link authentication-policy tests. Two older handoff documents absent from this workspace remain available in the original version-3.0 history. Source from later original feature branches is retained on those historical branches rather than silently merged into the current HITL/Qwen implementation.

## Current implementation and evidence

- Mandatory case review separates provisional intake/category/priority/route suggestions from authorized human decisions; ordinary formal actions remain gated. See [Phase 3A](HITL_PHASE3A_HANDOFF.md).
- Frozen Qwen priority evidence, separate Possible Urgent, explicit human review and the Faculty detail panel remain intact. See [Phase 3B](PRIORITY_PHASE3B_HANDOFF.md).
- Native MySQL acceptance was performed on a separate disposable MySQL 26.7.0 instance; actual browser acceptance remains blocked. Direct 000120 rollback removes AI columns, and failed 000130 DDL can partially commit. See [acceptance addendum](PRIORITY_PHASE3B_ACCEPTANCE_ADDENDUM.md).
- Student and Staff sign-in entries cover Student, Faculty, Dean, Guidance / SAO and Admin. Existing role authority and login protections are retained. The complete isolated application run passed 1,559 tests / 12,918 assertions. See [login UI](AUTH_LOGIN_UI_HANDOFF.md).
- A subsequent local verification-requirement toggle passed 33 isolated tests / 496 assertions. These overlapping results are not summed. No working database was used for tests.

## Local configuration and private data

Working `.env`, application keys, SMTP credentials, databases, sessions, logs, uploads, drafts, backups, installed model weights and temporary execution evidence are excluded from source publication. The database remains this checkout's existing MySQL database; publishing source does not migrate or transfer its records. Composer dependencies and runtime installations are installed separately using the documented setup.

The main local checkout currently uses the explicitly authorized temporary `AUTH_REQUIRE_VERIFIED_EMAIL=false` override for functional review. It stays in the ignored `.env`; `.env.example` and source defaults still require verification. Cloning the source does not copy this temporary override. [Review-mode instructions](LOCAL_FUNCTIONAL_REVIEW_MODE.md) describe setup/restoration without changing verification timestamps. Real SMTP delivery remains a separate configuration/acceptance requirement.

Frozen v0.2 extraction/resolution files, Final90 artifacts and priority runtime contracts use byte-preserving Git attributes. They must retain their hashes through commit and checkout. No research, evaluation, retraining or model-weight change is part of publication.

## Continuing development

New clones should open the default `main` branch. Follow [local setup](LOCAL_SETUP.md), preserving existing data/keys on an established installation. Review pending migrations and a backup/forward-recovery plan separately before touching any populated database. The source publication performs no working migration, reset or reseed.

Keep original contributors' history intact. Use new feature branches from `main`, run appropriate isolated checks, and avoid force-pushing preserved branches or tags. Review [current readiness](READINESS_PLAN.md) before claiming a deployment or broader manuscript acceptance.

Private publication evidence is under `.tmp/github-main-20261201/`, including source inventories, staged privacy checks, before/after references and repository API verification. Tokens, passwords and private account records must never be printed or committed as evidence.

## Publication verification

The source-import commit is `5bfc71a120c85eec337116feb9e72bd8887b20ef`. GitHub API and Git checks confirmed the expected main source, seven unchanged historical branch heads and both unchanged milestone tags. The original repository's full branch/tag map and the earlier own repository's main hash remained unchanged. No force push, tag replacement or original-repository default change occurred.

The explicit source inventory contains 1,179 files (approximately 49 MB), excluding runtime/private data and generated Python caches. A bounded current-source scan and a scan of 1,740 original reachable blobs found no current local secret value or checked token/private-key pattern in the published tree/history. These checks are not an exhaustive historical secret audit. The working key had been present in the local `.env.example`; it was cleared from the example before committing and was absent from the original reachable blobs checked. The working `.env`, key and encrypted records were not changed.

Byte-preserving attributes retained all 200 included concern-research/priority-runtime files and the research evidence audit through commit and fresh checkout. Archived whitespace was left intact; only trailing whitespace on five test fixture lines and one test-bootstrap EOF was cleaned. The prepublication isolated regression passed **162 tests / 1,447 assertions**, with zero errors, failures or skips. Six mocked Python runtime-contract tests passed from the fresh checkout. No model inference or Final90 evaluation was performed.

A prior sandbox-only local checkout attempt was blocked by Git's Windows signal-pipe permission; the successful approved retry and all execution evidence are retained privately. The earlier complete 1,559-test result remains the application baseline; counts overlap and are not summed. Browser acceptance, SMTP delivery, working migrations and production rollout remain outside this publication result.
