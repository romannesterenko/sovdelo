"""Source installer regressions; no Flutter/PHP or user databases required."""
import contextlib
import hashlib
import importlib.util
import io
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('android_update', ROOT / 'clients/flutter-probe/updates/45/apply.py')
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class InstallerTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.root = Path(self.temp.name) / 'client'
        for part in ['app/lib', 'template/lib', 'updates/45']:
            (self.root / part).mkdir(parents=True, exist_ok=True)
        (self.root / 'app/lib/a.dart').write_text('old source')
        (self.root / 'template/lib/a.dart').write_text('new source')
        (self.root / 'template/lib/b.dart').write_text('new file')
        (self.root / 'app/account.sqlite3').write_bytes(b'account queue must stay')
        data = {'lib/a.dart': {'source': 'template/lib/a.dart', 'previous_sha256': hashlib.sha256(b'old source').hexdigest()},
                'lib/b.dart': {'source': 'template/lib/b.dart', 'previous_sha256': None}}
        (self.root / 'updates/45/files.json').write_text(json.dumps(data))

    def tearDown(self):
        self.temp.cleanup()

    def run_update(self):
        with patch.object(module.Path, 'home', return_value=Path(self.temp.name) / 'home'), contextlib.redirect_stdout(io.StringIO()):
            module.apply(self.root)

    def test_update_is_idempotent_and_keeps_account_database(self):
        self.run_update()
        self.run_update()
        self.assertEqual((self.root / 'app/lib/a.dart').read_text(), 'new source')
        self.assertEqual((self.root / 'app/account.sqlite3').read_bytes(), b'account queue must stay')
        copies = list((Path(self.temp.name) / 'home/Backups/sovdelo-client-source').glob('before-45-*'))
        self.assertEqual(len(copies), 1)
        self.assertEqual((copies[0] / 'lib/a.dart').read_text(), 'old source')

    def test_manual_edit_stops_all_mutations(self):
        (self.root / 'app/lib/b.dart').write_text('manual change')
        with self.assertRaises(SystemExit):
            self.run_update()
        self.assertEqual((self.root / 'app/lib/a.dart').read_text(), 'old source')
        self.assertEqual((self.root / 'app/lib/b.dart').read_text(), 'manual change')

    def test_missing_expected_file_stops_update(self):
        (self.root / 'app/lib/a.dart').unlink()
        with self.assertRaises(SystemExit):
            self.run_update()
        self.assertFalse((self.root / 'app/lib/b.dart').exists())

    def test_parent_paths_are_rejected(self):
        with self.assertRaises(SystemExit):
            module.safe(self.root, '../outside')


if __name__ == '__main__':
    unittest.main()
