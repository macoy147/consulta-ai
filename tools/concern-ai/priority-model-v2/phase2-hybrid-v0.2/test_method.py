"""Synthetic in-memory method tests only. No inference, workbook or database."""
import json
import unittest
from unittest.mock import patch

import client
from decision import FIELDS,HIGH_FIELDS,decide,resolve,evidence_checks,validate_extraction,metrics


def fixture(**values):
    return {f:{'value':values.get(f,False),'evidence':''} for f in FIELDS}


class Method(unittest.TestCase):
    def test_exact_decision_order(self):
        self.assertEqual(decide(fixture())['priority'],'Low')
        self.assertEqual(decide(fixture(meaningful_current_academic_impact=True))['priority'],'Moderate')
        for field in HIGH_FIELDS:
            self.assertEqual(decide(fixture(**{field:True}))['priority'],'Low')
            self.assertEqual(decide(fixture(**{FIELDS[0]:True,field:True}))['priority'],'High')

    def test_separate_urgent_conjunction(self):
        for imminent in (False,True):
            for blocked in (False,True):
                result=decide(fixture(**{FIELDS[9]:imminent,FIELDS[10]:blocked}))
                self.assertEqual(result['possible_urgent'],imminent and blocked)
                self.assertEqual(result['priority'],'High' if imminent and blocked else 'Low')

    def test_routine_contradiction_is_recorded_and_resolved_without_raw_change(self):
        extraction=fixture(**{FIELDS[0]:True,FIELDS[1]:True})
        before=json.dumps(extraction,sort_keys=True)
        result=resolve(extraction)
        self.assertTrue(result['raw_contradiction'])
        self.assertFalse(result['effective_flags'][FIELDS[0]])
        self.assertEqual(result['priority'],'Low')
        self.assertEqual(json.dumps(extraction,sort_keys=True),before)

    def test_imminent_blockage_derives_high_without_gold_or_raw_repair(self):
        extraction=fixture(**{FIELDS[9]:True,FIELDS[10]:True})
        result=resolve(extraction)
        self.assertEqual(result['priority'],'High')
        self.assertTrue(result['effective_flags'][FIELDS[0]])
        self.assertTrue(result['effective_flags'][FIELDS[8]])
        self.assertFalse(extraction[FIELDS[0]]['value'])
        self.assertFalse(extraction[FIELDS[8]]['value'])

    def test_preregistered_resolution_order(self):
        extraction=fixture(**{FIELDS[0]:True,FIELDS[1]:True,FIELDS[9]:True,FIELDS[10]:True})
        result=resolve(extraction)
        self.assertTrue(result['raw_contradiction'])
        self.assertTrue(result['routine_only_with_imminent_blockage'])
        self.assertEqual(result['priority'],'High')
        self.assertTrue(result['effective_flags'][FIELDS[0]])

    def test_schema_no_class_or_reasoning(self):
        self.assertEqual(set(client.SCHEMA['required']),set(FIELDS))
        with self.assertRaises(ValueError):validate_extraction({**fixture(),'priority':'High'})
        wrong=fixture();wrong[FIELDS[0]]['value']='true'
        with self.assertRaises(ValueError):validate_extraction(wrong)

    def test_grounding_flagged_without_boolean_repair(self):
        extraction=fixture(**{FIELDS[0]:True});extraction[FIELDS[0]]['evidence']='not present'
        self.assertEqual(evidence_checks(extraction,'Mechanical fixture.')[0]['issue'],'true_excerpt_not_verbatim')
        self.assertTrue(extraction[FIELDS[0]]['value'])
        self.assertEqual(decide(extraction)['priority'],'Moderate')

    def test_fresh_text_only_payload_and_discard_reasoning(self):
        response={'model':client.MODEL,'done':True,'done_reason':'stop','prompt_eval_count':20,
            'message':{'content':json.dumps(fixture()),'thinking':'Discard fixture reasoning'}}
        with patch.object(client,'request',return_value=response) as request:
            extraction,meta,issues=client.extract('MECHANICAL_NON_EVALUATION_FIXTURE','Fixed test prompt')
            payload=request.call_args.args[1]
            self.assertEqual(payload['messages'],[{'role':'system','content':'Fixed test prompt'},
                {'role':'user','content':'MECHANICAL_NON_EVALUATION_FIXTURE'}])
            self.assertFalse(payload['think']);self.assertEqual(payload['options']['temperature'],0)
            self.assertEqual(payload['options']['seed'],20261111)
            self.assertNotIn('priority',extraction);self.assertNotIn('thinking',meta)
            self.assertNotIn('thinking',response['message'])

    def test_metrics_hand_count(self):
        m=metrics(['Low','Moderate','High'],['Low','High','High'])
        self.assertEqual(m['correct'],2);self.assertEqual(m['confusion_matrix'],[[1,0,0],[0,0,1],[0,0,1]])
        self.assertAlmostEqual(m['per_class']['High']['precision'],.5)
        self.assertAlmostEqual(m['balanced_accuracy'],2/3)


if __name__=='__main__':unittest.main()
