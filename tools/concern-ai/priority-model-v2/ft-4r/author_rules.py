"""Author the R1 dictionaries from the supplied abstract rubric only; no data reads."""
import json
from pathlib import Path

HERE=Path(__file__).resolve().parent

RULES={
 'rubric':'v2.1','candidate':'FT-4R R1','languages':['english','cebuano_english','taglish'],
 'source':'Only the user-supplied Rubric v2.1 concepts and abstract flag definitions; no evaluation phrases/templates.',
 'qualification':'Finite compositional lexical evidence, not semantic understanding or validated multilingual accuracy. Author has prior project context; source restriction is an auditable operational constraint, not proof of cognitive blinding.',
 'normalization':{'unicode':'NFKC','case':'casefold','apostrophes':'curly to ASCII',
   'contractions':{"can't":'cannot',"couldn't":'could not',"didn't":'did not',"don't":'do not',"doesn't":'does not',"isn't":'is not',"wasn't":'was not',"haven't":'have not',"hasn't":'has not',"won't":'will not'},
   'whitespace':'collapse','clauses':'split punctuation .!?; and contrast markers but/however/pero/apan; no cross-clause keyword pooling',
   'prior_help_context':'same or immediately preceding clause, at most 320 normalized characters; no evaluation-derived phrase storage',
   'negation':'suppress actual-impact matches if English no/not/never, Cebuano dili or Tagalog hindi immediately precedes the matched expression within four words; listed inability phrases are affirmative problem evidence',
   'hypothetical':'ignore clauses explicitly posed as conditional/hypothetical or resolved historical impact',
   'optional':'optional/practice/enrichment clauses do not establish impact unless an explicit required/mandatory cue is also present'},
 'definitions':{
   'explicit_no_current_impact':'Affirmative routine/planning/optional/informational purpose or explicit statement that current required academic work is unaffected; never absence of negative words.',
   'explicit_current_impact':'Actual academic consequence plus academic object in the same eligible clause.',
   'explicit_accumulated_or_repeated_impact':'Explicit recurrence/accumulation cue plus actual academic impact in the same eligible clause.',
   'explicit_major_consequence':'Explicit failing/progression/completion risk or inability to complete a major required academic action, in academic context.',
   'explicit_unresolved_after_help':'Prior help/consultation/remediation occurred in this or previous clause, and an actual significant academic problem explicitly persists.',
   'explicit_multiple_major_requirements':'Explicit plurality of major requirements, or two distinct named major requirements joined together, plus actual impact.',
   'explicit_critical_blocker':'Active inability expression plus an academic action and explicit required/mandatory or inherently required major academic object in the same eligible clause.',
   'explicit_imminent_deadline':'Explicit same/next-day timing connected to a required academic action in this clause; never deadline/urgent alone.'},
 'patterns':{
  'academic':[
   r'\b(?:assignment|assessment|quiz|exam|test|course|class|lecture|attendance|grade|mark|score|academic|module|submission|enrollment|registration|practicum|internship|placement|thesis|capstone|dissertation|graduation|degree|credit|laboratory|lab|project|report|requirement|subject|presentation|oral defense|defense|clearance|transcript|portal|learning platform|LMS)s?\b',
   r'\b(?:buluhaton|klase|asignatura|grado|iskor|pagsulay|pagsulod|proyekto|kurso|graduwasyon|pagtambong|rekisito|takdang aralin|gawain|pagsusulit|pagpasok|marka|pagtatapos|pagpapatala)\b'],
  'routine':[
   r'\b(?:i (?:am |would like to )?(?:plan|planning)|just (?:planning|asking|clarifying)|routine (?:inquiry|question)|(?:request|asking|ask|clarify|clarification|information|explanation).{0,55}(?:schedule|procedure|policy|meaning|format|office hours|syllabus)|(?:where|when|what time|how do i).{0,55}(?:schedule|consultation|office hours|enroll|register))\b',
   r'\b(?:nagplano|nangutana lang|mangutana lang|klarohon lang|kasayuran lang|magplano|nagtatanong lang|magtatanong lang|linawin lang|nagpaplano|impormasyon lang)\b'],
  'optional':[r'\b(?:optional|enrichment|practice only|for practice|opsyonal|pangpraktis|boluntaryo|pampalawak)\b'],
  'unaffected':[
   r'\b(?:(?:required|current|academic|course|class).{0,55}(?:unaffected|up to date|on track|not affected)|no (?:current |academic |meaningful )*(?:impact|problem|effect)|nothing (?:is |has been )?(?:missed|affected))\b',
   r'\b(?:wala(?:y|ng) (?:epekto|problema).{0,50}(?:klase|academic|required|kurso)|dili apektado.{0,50}(?:klase|required|academic)|hindi apektado.{0,50}(?:klase|required|academic)|ayos (?:pa |ang )*.{0,30}(?:required|academic))\b'],
  'impact':[
   r'\b(?:missed|incomplete|unfinished|overdue|failed|failing|absent|lost access|lost (?:my |the )?(?:grade|score|submission)|(?:grade|score|mark)s? (?:fell|dropped|declined)|(?:grade|score|mark)s? (?:is|are) (?:low|missing|incorrect)|(?:cannot|unable to|blocked from) (?:\w+\s+){0,3}(?:access|submit|upload|attend|complete|take|sit|register|enroll|proceed|participate)|(?:submission|access|record|attendance).{0,25}(?:error|missing|blocked|rejected)|(?:rejected|rejection).{0,30}(?:project|thesis|capstone|report))\b',
   r'\b(?:napakyas|nahagbong|nasipyat|naulahi|kulang|wala (?:ko |nako )?(?:ka(?:submit|sulod|attend|take)|nahuman|napasa)|dili (?:ko |nako )?ma(?:access|submit|upload|human|padayon)|ubos.{0,20}(?:grado|iskor)|bagsak|bumagsak|hindi (?:ko )?na(?:ipasa|tapos|pasukan)|hindi (?:ko )?ma(?:access|ipasa|kumpleto|pasukan|enroll)|mababa.{0,20}(?:marka|grado)|kulang.{0,20}(?:gawain|rekisito)|hindi nakapasok)\b'],
  'recurrence':[
   r'\b(?:repeated(?:ly)?|recurring|several|multiple|many|accumulated|backlog|again|(?:two|three|four|five|six|[2-9]|[1-9][0-9]+) (?:missed|required|failed|major|consecutive|overdue)?\s*(?:assignments|assessments|exams|classes|sessions|weeks|requirements|projects))\b',
   r'\b(?:balik.balik|daghan|daghang|pila ka|natapok|nausab|kapila|sunod.sunod|paulit.ulit|marami|maraming|ilang|naipon|muli|magkakasunod)\b'],
  'major_consequence':[
   r'\b(?:(?:risk|danger|likely|about|going).{0,20}(?:fail|failing|lose (?:my |the )?(?:degree|credit|place))|(?:progression|graduation|completion|degree|placement|internship).{0,35}(?:blocked|prevented|at risk|cannot proceed|will not proceed)|(?:cannot|unable to).{0,35}(?:complete|take|sit|finish|proceed).{0,40}(?:mandatory|major|required|final|graduation|thesis|capstone|dissertation|placement)|(?:mandatory|major|final|required).{0,35}(?:exam|assessment|project|placement|thesis).{0,35}(?:cannot proceed|cannot be completed|blocked|prevented))\b',
   r'\b(?:(?:risgo|posible|basin|delikado|peligro).{0,25}(?:mahagbong|mabagsak|bumagsak|dili makagraduate|hindi makapagtapos)|(?:graduwasyon|pagtatapos|pag.progreso|internship|placement).{0,30}(?:napugngan|nahunong|dili mapadayon|hindi matuloy)|(?:dili|hindi).{0,25}(?:mahuman|matapos|makumpleto|matuloy).{0,40}(?:mandatory|major|required|final|thesis|capstone|practicum))\b'],
  'prior_help':[
   r'\b(?:already|previously|after|despite|received|attended|completed|had|tried|sought|consulted|met with).{0,65}(?:help|support|remediation|consultation|tutor|teacher|instructor|adviser|correction|assistance)\b',
   r'\b(?:human|bisan|nakadawat|nakigkita|nakakonsulta|nagpakonsulta|nangayo|nitambong|nakaattend|pagkatapos|kahit|humingi|nagpatulong|nakipagkita|nakakuha).{0,60}(?:tabang|tabang sa|tutor|teacher|instructor|adviser|remediation|consultation|tulong|guro|suporta|pagwawasto)\b'],
  'unresolved':[
   r'\b(?:still|remains?|continues?|unresolved|not resolved|persists?|not improved|no improvement|not corrected)\b',
   r'\b(?:gihapon|wala pa masulbad|nagpadayon|hindi pa naayos|hindi pa nalutas|pa rin|wala pang pagbabago)\b'],
  'major_requirement':[
   r'\b(?:(?:major|final|mandatory|required).{0,20}(?:assessment|exam|project|report|presentation|requirement)|thesis|capstone|dissertation|practicum|internship|placement|oral defense)\b',
   r'\b(?:pangunang proyekto|pangunang pagsulay|panghuling pagsusulit|pangunahing proyekto)\b'],
  'multiple_major':[
   r'\b(?:multiple|several|two|three|four|both|[2-9]).{0,25}(?:major|final|mandatory|required).{0,20}(?:assessments|exams|projects|reports|presentations|requirements)\b',
   r'\b(?:daghang|daghan|duha|tulo|maraming|dalawang|tatlong|parehong).{0,25}(?:major|final|mandatory|required).{0,20}(?:assessment|exam|project|report|requirement)s?\b'],
  'required':[r'\b(?:required|mandatory|compulsory|obligatory|kinahanglan|gikinahanglan|obligado|kailangan|kinakailangan|sapilitan)\b'],
  'action':[
   r'\b(?:submit|upload|access|attend|complete|take|sit|register|enroll|proceed|participate|finish|defend|present|approve|approval|submission|registration|enrollment)\b',
   r'\b(?:mosubmit|makasubmit|pagsubmit|isumite|ipasa|maipasa|pagsumite|matapos|mahuman|makasulod|pagsulod|pagpasok|makaaccess|maaccess|makapadayon|magpatuloy|makarehistro|magparehistro)\b'],
  'blocker':[
   r'\b(?:cannot|unable to|blocked from|prevented from|cannot proceed|cannot be (?:submitted|completed|taken)|(?:portal|system|account|registration|enrollment|submission).{0,25}(?:blocked|locked|disabled|rejects))\b',
   r'\b(?:dili (?:ko |nako )?(?:maka|ma|ka)|wala (?:ko |nako )?ka(?:submit|enroll|register)|hindi (?:ko )?(?:ma|maka)|di (?:ko )?(?:ma|maka)|nakaharang|naka.block|napugngan)\w*'],
  'imminent':[
   r'\b(?:today|this afternoon|this evening|tonight|tomorrow|same.day|next.day|closes? (?:now|immediately)|closing (?:now|immediately)|immediate (?:closing|cutoff))\b',
   r'\b(?:karon|karong (?:adlawa|hapon|gabii)|ugma|ngayong (?:araw|hapon|gabi)|ngayon|bukas|magsasara na|hapit na mosira)\b'],
  'hypothetical':[r'\b(?:what if|if ever|hypothetical|suppose|for example|if i|if my|kung sakali|kung ako|kung dili|kon ako)\b'],
  'resolved':[r'\b(?:now resolved|already resolved|now fixed|already fixed|no longer (?:a problem|affected)|resolved last|naayos na|nasulbad na|okay na)\b'],
  'negation':[r'\b(?:no|not|never|dili|hindi)\s+(?:\w+\s+){0,3}$'],
  'requirement_connector':[r'\b(?:and|plus|as well as|ug|at|pati)\b']},
 'precedence':[
  {'id':'R1','if':'G and H','priority':'High','possible_urgent':True},
  {'id':'R2','if':'(C and D) or (E and (D or C)) or (F and B) or (G and D)','priority':'High','possible_urgent':False},
  {'id':'R3','if':'A and not any(B,C,D,E,F,G)','priority':'Low','possible_urgent':False},
  {'id':'R4','if':'D3 == Low and B','priority':'Moderate','possible_urgent':False},
  {'id':'R5','if':'otherwise','priority':'D3','possible_urgent':False}]
}

if __name__=='__main__':
    with (HERE/'RULES.json').open('x',encoding='utf-8',newline='\n') as stream:
        json.dump(RULES,stream,ensure_ascii=False,indent=2);stream.write('\n')
    print('Authored RULES.json from the supplied abstract rubric; no evaluation inputs read.')
