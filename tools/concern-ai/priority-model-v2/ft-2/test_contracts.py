"""In-memory mechanics and saved forensic evidence; no evaluation inference."""
import unittest
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent
sys.path.insert(0,str(HERE))
import experiment
core=experiment.core
ROOT=experiment.ROOT


class Contracts(unittest.TestCase):
    def test_labels_and_argmax(self):
        self.assertEqual(core.LABELS,{'low':0,'moderate':1,'high':2})
        scores=[[3.,1.,0.],[0.,3.,1.],[0.,1.,3.]]
        self.assertEqual([core.NAMES[max(range(3),key=lambda i:r[i])] for r in scores],['Low','Moderate','High'])

    def test_exact_checkpoint_loading_forensic(self):
        result=core.json_read(ROOT/'forensic/loading-audit.json')
        self.assertEqual(result['historical_exact_saved_tensors'],52)
        self.assertEqual(result['clean_exact_saved_tensors'],52)
        self.assertEqual(result['max_sentinel_logit_difference_between_loaders'],0.)

    def test_wrong_field_sentinel_and_mapping_evidence(self):
        result=core.json_read(ROOT/'forensic/mapping-audit.json')
        self.assertTrue(result['wrong_field_sentinel_passed'])
        self.assertFalse(result['implementation_or_label_mapping_bug_found'])
        self.assertTrue(result['tokenizer_received_exact_original_concern_text'])

    def test_frozen_lower_rate_and_candidate_count(self):
        p,_=experiment.plan()
        self.assertLess(p['learning_rate'],2e-4)
        self.assertEqual(set(p['variants']),{'D','E'})
        self.assertEqual(p['epochs'],3)
        self.assertEqual(p['starting_adapter_sha256'],'4902f4ec10bf3366b20c8d33db8b222a5d71d5068bc06d4ffc3335b3dc22864a')

    def test_sampling_reproducible_and_local_emphasis(self):
        rows=[{'label_id':c,'ft2_source':s} for c in range(3) for s in ('public','local')]
        a=experiment.draw_indices(rows,'E',20261111,400)
        self.assertEqual(a,experiment.draw_indices(rows,'E',20261111,400))
        self.assertEqual(len(a),6400)
        fraction=sum(rows[i]['ft2_source']=='local' for i in a)/len(a)
        self.assertLess(abs(fraction-.75),.03)
        self.assertEqual({rows[i]['label_id'] for i in a},{0,1,2})

    def test_training_is_original_public_plus_accepted_local_only(self):
        public=core.read_records(ROOT/'reviewed-training/public.rubric-proposed.jsonl')
        local=core.read_records(ROOT/'reviewed-training/local90.accepted.jsonl')
        self.assertEqual(len(public),79);self.assertEqual(len(local),90)
        self.assertTrue(all(r['role']=='train' and r['example_id'].startswith('train:') for r in public))
        self.assertTrue(all(r['proposed_label_human_verified'] is False for r in public))
        self.assertEqual(len({r['source_group_id'] for r in local}),90)
        self.assertEqual(core.sha_file(ROOT/'reviewed-training/local90.accepted.jsonl'),'9b05b037498bddfe181b031ddf09beab5a597de6c8dae63cfe1032d50eda810e')


if __name__=='__main__':unittest.main(verbosity=2)
