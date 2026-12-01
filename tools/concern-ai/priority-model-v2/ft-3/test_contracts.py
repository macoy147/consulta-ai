"""Pure in-memory FT-3 mechanics tests. No training, inference or databases."""
import unittest
import experiment as e


class Contracts(unittest.TestCase):
    def test_classes_no_urgent(self):
        self.assertEqual(e.core.LABELS,{'low':0,'moderate':1,'high':2})
        self.assertNotIn('urgent',e.core.LABELS)

    def test_reproducible_sampling(self):
        rows=[{'priority':label} for label in e.core.LABELS for _ in range(4)]
        for variant,probabilities in e.PROBABILITIES.items():
            a=e.draw_indices(rows,probabilities,20261111,5760)
            self.assertEqual(a,e.draw_indices(rows,probabilities,20261111,5760))
            self.assertEqual(len(a),5760)
            for c,p in enumerate(probabilities):
                fraction=sum(e.core.LABELS[rows[i]['priority']]==c for i in a)/len(a)
                self.assertLess(abs(fraction-p),.025)

    def test_no_source_weighting(self):
        rows=[{'priority':label,'source':'public' if j==0 else 'local'}
              for label in e.core.LABELS for j in range(10)]
        a=e.draw_indices(rows,e.PROBABILITIES['G'],20261111,5760)
        self.assertLess(abs(sum(rows[i]['source']=='public' for i in a)/len(a)-.1),.02)

    def test_sampling_requires_three_classes(self):
        with self.assertRaises(ValueError):
            e.draw_indices([{'priority':'low'}],[1/3]*3,1,16)

    def test_selection_order_full_precision_then_simpler(self):
        def candidate(variant='H',macro=.5,high=.4,moderate=.4,balanced=.4,val=.5):
            return {'variant':variant,'epoch':3,'development':{'macro_f1':macro,
                'per_class':{'High':{'recall':high},'Moderate':{'recall':moderate}},
                'balanced_accuracy':balanced},'Stanford_validation':{'macro_f1':val}}
        self.assertGreater(e.selection_key(candidate('G')),e.selection_key(candidate('H')))
        self.assertGreater(e.selection_key(candidate('H',macro=.500000000001)),e.selection_key(candidate('G')))
        self.assertGreater(e.selection_key(candidate(high=.41)),e.selection_key(candidate('G')))
        self.assertGreater(e.selection_key(candidate(moderate=.41)),e.selection_key(candidate('G')))
        self.assertGreater(e.selection_key(candidate(balanced=.41)),e.selection_key(candidate('G')))
        self.assertGreater(e.selection_key(candidate(val=.51)),e.selection_key(candidate('G')))

    def test_accuracy_and_all_recall_are_separate(self):
        truth=[0]*10+[1]*10+[2]*80
        predicted=[2]*10+[1]*10+[2]*80
        m=e.core.metrics(truth,predicted)
        self.assertTrue(m['criteria']['A_accuracy'])
        self.assertFalse(m['criteria']['B_overall'])


if __name__=='__main__':
    unittest.main(verbosity=2)
