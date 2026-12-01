"""Synthetic harness checks only, with no live model or real cohort labels."""
import json
import unittest
from unittest.mock import patch

from intake import check_counts
import method


class Harness(unittest.TestCase):
    def test_input_schema_excludes_labels_and_metadata(self):
        values=[{'Candidate ID':f'FIXTURE-{i}','Student Concern':'Synthetic input-shape fixture.'} for i in range(90)]
        self.assertIs(method.verify_input(values),values)
        with self.assertRaises(ValueError):method.verify_input([{**r,'Final Adjudicated Priority':'Low'} for r in values])
        with self.assertRaises(ValueError):method.verify_input(values[:89])

    def test_count_gate_has_no_silent_repair(self):
        priorities=['Low']*39+['Moderate']*21+['High']*30
        data=[{'Candidate ID':str(i),'Student Concern':'Mechanical fixture.',
               'Final Adjudicated Priority':p,'Final Possible Urgent':'Yes' if i<7 else 'No'} for i,p in enumerate(priorities)]
        self.assertFalse(check_counts(data)[0])
        self.assertTrue(check_counts(data[:89])[0])
        bad=[dict(r) for r in data];bad[0]['Final Adjudicated Priority']='High'
        self.assertTrue(check_counts(bad)[0]);self.assertEqual(bad[0]['Final Adjudicated Priority'],'High')

    def test_actual_function_reuse(self):
        self.assertIs(method.extract,method.frozen_client.extract)
        self.assertIs(method.decide,method.frozen_decision.decide)
        self.assertIs(method.resolve,method.frozen_decision.resolve)
        self.assertEqual(method.CONFIG['options'],{'temperature':0,'seed':20261111,'num_ctx':4096,'num_predict':2048,'num_thread':6})

    def test_only_concern_reaches_frozen_model_payload(self):
        value={f:{'value':False,'evidence':''} for f in method.FIELDS}
        reply={'model':method.MODEL,'done':True,'done_reason':'stop','prompt_eval_count':20,
               'message':{'content':json.dumps(value),'thinking':'Discard fixture field'}}
        with patch.object(method.frozen_client,'request',return_value=reply) as request:
            actual,metadata,issues=method.extract('MECHANICAL_TRANSPORT_FIXTURE','Fixed fixture system prompt')
            payload=request.call_args.args[1]
            self.assertEqual(payload['messages'],[{'role':'system','content':'Fixed fixture system prompt'},
                {'role':'user','content':'MECHANICAL_TRANSPORT_FIXTURE'}])
            self.assertFalse(payload['think']);self.assertNotIn('priority',actual)
            self.assertNotIn('thinking',metadata)


if __name__=='__main__':unittest.main()
