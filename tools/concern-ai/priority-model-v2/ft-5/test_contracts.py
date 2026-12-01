"""Pure isolated protocol checks: no models, application, database or network."""
import unittest
from protocol import APPROVED,HOLD,EXCLUDED,draw_indices,choose_champion


class ProtocolTests(unittest.TestCase):
    def test_authorized_rosters_partition_all_48(self):
        self.assertEqual((len(APPROVED),len(HOLD),len(EXCLUDED)),(29,9,10))
        self.assertEqual(len(set(APPROVED)|set(HOLD)|set(EXCLUDED)),48)

    def test_reproducible_source_class_sampling_and_missing_source_fallback(self):
        rows=[{'label_id':c,'ft5_source':s} for c in range(3) for s in ('rehearsal','new_approved')]
        a=draw_indices(rows,[1/3]*3)
        self.assertEqual(len(a),960)
        self.assertEqual(a,draw_indices(rows,[1/3]*3))
        self.assertTrue(set(a).issubset(range(6)))
        # A class lacking new material must draw existing rehearsal, never invent rows.
        without_high_new=rows[:-1]
        self.assertTrue(set(draw_indices(without_high_new,[.25,.3,.45])).issubset(range(5)))
        for label in range(3):
            selected=[rows[i] for i in a if rows[i]['label_id']==label]
            share=sum(r['ft5_source']=='new_approved' for r in selected)/len(selected)
            self.assertGreater(share,.15);self.assertLess(share,.45)

    def test_accuracy_gate_overrides_better_macro_f1(self):
        def m(acc,f1,high=.4,balanced=.5):return {'accuracy':acc,'macro_f1':f1,'per_class':{'High':{'recall':high}},'balanced_accuracy':balanced}
        values={'D3':m(32/60,.54),'FT5-A':m(32/60,.90),'FT5-B':m(31/60,.95)}
        self.assertEqual(choose_champion(values),'D3')
        values['FT5-B']=m(33/60,.4)
        self.assertEqual(choose_champion(values),'FT5-B')

    def test_selection_ties_follow_frozen_order(self):
        def m(acc,f1,high):return {'accuracy':acc,'macro_f1':f1,'per_class':{'High':{'recall':high}},'balanced_accuracy':.6}
        values={'D3':m(.5,.5,.3),'FT5-A':m(.6,.6,.3),'FT5-B':m(.6,.6,.4)}
        self.assertEqual(choose_champion(values),'FT5-B')
        values['FT5-A']=values['FT5-B'].copy()
        self.assertEqual(choose_champion(values),'FT5-A')


if __name__=='__main__':unittest.main()
