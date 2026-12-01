import hashlib
import json
from pathlib import Path
import unittest
import subprocess
import sys
from unittest.mock import patch
from runtime import SOURCE, REFERENCE, PriorityRuntime, PriorityUnavailable, classify_priority, private_address


class RuntimeTests(unittest.TestCase):
    def test_imports_are_actual_frozen_functions_and_hashes_match(self):
        runtime = PriorityRuntime()
        self.assertEqual(runtime.client.extract.__code__.co_filename, str(SOURCE/'client.py'))
        self.assertEqual(runtime.decision.decide.__code__.co_filename, str(SOURCE/'decision.py'))
        for name,digest in REFERENCE['files'].items():
            self.assertEqual(hashlib.sha256((SOURCE/name).read_bytes()).hexdigest(),digest)

    def test_frozen_payload_and_three_class_output(self):
        runtime=PriorityRuntime();captured=[]
        raw={f:{'value':False,'evidence':''} for f in runtime.decision.FIELDS}
        def transport(endpoint,payload=None,timeout=600):
            captured.append((endpoint,payload))
            if endpoint=='tags':return {'models':[{'name':REFERENCE['model'],'digest':REFERENCE['model_digest'],'details':{'quantization_level':'Q4_K_M'}}]}
            if endpoint=='version':return {'version':'0.40.16'}
            if endpoint=='show':return {}
            return {'model':REFERENCE['model'],'done':True,'done_reason':'stop','message':{'content':json.dumps(raw)},'prompt_eval_count':250,'eval_count':150}
        runtime.client.request=transport
        with patch.object(runtime,'transport',side_effect=transport):result=runtime.classify('A fictional routine planning question.')
        payload=next(p for e,p in captured if e=='chat')
        self.assertEqual(payload['messages'][1],{'role':'user','content':'A fictional routine planning question.'})
        self.assertEqual(payload['options'],{'temperature':0,'seed':20261111,'num_ctx':4096,'num_predict':2048,'num_thread':6})
        self.assertFalse(payload['think']);self.assertEqual(len(payload['messages']),2)
        self.assertEqual(result['priority'],'Low');self.assertFalse(result['possible_urgent'])
        self.assertEqual(set(result['raw_evidence']),set(runtime.decision.FIELDS))
        self.assertEqual(runtime.decision.CLASSES,('Low','Moderate','High'))

    def test_empty_or_invalid_input_is_not_low(self):
        for text in ('','   ','x'*5001,None,'a\x00b'):
            result=classify_priority(text)
            self.assertEqual(result['status'],'unavailable');self.assertIsNone(result['priority'])

    def test_unavailable_service_has_no_fabricated_prediction(self):
        with self.assertLogs('consulta.priority',level='WARNING') as logged:
            with patch.object(PriorityRuntime,'transport',side_effect=ConnectionError('private detail')):
                result=classify_priority('A fictional unavailable-service concern.')
        self.assertEqual(result['status'],'unavailable');self.assertIsNone(result['priority'])
        self.assertIsNone(result['possible_urgent']);self.assertNotIn('private detail',json.dumps(result))
        self.assertNotIn('private detail',' '.join(logged.output));self.assertNotIn('fictional unavailable-service concern',' '.join(logged.output))

    def test_worker_protocol_rejects_labels_and_has_no_database_or_application_import(self):
        worker=Path(__file__).with_name('worker.py')
        result=subprocess.run([sys.executable,'-B',str(worker)],input=json.dumps({'concern_text':'A fictional input.','expected_priority':'High'}),text=True,capture_output=True,check=False)
        self.assertEqual(result.returncode,2);payload=json.loads(result.stdout)
        self.assertEqual(payload['status'],'unavailable');self.assertIsNone(payload['priority'])
        source=worker.read_text()+Path(__file__).with_name('runtime.py').read_text()
        for dependency in ('import sqlite3','import pymysql','import sqlalchemy','laravel'):
            self.assertNotIn(dependency,source.lower())

    def test_wrong_model_or_endpoint_and_public_network_are_rejected(self):
        for url in ('https://example.com/path','https://user:secret@127.0.0.1','file:///tmp/model'):
            with self.assertRaises(PriorityUnavailable):PriorityRuntime(url=url)
        with self.assertRaises(PriorityUnavailable):PriorityRuntime(model='different-model')
        self.assertTrue(private_address('127.0.0.1'));self.assertTrue(private_address('10.1.1.2'))
        for address in ('8.8.8.8','169.254.169.254','0.0.0.0','224.0.0.1'):self.assertFalse(private_address(address))
        runtime=PriorityRuntime(url='http://8.8.8.8:11438')
        with patch('runtime.urllib.request.build_opener') as opener:
            with self.assertRaises(PriorityUnavailable):runtime.transport('tags')
            opener.assert_not_called()


if __name__=='__main__':unittest.main()
