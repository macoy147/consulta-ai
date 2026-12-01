# Human labeling guide: faculty attention priority

Status: proposed guide for review. No examples or human labels have been collected in this framework.

Label the faculty attention needed by the concern text. Consider the stated effect on academic progress/participation, time sensitivity and escalation. Use only the supplied text; do not invent facts or infer severity from the student's identity, language choice, grammar or emotional wording alone.

| Label | Meaning | What the human reviewer should consider |
| --- | --- | --- |
| `low` | Routine/non-urgent faculty attention. | Routine information, ordinary clarification or planning without a stated material effect on participation or academic progress. |
| `moderate` | A concern requiring timely faculty attention because academic progress or participation is being affected. | An active obstacle, ongoing difficulty or participation problem that merits timely help. Record the evidence and relevant time context. |
| `high` | A serious, escalating or highly time-sensitive concern requiring prompt faculty attention. | A substantial academic impact, an escalating unresolved concern or a highly time-sensitive blocker. Explain why prompt faculty attention is justified. |

These are qualitative human judgments, not keyword, sentiment or numeric scoring rules. A deadline alone does not automatically establish High; describe the impact and time pressure together. If essential context is missing, record uncertainty in `notes` and seek human clarification/adjudication before finalizing the label. Do not let a desired class quota determine the answer.

**Urgent is outside this classifier.** Do not enter `urgent`, coerce an out-of-scope emergency into High, or use this exercise for a safety/clinical decision. Exclude cases requiring a separate escalation/human-reviewed state from the three-class dataset and follow the applicable institutional human process outside this experiment.

## Recording labels

1. Give each concern a stable nonidentifying `example_id`, such as the format `CAI-LV-001`. Never use a student number, name, email or account identifier.
2. Enter the original fictional/deidentified wording in `concern_text`. Preserve code-switching, spelling, punctuation and meaningful context; do not translate it to improve model performance.
3. Set the human-declared `language_style`: `english`, `cebuano_english`, `taglish` or `other`. Cebuano-English and Tagalog-English are distinct categories. Explain the language mix in notes for `other`. The tool does not detect language.
4. Enter a human-selected `human_priority` and a short evidence-based `rationale`. Provide a pseudonymous `labeler_id` or a broad `labeler_role` (both are supported). Use aliases rather than personal names.
5. A second reviewer, blind to the first label and all model predictions, may independently supply `second_label`. Record the second-reviewer alias in notes or the controlled annotation log.
6. When labels differ, a human adjudicator records `adjudicated_label`, the reasoning and adjudicator alias in notes/the annotation log. The tool does not vote, average, guess or choose between disagreements. An adjudicated label requires a recorded second label. Keep the two original labels intact.

Scoring uses the recorded human adjudicated label when present. Otherwise it uses `human_priority` only when the second label is absent or agrees. An unresolved disagreement blocks scoring for the entire file; no row is silently dropped. Label and enum cells may have surrounding whitespace, but use the documented lowercase values.

## Privacy and independence

- Prefer human-authored fictional concerns for the first pilot. Deidentified material requires an authorized, separate human preparation/privacy process; this framework does not access application records or databases.
- Remove names, student IDs, contact details, handles, exact addresses, links to personal records and identifying combinations of course/schedule/incidents. Use generic aliases and only necessary academic context. Apply this review to rationale, notes and labeler fields too.
- Labelers reviewing code-switched text must understand the relevant languages and local academic context. Do not substitute machine translation or model predictions for a human judgment.
- Label without seeing this classifier's predictions. Lock the human dataset and rationale before prediction. Model outputs must never be copied into any human-label column.
- Do not copy concerns from Stanford/UPenn or paraphrase them into a supposedly independent local benchmark. Avoid duplicate/translated versions of the same case; record known related cases in notes for review.

Privacy pattern checks are only a screening aid. They cannot establish anonymity, source authenticity, labeling expertise or genuine human authorship. The required review record documents human attestations; it is not proof that those reviews occurred.
