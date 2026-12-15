"""Offline catalog lifecycle. No WordPress install or public submission."""
from pathlib import Path
import tempfile
import sys
import unittest
from unittest.mock import patch

import polib

sys.path.insert(0, str(Path(__file__).resolve().parents[1]/'build'))
import i18n


class TranslationTest(unittest.TestCase):
    def test_lifecycle(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            (root/'itc-abilities-mcp.php').write_text('fixture')
            (root/'uninstall.php').touch()
            with patch.multiple(i18n, ROOT=root, REVIEWED=root/'reviewed',
                                LANG=root/'languages', LOCK=root/'lock.json'):
                self.exercise(root)

    def exercise(self, root):
        source = polib.POFile()
        source.metadata = {'Project-Id-Version':'Test 1', 'Language':'nb_NO',
                           'Plural-Forms':'nplurals=2; plural=n != 1;',
                           'Content-Type':'text/plain; charset=UTF-8'}
        source.extend([polib.POEntry(msgid='Save %s', msgstr='Lagre %s'),
                       polib.POEntry(msgid='Open', msgstr='Åpne')])
        name = 'itc-abilities-mcp-nb_NO.po'
        path = root/('reviewed-'+name)
        draft = polib.POFile()
        draft.metadata = source.metadata
        for e in source:
            draft[:] = [e]
            draft.save(str(path))
            i18n.import_review(source, path, 'Fixture')
        i18n.compile_reviewed(source)
        self.assertEqual(len(i18n.read(i18n.REVIEWED/name)[0]), 2)
        self.assertEqual(len(i18n.verified()), 1)
        source.save(str(root/name))
        source[0].msgid = 'Publish %s'
        i18n.refresh(source, root/name, root/'draft')
        updated = i18n.read(root/'draft'/name)[0]
        self.assertEqual(updated[0].msgstr, '')
        self.assertIn('fuzzy', updated[0].flags)
        self.assertEqual(updated[1].msgstr, 'Åpne')
        with self.assertRaises(ValueError):
            i18n.compile_reviewed(source)
        next(i18n.LANG.glob('*.mo')).write_bytes(b'changed')
        with self.assertRaises(ValueError):
            i18n.verified()

    def test_reject(self):
        for entry in [polib.POEntry(msgid='Save %s',msgstr='Lagre'),
                      polib.POEntry(msgid='Read',msgstr='Les',flags=['fuzzy']),
                      polib.POEntry(msgid='Read',msgstr='<b>Les</b>'),
                      polib.POEntry(msgid='Item',msgid_plural='Items',msgstr_plural={0:'En'})]:
            with self.assertRaises(ValueError):
                i18n.validate(entry,2)


if __name__ == '__main__':
    unittest.main()
