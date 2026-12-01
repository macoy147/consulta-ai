"""Mechanical, in-memory E50 contracts; no evaluation records or models."""
import unittest
import experiment as e


class Contracts(unittest.TestCase):
    def test_exact_column_average(self):
        self.assertEqual(e.average_logits([[2.,4.,6.]],[[4.,2.,0.]]),[[3.,3.,3.]])
        self.assertEqual(e.decisions([[3.,3.,3.]]),[0])

    def test_raw_logits_not_probability_or_hard_vote(self):
        self.assertEqual(e.average_logits([[10.,9.,0.]],[[0.,2.,1.9]]),[[5.,5.5,.95]])
        self.assertEqual(e.decisions(e.average_logits([[10.,9.,0.]],[[0.,2.,1.9]])),[1])

    def test_schema_rejection(self):
        for a,b in (([],[]),([[1.,2.]],[[1.,2.,3.]]),([[1.,2.,float('nan')]],[[1.,2.,3.]])):
            with self.assertRaises(ValueError):e.average_logits(a,b)

    def test_concern_text_only_and_no_urgent(self):
        self.assertEqual(e.model_texts([{'concern_text':'SENTINEL','notes':'WRONG','human_priority':'high'}]),['SENTINEL'])
        with self.assertRaises(ValueError):e.model_texts([{'concern_text':' '}])
        self.assertEqual(e.core.NAMES,('Low','Moderate','High'))

    def test_selection_single_wins_tie_and_macro_first(self):
        m={'macro_f1':.5,'per_class':{'High':{'recall':.2},'Moderate':{'recall':.9}},'balanced_accuracy':.6}
        self.assertGreater(e.selection_key('D3',m),e.selection_key('E50',m))
        higher=dict(m,macro_f1=.50000000001)
        self.assertGreater(e.selection_key('E50',higher),e.selection_key('D3',m))


if __name__=='__main__':unittest.main(verbosity=2)
