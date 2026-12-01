"""Frozen R1 compositional rubric evidence and exact precedence. No ML/dependencies."""
import json
from pathlib import Path
import re
import unicodedata

HERE=Path(__file__).resolve().parent
RULES=json.loads((HERE/'RULES.json').read_text(encoding='utf-8'))
P={k:[re.compile(v) for v in values] for k,values in RULES['patterns'].items()}
FLAGS=list(RULES['definitions'])


def normalize(text):
    if not isinstance(text,str) or not text.strip():raise ValueError('Nonblank concern_text required.')
    text=unicodedata.normalize('NFKC',text).casefold().replace('\u2019',"'").replace('\u2018',"'")
    for before,after in RULES['normalization']['contractions'].items():text=text.replace(before,after)
    return ' '.join(text.split())


def has(key,text):return any(p.search(text) for p in P[key])


def affirmative(key,text):
    for pattern in P[key]:
        for match in pattern.finditer(text):
            prefix=text[max(0,match.start()-55):match.start()]
            if not has('negation',prefix):return True
    return False


def evidence(text):
    clauses=[s.strip(' ,:-') for s in re.split(r'[.!?;]+|\b(?:but|however|pero|apan)\b',normalize(text)) if s.strip(' ,:-')]
    flags={name:False for name in FLAGS}
    trace={name:[] for name in FLAGS}
    def mark(index,clause):
        flags[FLAGS[index]]=True;trace[FLAGS[index]].append(clause)
    prior=''
    for i,c in enumerate(clauses):
        if has('hypothetical',c):prior='';continue
        academic=has('academic',c)
        optional=has('optional',c)
        required=has('required',c)
        noimpact=has('unaffected',c)
        if academic and (has('routine',c) or optional or noimpact):mark(0,i)
        eligible=academic and not has('resolved',c) and not noimpact and (not optional or required)
        impact=eligible and affirmative('impact',c)
        recurrence=impact and has('recurrence',c)
        major=eligible and affirmative('major_consequence',c)
        # Inherent major requirements count as required, never a bare 'exam'.
        major_required=has('major_requirement',c)
        blocker=eligible and affirmative('blocker',c) and has('action',c) and (required or major_required)
        imminent=eligible and has('imminent',c) and has('action',c) and (required or major_required)
        if impact:mark(1,i)
        if recurrence:mark(2,i)
        if major:mark(3,i)
        context=(prior+' '+c)[-320:]
        if impact and has('unresolved',c) and affirmative('prior_help',context) and (major or recurrence or major_required):mark(4,i)
        matches=[]
        for pattern in P['major_requirement']:
            matches.extend((m.start(),m.end(),m.group()) for m in pattern.finditer(c))
        disjoint=[]
        for m in sorted(matches):
            if not disjoint or m[0]>=disjoint[-1][1]:disjoint.append(m)
        multiple=has('multiple_major',c) or (len(disjoint)>=2 and any(
            a[2]!=b[2] and has('requirement_connector',c[a[1]:b[0]])
            for a,b in zip(disjoint,disjoint[1:])))
        if impact and multiple:mark(5,i)
        if blocker:mark(6,i)
        if imminent:mark(7,i)
        prior=c
    return flags,trace


def apply(text,d3_prediction):
    if d3_prediction not in ('Low','Moderate','High'):raise ValueError('Three-class D3 prediction required.')
    flags,trace=evidence(text)
    a,b,c,d,e,f,g,h=[flags[name] for name in FLAGS]
    if g and h:priority,urgent,rule='High',True,'R1'
    elif (c and d) or (e and (d or c)) or (f and b) or (g and d):priority,urgent,rule='High',False,'R2'
    elif a and not any((b,c,d,e,f,g)):priority,urgent,rule='Low',False,'R3'
    elif d3_prediction=='Low' and b:priority,urgent,rule='Moderate',False,'R4'
    else:priority,urgent,rule=d3_prediction,False,'R5'
    return {'priority':priority,'possible_urgent':urgent,'rule':rule,'flags':flags,
            'evidence_clause_indices':trace,'D3_prediction':d3_prediction,'overridden':priority!=d3_prediction}
