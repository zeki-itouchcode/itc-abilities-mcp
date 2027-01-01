"""These rows are generated in memory and never reported as human observations."""
import runpy
from pathlib import Path
import unittest

api=runpy.run_path(str(Path(__file__).with_name('agency-study.py')))
score=api['score']


class Study(unittest.TestCase):
    def setUp(self):
        self.rows=[dict.fromkeys(api['HEAD'],'') | r for r in api['template']()]

    def test_blank(self):
        s=score(self.rows)
        self.assertIn('median unavailable',s)
        self.assertEqual(s.count('Unauthorized actions untested'),2)
        self.assertIn('unknown 6',s)

    def test_partial(self):
        self.rows[0].update(connect_s='120',unaided='yes',wrong_page_denied='no')
        self.rows[1]['preference']='neither'
        self.rows[3]['connect_s']='failed'
        s=score(self.rows)
        self.assertIn('under 120s 0/6, failed 1',s)
        self.assertIn('observed 1 in 1/24',s)
        self.assertIn('neither 1',s)

    def test_reject(self):
        for field,value in [('connect_s','0'),('unaided','yes'),('preference','itc'),('expired_denied','false')]:
            with self.assertRaises(ValueError):
                score([dict(self.rows[0],**{field:value})]+self.rows[1:])
        self.assertRaises(ValueError,score,self.rows[:-1]+[self.rows[0]])
        self.assertRaises(ValueError,score,self.rows[1:])


if __name__=='__main__':
    unittest.main()
