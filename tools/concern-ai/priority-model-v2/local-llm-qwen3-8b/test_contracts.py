"""Pure schema/payload checks; no concern corpus, inference or network calls."""
import unittest
from unittest.mock import patch
import client


class Contracts(unittest.TestCase):
    def test_all_three_labels_and_separate_boolean(self):
        for label in ('Low','Moderate','High'):
            self.assertEqual(client.validate({'priority':label,'possible_urgent':False,'evidence_summary':'Mechanical schema fixture.'})['priority'],label)
        with self.assertRaises(ValueError):client.validate({'priority':'Urgent','possible_urgent':True,'evidence_summary':'Fixture.'})
        with self.assertRaises(ValueError):client.validate({'priority':'High','possible_urgent':'true','evidence_summary':'Fixture.'})

    def test_extra_output_empty_text_and_wrong_fields_rejected(self):
        with self.assertRaises(ValueError):client.validate({'priority':'Low','possible_urgent':False,'evidence_summary':'Fixture.','reasoning':'Forbidden extra field.'})
        with self.assertRaises(ValueError):client.infer('  ','Fixed technical prompt')

    def test_request_contains_only_fixed_system_and_user_text(self):
        import json
        response={'model':client.MODEL,'done':True,'done_reason':'stop','prompt_eval_count':20,
            'message':{'content':json.dumps({'priority':'Low','possible_urgent':False,'evidence_summary':'Mechanical fixture.'}),
                       'thinking':'Never exported'},'eval_count':20}
        with patch.object(client,'request',return_value=response) as request:
            result,metadata=client.infer('TECHNICAL_TRANSPORT_SENTINEL','Fixed technical system text')
            payload=request.call_args.args[1]
            self.assertEqual(payload['messages'],[{'role':'system','content':'Fixed technical system text'},{'role':'user','content':'TECHNICAL_TRANSPORT_SENTINEL'}])
            self.assertEqual(payload['options']['temperature'],0)
            self.assertIs(payload['think'],True)
            self.assertEqual(payload['options']['seed'],20261111)
            self.assertEqual(payload['options']['num_ctx'],4096)
            self.assertEqual(payload['format']['properties']['priority']['enum'],['Low','Moderate','High'])
            self.assertNotIn('thinking',metadata);self.assertNotIn('thinking',result)


if __name__=='__main__':unittest.main()
