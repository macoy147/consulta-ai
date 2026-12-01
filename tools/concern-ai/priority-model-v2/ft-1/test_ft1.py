"""Small synthetic mechanics fixtures; no human research labels or final inference."""
import ast
import itertools
import json
import math
from pathlib import Path
import random
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch
import xml.etree.ElementTree as ET
import zipfile

import core
import data
import train


def record(identity, text, role='train', urgency='1', priority='low'):
    return {'example_id':identity,'concern_text':text,'role':role,'priority':priority,
            'original_urgency_value':urgency,'source_record_ref':identity.split(':')[-1],
            'text_sha256':core.text_sha(text)}


class Contracts(unittest.TestCase):
    def test_label_contract_no_urgent(self):
        self.assertEqual(core.LABELS,{'low':0,'moderate':1,'high':2})
        with self.assertRaises(core.ContractError):core.metrics([0],['Urgent'])
        with self.assertRaises(core.ContractError):core.input_text({'concern_text':'  '})

    def test_accuracy_does_not_imply_all_recalls(self):
        truth=[0]*30+[1]*30+[2]*30
        out=core.metrics(truth,[0]*30+[1]*30+[2]*21+[0]*9)
        self.assertTrue(out['criteria']['A_accuracy'])
        self.assertFalse(out['criteria']['B_class_recall']['High'])
        self.assertFalse(out['criteria']['B_overall'])
        self.assertAlmostEqual(out['accuracy'],out['balanced_accuracy'])

    def test_27_of_30_boundary(self):
        truth=[0]*30+[1]*30+[2]*30
        p=[0]*27+[1]*3+[1]*27+[2]*3+[2]*27+[0]*3
        self.assertTrue(core.metrics(truth,p)['criteria']['B_overall'])

    def test_absent_class_cannot_pass(self):
        self.assertFalse(core.metrics([0,1],[0,1])['criteria']['B_class_recall']['High'])

    def test_weights_normalization_and_ratios(self):
        counts={'low':90,'moderate':9,'high':1};w=core.weights_from_counts(counts)
        self.assertAlmostEqual(sum(n*x for n,x in zip(counts.values(),w))/100,1)
        self.assertAlmostEqual(w[2]/w[0],math.sqrt(90))
        with self.assertRaises(core.ContractError):core.weights_from_counts({'low':10})

    def test_fixed_four_epoch_settings(self):
        self.assertEqual(core.SETTINGS['epochs'],4)
        self.assertEqual(core.SETTINGS['batch_size']*core.SETTINGS['gradient_accumulation'],16)
        self.assertEqual(core.SETTINGS['max_length'],256)
        self.assertFalse(core.SETTINGS['final_evaluation_enabled'])

    def test_original_exact_and_normalized_grouping(self):
        rows=[record('train:1','  A fictional mechanical fixture.  '),record('train:2','a fictional mechanical fixture.')]
        groups,_,_=data.related_groups(rows)
        self.assertEqual(len(groups),1)
        self.assertEqual(rows[0]['concern_text'],'  A fictional mechanical fixture.  ')

    def test_conflicting_group_quarantines_all(self):
        rows=[record('train:1','Fixture text.'),record('train:2','Fixture text.',urgency='2')]
        t,v,a=data.canonical_views(rows,[])
        self.assertEqual(t,[]);self.assertEqual(len(a['excluded_records']),2)

    def test_consistent_duplicate_is_one_canonical(self):
        rows=[record('train:10','Fixture text.',urgency='1.0'),record('train:2','Fixture text.')]
        t,_,_=data.canonical_views(rows,[])
        self.assertEqual(len(t),1);self.assertEqual(t[0]['example_id'],'train:2')

    def test_validation_protects_training(self):
        rows=[record('train:1','Shared fixture.'),record('validation:2','Shared fixture.','validation')]
        t,v,a=data.canonical_views(rows,[])
        self.assertEqual(len(t),0);self.assertEqual(len(v),1)

    def test_test_and_upenn_never_enter_training(self):
        for role in ('test','upenn'):
            with self.subTest(role=role):
                t,v,_=data.canonical_views([record('train:1','Shared fixture.'),record(role+':2','Shared fixture.',role)],[])
                self.assertEqual(t,[]);self.assertEqual(v,[])

    def test_pilot_text_protection_ignores_unfinished_labels(self):
        pilot=[{'example_id':'pilot:1','concern_text':'Protected mechanical fixture.','human_priority':'UNFINISHED'}]
        t,_,_=data.canonical_views([record('train:1','Protected mechanical fixture.')],pilot)
        self.assertEqual(t,[])

    def test_near_prefix_join_matches_exhaustive(self):
        rng=random.Random(19)
        values=[''.join(rng.choice('abcdefghijklmno ') for _ in range(110)) for _ in range(20)]
        values += [text[:80]+'XX'+text[82:] for text in values[:10]]
        rows=[record(f'train:{i}',text) for i,text in enumerate(values)]
        groups,pairs,_=data.related_groups(rows)
        joined={tuple(sorted((p['left'],p['right']))) for p in pairs}
        expected={tuple(sorted((rows[a]['example_id'],rows[b]['example_id']))) for a,b in itertools.combinations(range(len(rows)),2)
                  if data.jaccard(data.grams(values[a]),data.grams(values[b]))>=.85}
        self.assertEqual(joined,expected)

    def test_transitive_related_groups(self):
        text='Mechanical fixture text with deliberately repeated neutral content. '*5
        rows=[record('train:1',text),record('train:2',text+'one'),record('train:3',text+'two')]
        self.assertEqual(len(data.related_groups(rows)[0]),1)

    def test_reproducible_views_and_no_group_crossing(self):
        rows=[record('train:1','Fixture alpha.'),record('train:2','Fixture beta.'),record('validation:3','Fixture gamma.','validation')]
        a=data.canonical_views(rows,[]);b=data.canonical_views(rows,[])
        self.assertEqual(a,b)
        self.assertFalse({r['leakage_group_id'] for r in a[0]} & {r['leakage_group_id'] for r in a[1]})

    def test_selection_uses_moderate_before_balanced_accuracy(self):
        def candidate(name,moderate,balanced,epoch=1):
            local=core.metrics([0,1,2],[0,1,2]);local['macro_f1']=.5
            local['per_class']['High']['recall']=.6;local['per_class']['Moderate']['recall']=moderate
            local['balanced_accuracy']=balanced
            return {'variant':name,'epoch':epoch,'local_development':local,'stanford_validation':{'macro_f1':.7}}
        a=candidate('A',.7,.8);b=candidate('B',.8,.7)
        self.assertEqual(core.choose_candidate([a,b])['variant'],'B')
        self.assertEqual(core.choose_candidate([candidate('B',.8,.7),candidate('A',.8,.7)])['variant'],'A')
        self.assertEqual(core.choose_candidate([candidate('A',.8,.7,2),candidate('A',.8,.7,1)])['epoch'],1)

    def test_unverified_C_refused_before_any_model_or_source_load(self):
        with patch('core.annotation_texts',return_value=[{'example_id':'C1','concern_text':'mechanics','rubric_version':'v2.1','human_priority':'high'}]):
            with self.assertRaises(core.ContractError):data.accepted_synthetic(Path('unused.csv'),{},[])

    def test_C_complete_mechanics_fixture_accepted_and_protected_parent_refused(self):
        # Hypothetical attestations exercise validation only; no file/corpus/human claim is created.
        fixtures=[]
        for i,(label,text) in enumerate(zip(core.LABELS,('alpha fixture','beta fixture','gamma fixture'))):
            fixtures.append({'example_id':f'unit-C-{i}','concern_text':text,'rubric_version':'v2.1',
                'human_priority':label,'provenance_id':'unit','source_group_id':f'unit-group-{i}',
                'generation_method':'unit fixture','generator_identity':'unit','generation_method_detail':'mechanics only',
                'human_verifier_alias':'unit','rationale':'hypothetical mechanics fixture','language_style':'english',
                'human_verified':True,'not_derived_from_evaluation':True,'evaluation_exclusion_reviewed':True})
        with patch('core.annotation_texts',return_value=fixtures),patch('core.verify_reference',return_value={}),\
             patch('data.prepared_source_rows',return_value=([],{})),patch('core.read_records',return_value=[]):
            accepted=data.accepted_synthetic(Path('unused.csv'),{'train_artifact':'unused'},[])
            self.assertEqual(core.distribution(accepted),{'low':1,'moderate':1,'high':1})
            fixtures[0]['parent_example_id']='protected-unit'
            with self.assertRaises(core.ContractError):
                data.accepted_synthetic(Path('unused.csv'),{'train_artifact':'unused'},
                    [{'example_id':'protected-unit','concern_text':'unrelated protected fixture'}])

    def test_C_numeric_truth_flag_is_not_human_verification(self):
        fixture={'example_id':'unit','concern_text':'unit','rubric_version':'v2.1','human_priority':'low',
            **{key:'unit' for key in ('provenance_id','source_group_id','generation_method','generator_identity',
                                     'generation_method_detail','human_verifier_alias','rationale','language_style')},
            'human_verified':1}
        with patch('core.annotation_texts',return_value=[fixture]):
            with self.assertRaises(core.ContractError):data.accepted_synthetic(Path('unused.csv'),{},[])

    def test_unfinished_local_disagreement_is_not_automatic_gold(self):
        # Public API always requires reviewed input; there is no auto-label function.
        tree=ast.parse((core.HERE/'train.py').read_text())
        names={n.name for n in ast.walk(tree) if isinstance(n,ast.FunctionDef)}
        self.assertNotIn('auto_label',names);self.assertNotIn('final_evaluate',names)
        self.assertIn('freeze_development',names)

    def test_artifact_tampering_refused(self):
        root=core.ROOT/'unit-fixtures';root.mkdir(parents=True,exist_ok=True)
        with tempfile.TemporaryDirectory(dir=root) as td:
            p=Path(td)/'artifact';p.write_text('fixture')
            manifest={'artifacts':{'artifact':core.sha_file(p)}}
            core.verify_artifacts(manifest,Path(td));p.write_text('changed')
            with self.assertRaises(core.ContractError):core.verify_artifacts(manifest,Path(td))

    def test_offline_guard_refuses_network_database_and_v1_mutation(self):
        script="import core,sys;core.offline_guard();n=0\n"
        script+="for event,args in [('socket.connect',()),('sqlite3.connect',(':memory:',)),('open',(str(core.WORKSPACE/'tools/concern-ai/priority-experiment/never-create.tmp'),'w',1))]:\n"
        script+=" try:sys.audit(event,*args)\n except RuntimeError:n+=1\n"
        script+="assert n==3;print('3 refused')"
        result=subprocess.run([sys.executable,'-B','-c',script],cwd=core.HERE,capture_output=True,text=True)
        self.assertEqual(result.returncode,0,result.stderr);self.assertIn('3 refused',result.stdout)

    def test_no_application_or_training_data_test_dependency(self):
        for filename in ('core.py','data.py','train.py'):
            tree=ast.parse((core.HERE/filename).read_text())
            imports=[n.module or '' for n in ast.walk(tree) if isinstance(n,ast.ImportFrom)]
            imports += [a.name for n in ast.walk(tree) if isinstance(n,ast.Import) for a in n.names]
            self.assertFalse(any(name.startswith(('sqlite3','mysql','pymysql','worker','model_spec','audit')) for name in imports))


if __name__=='__main__':unittest.main()
