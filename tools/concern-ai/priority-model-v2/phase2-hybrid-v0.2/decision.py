"""User-specified Phase 2 rule; no model, application or database dependencies."""
FIELDS = (
    'meaningful_current_academic_impact',
    'routine_clarification_or_planning_only',
    'minor_isolated_or_resolved_issue',
    'substantial_accumulated_academic_impact',
    'multiple_major_requirements_affected',
    'explicit_risk_of_failing_or_serious_progression_delay',
    'unresolved_serious_difficulty_after_prior_help',
    'repeated_major_assessment_problem',
    'critical_required_process_blocked_near_consequential_deadline',
    'imminent_same_day_or_next_day_consequence',
    'actively_blocked_from_critical_required_action',
)
HIGH_FIELDS = FIELDS[3:9]
CLASSES = ('Low', 'Moderate', 'High')


def validate_extraction(value):
    if not isinstance(value, dict) or set(value) != set(FIELDS):
        raise ValueError('Exactly the eleven evidence signals are required; no class output.')
    for field in FIELDS:
        item = value[field]
        if (not isinstance(item, dict) or set(item) != {'value', 'evidence'}
                or type(item['value']) is not bool or not isinstance(item['evidence'], str)):
            raise ValueError('Every signal requires a boolean value and string evidence: ' + field)
    return value


def evidence_checks(extraction, text):
    """Report grounding defects without changing an extracted boolean/prediction."""
    problems = []
    for field in FIELDS:
        item = extraction[field]
        excerpt = item['evidence']
        if item['value'] and not excerpt.strip():
            problems.append({'field': field, 'issue': 'true_without_excerpt'})
        elif item['value'] and excerpt not in text:
            problems.append({'field': field, 'issue': 'true_excerpt_not_verbatim'})
        elif not item['value'] and excerpt:
            problems.append({'field': field, 'issue': 'false_with_nonempty_evidence'})
        if len(excerpt) > 240:
            problems.append({'field': field, 'issue': 'excerpt_longer_than_240_characters'})
    return problems


def resolve(extraction):
    validate_extraction(extraction)
    raw = {f: extraction[f]['value'] for f in FIELDS}
    effective = raw.copy()
    contradiction = raw[FIELDS[1]] and raw[FIELDS[0]]
    # First apply the requested routine-only semantic consistency resolution.
    if raw[FIELDS[1]]:
        effective[FIELDS[0]] = False
    before_derivation = effective.copy()
    urgent = raw[FIELDS[9]] and raw[FIELDS[10]]
    # Then apply the explicitly authorized imminent critical-blockage derivation.
    # This ordering is frozen independently of case IDs and human labels.
    if urgent:
        effective[FIELDS[8]] = True
        effective[FIELDS[0]] = True
    high = effective[FIELDS[0]] and any(effective[f] for f in HIGH_FIELDS)
    priority = 'High' if high else 'Moderate' if effective[FIELDS[0]] else 'Low'
    return {'priority': priority, 'possible_urgent': urgent,
            'raw_contradiction': contradiction,
            'consistency_failures': ['routine_only_with_current_impact'] if contradiction else [],
            'routine_override_applied': raw[FIELDS[1]],
            'imminent_blockage_derivation_applied': urgent,
            'routine_only_with_imminent_blockage': raw[FIELDS[1]] and urgent,
            'derived_signal_changes': {f: effective[f] for f in (FIELDS[0], FIELDS[8])
                                       if effective[f] != before_derivation[f]},
            'effective_flags': effective,
            'raw_extraction_modified': False}


def decide(extraction):
    result = resolve(extraction)
    return {k: result[k] for k in ('priority', 'possible_urgent')}


def metrics(actual, predicted):
    if not actual or len(actual) != len(predicted):
        raise ValueError('Nonempty equal-length label vectors required.')
    matrix = [[0]*3 for _ in CLASSES]
    for truth, prediction in zip(actual, predicted):
        matrix[CLASSES.index(truth)][CLASSES.index(prediction)] += 1
    per_class = {}
    for i, name in enumerate(CLASSES):
        support = sum(matrix[i]); count = sum(row[i] for row in matrix)
        precision = matrix[i][i]/count if count else 0.
        recall = matrix[i][i]/support if support else 0.
        per_class[name] = {'precision': precision, 'recall': recall,
                           'f1': 2*precision*recall/(precision+recall) if precision+recall else 0.,
                           'support': support, 'predicted': count}
    correct = sum(matrix[i][i] for i in range(3))
    return {'records': len(actual), 'correct': correct, 'accuracy': correct/len(actual),
            'balanced_accuracy': sum(m['recall'] for m in per_class.values())/3,
            'macro_f1': sum(m['f1'] for m in per_class.values())/3,
            'macro_precision': sum(m['precision'] for m in per_class.values())/3,
            'macro_recall': sum(m['recall'] for m in per_class.values())/3,
            'per_class': per_class, 'confusion_matrix': matrix,
            'confusion_matrix_axes': {'rows': 'actual', 'columns': 'predicted', 'order': list(CLASSES)},
            'prediction_distribution': {n: per_class[n]['predicted'] for n in CLASSES},
            'overall_accuracy_90_percent': correct/len(actual) >= .9,
            'per_class_recall_90_percent': {n: m['support'] > 0 and m['recall'] >= .9 for n,m in per_class.items()},
            'zero_division_policy': '0 for undefined precision/recall/F1; absent support cannot pass recall.'}
