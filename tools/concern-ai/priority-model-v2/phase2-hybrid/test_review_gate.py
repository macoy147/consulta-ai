"""In-memory synthetic review contracts only; no model/application/DB calls."""
import unittest
from review_gate import assess


class HumanGate(unittest.TestCase):
    def setUp(self):
        self.expected = {'example_id': 'FIXTURE', 'language_style': 'english',
                         'concern_text': 'Synthetic review contract fixture.',
                         'source_group_id': 'FIXTURE-GROUP'}
        self.row = dict(A='FIXTURE', B='english', C=self.expected['concern_text'],
                        D='Low', E='No', F='Approved', G='Fixture human',
                        H='2026-11-12', I='Explicit fictional fixture rationale.',
                        J='Confirmed', M='FIXTURE-GROUP')

    def test_no_approval_or_label_fallback(self):
        for field in ('D', 'E', 'F', 'G', 'H', 'I', 'J'):
            incomplete = {**self.row, field: ''}
            self.assertTrue(assess(incomplete, self.expected), field)
        self.assertTrue(assess({**self.row, 'D': 'Urgent'}, self.expected))
        self.assertTrue(assess({**self.row, 'F': 'Pending'}, self.expected))

    def test_complete_review_and_source_integrity(self):
        self.assertFalse(assess(self.row, self.expected))
        self.assertTrue(assess({**self.row, 'C': 'Changed source'}, self.expected))
        self.assertTrue(assess({**self.row, 'H': '2026-99-99'}, self.expected))


if __name__ == '__main__':
    unittest.main()
