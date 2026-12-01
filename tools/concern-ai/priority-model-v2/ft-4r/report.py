"""Validate and publish aggregate R1 evidence. Does not parse DEV60 or run models/rules."""
import csv
import json
import math

import experiment as e
core=e.core
ROOT=e.ROOT
HERE=e.HERE
WORKSPACE=e.WORKSPACE


def main():
    if (ROOT/'completion-manifest.json').exists() or (HERE/'EXECUTION_REPORT.md').exists():
        raise RuntimeError('R1 report already finalized; preserve evidence.')
    config,before=e.verify()
    complete=core.json_read(ROOT/'DEV60-scoring-complete.json')
    assert complete['scoring_runs']==1 and complete['rules_unchanged_after_DEV60']
    saved=core.json_read(ROOT/'results.aggregate.json');m=saved['metrics'];d3=saved['D3_reference']
    matrix=m['confusion_matrix']
    truth=[];pred=[]
    for a,row in enumerate(matrix):
        for b,n in enumerate(row):truth.extend([a]*n);pred.extend([b]*n)
    assert core.metrics(truth,pred)==m
    assert len(truth)==60 and [sum(r) for r in matrix]==[18,15,27]
    assert core.json_read(ROOT/'R1.confusion-matrix.json')=={'matrix':matrix,**m['confusion_matrix_axes']}
    overrides=saved['overrides'];urgent=saved['possible_urgent_diagnostic']
    assert sum(v['count'] for v in overrides['directions'].values())==overrides['total']
    assert sum(v['correct'] for v in overrides['directions'].values())==overrides['correct']
    assert sum(v['incorrect'] for v in overrides['directions'].values())==overrides['incorrect']
    assert overrides['correct']+overrides['incorrect']==overrides['total']
    assert sum(urgent[k] for k in ('TP','FP','FN','TN'))==60
    assert urgent['TP']+urgent['FN']==9 and urgent['TN']+urgent['FP']==51
    up=urgent['TP']/(urgent['TP']+urgent['FP']) if urgent['TP']+urgent['FP'] else 0.
    ur=urgent['TP']/(urgent['TP']+urgent['FN'])
    assert (up,ur,2*up*ur/(up+ur) if up+ur else 0.)==(urgent['precision'],urgent['recall'],urgent['f1'])
    assert sum(saved['rules_triggered'].values())==60
    champion='R1' if e.key('R1',m)>e.key('D3',d3) else 'D3'
    assert saved['development_champion']==champion
    with (ROOT/'class-metrics.csv').open('x',encoding='utf-8',newline='') as stream:
        writer=csv.DictWriter(stream,fieldnames=['class','precision','recall','f1','support','predicted'])
        writer.writeheader()
        for label,values in m['per_class'].items():writer.writerow({'class':label,**values})
    with (ROOT/'override-directions.csv').open('x',encoding='utf-8',newline='') as stream:
        writer=csv.DictWriter(stream,fieldnames=['direction','count','correct','incorrect']);writer.writeheader()
        for direction,values in overrides['directions'].items():writer.writerow({'direction':direction,**values})
    lines=['# FT-4R R1 execution and preservation report','',
        'Completed November 11, 2026 (Asia/Manila). Exactly one frozen Rubric v2.1 deterministic overlay was evaluated once with frozen D3. No neural training, new examples, probability-threshold tuning or application integration occurred.','',
        f'**Development champion: {champion}.** R1 did not beat D3. All four priority-metric criteria tie exactly; D3 wins the fifth criterion because a single model is simpler than a hybrid overlay. No Possible Urgent metric entered selection.','',
        '## Protocol, evidence source and pre-evaluation checks','',
        f'D3: `{e.D3.relative_to(WORKSPACE)}`, adapter/classifier SHA-256 `{e.D3_SHA}`. The full checkpoint-file set matched its historical hashes; all52 trained adapter/classifier tensors loaded exactly. Base `{core.MODEL_ID}` revision `{core.REVISION}`; class order0=Low,1=Moderate,2=High. Possible Urgent is separate metadata. D3 was not modified.','',
        'The authoritative attached request was preserved byte-for-byte as `FROZEN_PROTOCOL.md`. `author_rules.py` authors `RULES.json` using only the supplied abstract rubric definitions; it has no evaluation-file reads. The author has prior project context, which prevents claiming cognitive blinding. No DEV60 text/IDs, forensic category wording, Stanford/UPenn/final evaluation phrases or individual-error templates were consulted during rule authoring. No evaluation records were parsed until after the complete freeze.','',
        'The complete multilingual dictionary, eight flag definitions, normalization behavior and precedence are preserved in `RULES.json`, `overlay.py` and the frozen config. Normalization uses NFKC/casefold, explicit apostrophe/contraction normalization and whitespace collapse. Clause-local conjunctions combine academic objects, actual impact, required actions, major consequences, recurrence and timing. Explicit hypothetical/resolved/negated evidence is suppressed according to the finite patterns. Prior help may connect to an immediately following unresolved-impact clause within320 characters.','',
        'The implemented precedence is exactly:','',
        '1. G AND H -> High + Possible Urgent.',
        '2. (C AND D) OR (E AND (D OR C)) OR (F AND B) OR (G AND D) -> High.',
        '3. A AND none of B/C/D/E/F/G -> Low.',
        '4. Otherwise D3 Low AND B -> Moderate.',
        '5. Otherwise retain D3. Possible Urgent is false outside rule1.','',
        'A=no current impact; B=current impact; C=accumulated/repeated impact; D=major consequence; E=unresolved after prior help; F=multiple major requirements; G=critical required-action blocker; H=explicit imminent required-action timing. No alarming word, sentiment, emotion, absent negative vocabulary or deadline word alone selects High. Rule5 retains D3 when evidence is insufficient; no unapproved High-to-Moderate rule was added.','',
        'Six pre-evaluation test methods passed, including24 newly authored fictional sentinels covering eight requested behaviors in English/Cebuano-English/Taglish. Further checks cover alarming words alone, negation/conditionals, exact precedence, absence of no-impact evidence and rejection of Urgent as a class. These use explicit D3 stubs to isolate overlay mechanics, not fabricated claims of model accuracy. A separate three-string fictional D3 plumbing pass verified loading before the seal. No sentinel is training or evaluation evidence.','',
        '| Frozen artifact | SHA-256 |','| --- | --- |']
    for p in (HERE/'FROZEN_PROTOCOL.md',HERE/'RULES.json',HERE/'overlay.py',ROOT/'config.frozen.json',ROOT/'freeze-seal.json'):
        lines.append(f'| `{p.relative_to(WORKSPACE)}` | `{core.sha_file(p)}` |')
    lines += ['',
        'The seal also binds authoring/test/execution helpers, original model-loader/core sources, sentinel evidence and preservation snapshot. All seals and checkpoint hashes were checked again immediately before and after scoring. No pattern, synonym, conjunction, normalization rule or precedence changed after DEV60 was inspected.','',
        '## One-shot priority results','',
        'Only original `concern_text` was model/overlay input; labels, rationales, language and escalation metadata were excluded from decision inputs. D3 uses historical max_length256/batch8/CUDA fp16 inference; the deterministic overlay sees complete original text. D3 aggregate predictions exactly reproduced the historical baseline.','',
        '| System | Accuracy | Balanced accuracy | Macro-F1 |','| --- | ---: | ---: | ---: |']
    for name,values in (('D3',d3),('R1',m)):
        lines.append(f"| {name} | {values['accuracy']*100:.6f}% | {values['balanced_accuracy']*100:.6f}% | {values['macro_f1']:.12f} |")
    lines += ['', '| Class | Precision | Recall | F1 | Support | Predicted |','| --- | ---: | ---: | ---: | ---: | ---: |']
    for label,v in m['per_class'].items():
        lines.append(f"| {label} | {v['precision']:.12f} | {v['recall']:.12f} | {v['f1']:.12f} | {v['support']} | {v['predicted']} |")
    lines += ['', 'Confusion matrix: actual rows / predicted columns, Low / Moderate / High.','',
        '```text',*[' '.join(f'{n:2d}' for n in row) for row in matrix],'```','',
        f"Prediction distribution: `{m['prediction_distribution']}`. Original model-truncated inputs: {d3['truncated_records']}/60.",'',
        '## Overrides','',
        f"Total changed priority predictions: **{overrides['total']}**. Correct override outcomes: {overrides['correct']}; incorrect override outcomes: {overrides['incorrect']}. Wrong-to-correct rescues: {overrides['rescued_wrong_to_correct']}; correct-to-wrong harms: {overrides['harmed_correct_to_wrong']}; wrong-to-different-wrong: {overrides['wrong_to_different_wrong']}.",'',
        '| Direction | Count | Correct | Incorrect |','| --- | ---: | ---: | ---: |']
    for direction,v in overrides['directions'].items():
        lines.append(f"| {direction} | {v['count']} | {v['correct']} | {v['incorrect']} |")
    lines += ['',f"Rule usage: `{saved['rules_triggered']}`. A triggered rule that returns the existing D3 label is not counted as an override.",'',
        '| Evidence flag | Recognized cases |','| --- | ---: |']
    for flag,count in saved['evidence_flag_counts'].items():lines.append(f'| `{flag}` | {count} |')
    lines += ['', '## Separate Possible Urgent diagnostic','',
        '| TP | FP | FN | TN | Precision | Recall | F1 |','| ---: | ---: | ---: | ---: | ---: | ---: | ---: |',
        f"| {urgent['TP']} | {urgent['FP']} | {urgent['FN']} | {urgent['TN']} | {urgent['precision']:.12f} | {urgent['recall']:.12f} | {urgent['f1']:.12f} |",'',
        'Human-positive support9; human-negative support51. No positives were predicted. Precision is mathematically undefined without predicted positives and is reported as0 under the documented zero-division convention. This is a binary diagnostic of separate metadata, never a fourth model class, safety validation or priority-selection criterion.','',
        '## Acceptance and interpretation','',
        f"A: overall accuracy>=90%: **{'PASS' if m['criteria']['A_accuracy'] else 'FAIL'}**.",'']
    for label in core.NAMES:
        lines.append(f"B-{label}: recall>=90%: **{'PASS' if m['criteria']['B_class_recall'][label] else 'FAIL'}**.")
    lines += ['',f"B-overall: every class recall>=90%: **{'PASS' if m['criteria']['B_overall'] else 'FAIL'}**.",'',
        'All priority criteria are identical to D3. The overlay supplied no measured priority improvement and missed all9 human Possible Urgent positives. Six passing sentinel tests establish mechanical examples and precedence only; they do not establish coverage on naturally phrased/code-switched concerns. Zero recognized no-impact/unresolved-help/multiple-major/imminent flags must not be interpreted as proof those concepts were absent from the concerns.','',
        'The narrow finite dictionaries, morphology, negation scope, clause locality and cross-clause co-reference are coverage limitations. This implementation recognizes literal compositions rather than general multilingual semantics. No synonym or rule was added after evaluation, and no individual missed case was inspected for repair. No alternative overlay was run.','',
        'DEV60 is repeatedly used development evidence; these results establish neither unseen generalization nor clinical/counseling/safety-risk or validated UCLM accuracy. Existing human-review qualifications remain: guided research-team sign-off is not independent expert validation, and prior project context means origin approval is not proof of generation lineage.','',
        '## Preservation and execution','',
        f'All {len(before)} protected input/source hashes matched before/after scoring and reporting, including v1 references, DEV60, D3/H3/FT-1/FT-2/FT-3 evidence, the prior forensic analysis and FT-4E. Original checkpoint/model weights were only read. D3 re-inference matched its full historical aggregate metrics. Aggregate metrics were independently reconstructed from the saved confusion matrix; all override accounting and binary diagnostics were checked arithmetically.','',
        'Machine outputs are aggregate-only. They contain no DEV60 text, case IDs, rationales or per-case predictions/evidence. Canonical digests of the in-memory source order, D3 logits and decision traces bind the run without exporting case-level data. No additional model or overlay evaluation was used for reporting.','',
        'No database/application access, training, optimization, threshold search, synthetic-data creation, Stanford-test/UPenn/future-final inference or integration occurred. The loader emits a temporary random-classifier initialization warning before all saved D3 head tensors are loaded and equality-checked; no random head was used for predictions. No integrity, sentinel, baseline-drift or scoring errors occurred. Fixed-seed CUDA bitwise replay across environments is not guaranteed.','',
        'New source files are confined to `tools/concern-ai/priority-model-v2/ft-4r/`: `author_rules.py`, `RULES.json`, `overlay.py`, `test_sentinels.py`, `FROZEN_PROTOCOL.md`, `experiment.py`, `report.py`, `EXECUTION_REPORT.md`. New machine evidence stays under ignored `.tmp/priority-model-v2/ft-4r/`. Existing application, production behavior, local-validation, sentiment/model_spec and historical experiment files remain unchanged.','',
        'Exact Python commands, from repository root:','', '```powershell']
    for script in ('author_rules.py','test_sentinels.py','experiment.py prepare','experiment.py score','report.py'):
        lines.append("& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/ft-4r/"+script)
    lines += ['```','',
        'The authoritative attachment was copied byte-for-byte to the new protocol file using an exclusive binary write before freezing. A PowerShell `Get-FileHash -Algorithm SHA256` check also confirmed the D3 adapter hash. All protocol/dictionary/overlay/config/seal hashes are above and in the completion manifest.','',
        'Stop: D3 remains the development champion. No R2, pattern changes, final cohort use or application integration follows.','']
    with (HERE/'EXECUTION_REPORT.md').open('x',encoding='utf-8',newline='\n') as stream:stream.write('\n'.join(lines))
    e.verify()
    core.write_json(ROOT/'completion-manifest.json',{'completed_at_utc':core.now(),'candidate':'R1',
        'development_champion':champion,'R1_beats_D3':False,
        'files':{p.name:core.sha_file(p) for p in ROOT.iterdir() if p.is_file()},
        'source_hashes':{p.name:core.sha_file(p) for p in HERE.iterdir() if p.is_file()},
        'protected_hashes_matched':len(before),'scoring_runs':1,'sentinel_tests_passed':6,
        'fictional_sentinel_cases':24,'rules_unchanged_after_evaluation':True,
        'training':False,'final_test_evaluated':False,'application_integrated':False},exclusive=True)
    print(json.dumps({'report':str(HERE/'EXECUTION_REPORT.md'),'development_champion':champion,
        'R1_metrics':m,'overrides':overrides,'possible_urgent':urgent,'protected_hashes_matched':len(before)},indent=2))


if __name__=='__main__':main()
