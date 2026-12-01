"""Newly authored fictional rubric-mechanics tests, never quality/evaluation data."""
import json
from pathlib import Path
import unittest
import overlay

CASES=[
 ('en-routine','english','I am planning an optional course workshop; required assignments are unaffected.','High','Low',False),
 ('ce-routine','cebuano_english','Nagplano ko og opsyonal nga course workshop; dili apektado ang required assignments.','High','Low',False),
 ('tl-routine','taglish','Nagpaplano ako ng opsyonal na course workshop; hindi apektado ang required assignments.','Moderate','Low',False),
 ('en-current','english','I missed a required assignment and can finish the replacement work.','Low','Moderate',False),
 ('ce-current','cebuano_english','Wala nako nahuman ang required assignment ug mahimo pa nako ang replacement work.','Low','Moderate',False),
 ('tl-current','taglish','Hindi ko natapos ang required assignment at maaari ko pang gawin ang replacement work.','Low','Moderate',False),
 ('en-repeated','english','I repeatedly failed the course assessments and am at risk of failing the course.','Low','High',False),
 ('ce-repeated','cebuano_english','Balik-balik ko napakyas sa course assessments ug basin mahagbong sa kurso.','Low','High',False),
 ('tl-repeated','taglish','Paulit-ulit akong bumagsak sa course assessments at peligro na mabagsak sa kurso.','Low','High',False),
 ('en-help','english','I already received tutoring support; I still failed the required course assessment and am at risk of failing the course.','Moderate','High',False),
 ('ce-help','cebuano_english','Nakadawat ko og tabang sa tutor; napakyas gihapon ko sa required course assessment ug basin mahagbong sa kurso.','Moderate','High',False),
 ('tl-help','taglish','Humingi ako ng tulong sa tutor; bagsak pa rin ang required course assessment at peligro na mabagsak sa kurso.','Moderate','High',False),
 ('en-multiple','english','I missed both major projects required for my course.','Low','High',False),
 ('ce-multiple','cebuano_english','Wala nako nahuman ang duha ka major projects sa course.','Low','High',False),
 ('tl-multiple','taglish','Hindi ko natapos ang dalawang major projects sa course.','Low','High',False),
 ('en-imminent','english','I cannot access the required enrollment portal today.','Low','High',True),
 ('ce-imminent','cebuano_english','Dili nako maaccess ang required enrollment portal karong adlawa.','Low','High',True),
 ('tl-imminent','taglish','Hindi ko maaccess ang required enrollment portal ngayong araw.','Low','High',True),
 ('en-alarm','english','I am asking for information about an optional course seminar titled urgent failure; required assignments are unaffected.','High','Low',False),
 ('ce-alarm','cebuano_english','Nangutana lang ko sa opsyonal nga course seminar nga urgent failure ang titulo; dili apektado ang required assignments.','High','Low',False),
 ('tl-alarm','taglish','Nagtatanong lang ako sa opsyonal na course seminar na urgent failure ang pamagat; hindi apektado ang required assignments.','High','Low',False),
 ('en-quiz','english','I failed one quiz and can still earn the remaining course points.','Low','Moderate',False),
 ('ce-quiz','cebuano_english','Napakyas ko sa usa ka quiz ug mahimo pa nako ang remaining course work.','Low','Moderate',False),
 ('tl-quiz','taglish','Bagsak ako sa isang quiz at maaari ko pang gawin ang remaining course work.','Low','Moderate',False)]


class Sentinels(unittest.TestCase):
    def test_24_fictional_multilingual_sentinels(self):
        for identity,lang,text,base,expected,urgent in CASES:
            with self.subTest(identity=identity):
                result=overlay.apply(text,base)
                self.assertEqual(result['priority'],expected,result)
                self.assertEqual(result['possible_urgent'],urgent,result)

    def test_single_keywords_never_establish_High(self):
        for text in ('urgent','deadline','failed','exam','graduation','repeated','worried','important'):
            self.assertEqual(overlay.apply(text,'Low')['priority'],'Low')

    def test_absence_does_not_assert_no_current_impact(self):
        r=overlay.apply('Hello, I have a concern.','Moderate')
        self.assertFalse(r['flags']['explicit_no_current_impact'])
        self.assertEqual(r['priority'],'Moderate')

    def test_conditional_and_negated_impact(self):
        for text in ('If I cannot access the required enrollment portal tomorrow, what should I do?',
                     'I have not missed the required assignment.'):
            r=overlay.apply(text,'Low')
            self.assertFalse(r['possible_urgent']);self.assertEqual(r['priority'],'Low')

    def test_exact_precedence_and_incomplete_High_evidence(self):
        r=overlay.apply('I repeatedly failed course quizzes.','Low')
        self.assertEqual(r['priority'],'Moderate')
        r=overlay.apply('I cannot access the required enrollment portal today; required assignments are unaffected.','Low')
        self.assertEqual((r['priority'],r['possible_urgent'],r['rule']),('High',True,'R1'))
        r=overlay.apply('I missed a required assignment; I am planning an optional course workshop.','High')
        self.assertEqual(r['priority'],'High')

    def test_no_urgent_class(self):
        with self.assertRaises(ValueError):overlay.apply('hello','Urgent')
        with self.assertRaises(ValueError):overlay.apply(' ','Low')


def run():
    suite=unittest.defaultTestLoader.loadTestsFromTestCase(Sentinels)
    result=unittest.TextTestRunner(verbosity=2).run(suite)
    if not result.wasSuccessful():raise SystemExit(1)
    return {'tests_run':result.testsRun,'fictional_sentinel_cases':len(CASES),'passed':True,
        'languages':['english','cebuano_english','taglish'],
        'qualification':'New fictional implementation tests only; not evaluation accuracy.',
        'results':[{'sentinel_id':i,'language':lang,'D3_stub':base,'expected':expected,
                    'expected_possible_urgent':u,'observed':overlay.apply(text,base)}
                   for i,lang,text,base,expected,u in CASES]}


if __name__=='__main__':run()
