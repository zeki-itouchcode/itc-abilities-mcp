"""Offline release, archive, policy and failed-verification cases. No WordPress execution."""
import importlib.util
import io
import hashlib
import json
from pathlib import Path
import re
import shutil
import sys
import stat
import subprocess
import tempfile
import unittest
from unittest.mock import patch
import zipfile

spec = importlib.util.spec_from_file_location('watch', Path(__file__).with_name('monitor-adapter.py'))
watch = importlib.util.module_from_spec(spec)
spec.loader.exec_module(watch)
OLD = json.loads((watch.ROOT / watch.LOCK).read_text())['mcp-adapter']
NEW = '0.7.' + str(int(OLD.split('.')[-1]) + 1)


def pack(files):
    stream = io.BytesIO()
    with zipfile.ZipFile(stream, 'w') as archive:
        for path, data in files.items():
            archive.writestr('mcp-adapter/' + path, data)
    return stream.getvalue()


def fixtures(version):
    command = ['php', '-n', 'tests/check-adapter.php', '--files']
    paths = json.loads(subprocess.check_output(command, cwd=watch.ROOT))
    files = {'includes/' + name + '.php': b'<?php // fixture' for name in paths}
    files.update({
        'mcp-adapter.php': f'<?php\n/**\n * Version:           {version}\n */\n'.encode(),
        'includes/Core/McpAdapter.php': f"public const VERSION = '{version}';".encode(),
        'vendor/composer/installed.php': f"'pretty_version' => 'v{version}', 'version' => '{version}.0',".encode(),
        'vendor/composer/jetpack_autoload_classmap.php': f"'version' => '{version}.0',".encode(),
        'readme.txt': version.encode()
    })
    return files


def advisory():
    return {
        'ghsa_id': 'GHSA-7x77-5r4r-q4rf', 'state': 'published', 'withdrawn_at': None,
        'updated_at': '2026-10-23T19:20:50Z',
        'vulnerabilities': [
            {'package': {'ecosystem': ecosystem, 'name': name},
             'vulnerable_version_range': versions, 'patched_versions': '0.5.0'}
            for ecosystem, name, versions in (
                ('wordpress', 'mcp-adapter', '<=0.4.1'), ('composer', 'wordpress/mcp-adapter', '>= 0.3.0, <= 0.4.1')
            )
        ]
    }


def info(version):
    return {'version': version, 'slug': 'mcp-adapter', 'download_link': watch.DOWNLOAD.format(version)}


def github(version):
    return {'tag_name': 'v' + version, 'draft': False, 'prerelease': False}


class Releases(unittest.TestCase):
    def test_release(self):
        for v in (OLD, NEW):
            self.assertEqual(watch.release(info(v), github(v), OLD), v)
        for v in ('0.7.1', '0.7.09', '0.8.0', '1.0.0', NEW + '-beta', NEW + '\n'):
            self.assertRaises(ValueError, watch.release, info(v), github(v), OLD)
        self.assertRaises(ValueError, watch.release, info(OLD), github(NEW), OLD)
        self.assertRaises(ValueError, watch.release, info(NEW), dict(github(NEW), prerelease=True), OLD)
        self.assertRaises(ValueError, watch.release, dict(info(NEW), download_link='other'), github(NEW), OLD)

    def test_advisories(self):
        watch.advisories_check([advisory()])
        for data in ([], {}, [advisory(), advisory()], [dict(advisory(), ghsa_id='unknown')],
                     [dict(advisory(), updated_at='changed')], [dict(advisory(), vulnerabilities=[])]):
            self.assertRaises(ValueError, watch.advisories_check, data)

    def test_unsafe_archive(self):
        for name in ('../outside.php', '/absolute', 'other/../../file', 'a\\b', 'a//b'):
            self.assertRaises(ValueError, watch.unpack, pack({name: b''}))
        self.assertRaises(ValueError, watch.unpack, pack({'A.php': b'', 'a.php': b''}))
        stream = io.BytesIO()
        with zipfile.ZipFile(stream, 'w') as archive:
            link = zipfile.ZipInfo('mcp-adapter/file.php')
            link.external_attr = (stat.S_IFLNK | 0o777) << 16
            archive.writestr(link, 'target')
        self.assertRaises(ValueError, watch.unpack, stream.getvalue())

    def test_implementation(self):
        old, files = fixtures(OLD), fixtures(NEW)
        watch.compare(old, files, OLD, NEW)
        for name in ('mcp-adapter.php', 'includes/Core/McpAdapter.php', 'includes/Handlers/Tools/ToolsHandler.php',
                     'vendor/composer/installed.php', 'unknown.php'):
            self.assertRaises(ValueError, watch.compare, old, {**files, name: b'changed'}, OLD, NEW)


class Verification(unittest.TestCase):
    def setUp(self):
        self.mock(sys, 'stdout', io.StringIO())
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        self.output = self.root / 'update.patch'
        for name in (watch.POLICY, watch.LOCK, Path('tests/check-adapter.php'), Path('tests/adapter-policy.php')):
            (self.root / name).parent.mkdir(exist_ok=True)
            shutil.copyfile(watch.ROOT / name, self.root / name)
        files = fixtures(NEW)
        # Give the synthetic baseline a matching private policy for the real PHP check.
        old = fixtures(OLD)
        contract = ''.join(watch.digest(data) for name, data in old.items() if name.startswith('includes/'))
        policy = self.root / watch.POLICY
        policy.write_text(re.sub(rf"'{re.escape(OLD)}' +=> '[0-9a-f]{{64}}'", f"'{OLD}' => '{watch.digest(contract.encode())}'", policy.read_text()))
        baseline = pack(old)
        (self.root / watch.PIN).write_text(f'{watch.digest(baseline)}  mcp-adapter.{OLD}.zip\n')
        self.feeds = {
            watch.UPSTREAM + 'security-advisories?per_page=100': json.dumps([advisory()]),
            watch.UPSTREAM + 'releases/latest': json.dumps(github(NEW)), watch.DIRECTORY: json.dumps(info(NEW)),
            watch.DOWNLOAD.format(NEW): pack(files), watch.DOWNLOAD.format(OLD): baseline,
            f'https://downloads.wordpress.org/plugin-checksums/mcp-adapter/{NEW}.json': json.dumps({
                'plugin': 'mcp-adapter', 'version': NEW,
                'files': {name: {'sha256': watch.digest(data)} for name, data in files.items()}
            })
        }
        # Exercise the real i18n fingerprint check against a small isolated fixture.
        (self.root / 'build/reviewed').mkdir(parents=True)
        (self.root / 'languages').mkdir()
        shutil.copyfile(watch.ROOT / 'build/i18n.py', self.root / 'build/i18n.py')
        for f in ('itc-abilities-mcp.php', 'uninstall.php'):
            (self.root / f).write_bytes(b'<?php')
        name = 'itc-abilities-mcp-nl_NL'
        for f in ('build/reviewed/' + name + '.po', 'languages/' + name + '.mo'):
            (self.root / f).write_bytes(b'fixture')
        self.spec = importlib.util.spec_from_file_location('test_build', self.root / 'build/i18n.py')
        self.build = importlib.util.module_from_spec(self.spec)
        self.spec.loader.exec_module(self.build)
        sig = hashlib.sha256(b'fixture').hexdigest()
        (self.root / watch.TRANSLATIONS).write_text(json.dumps(dict(source=self.build.fingerprint(),
            reviewed={name+'.po':sig}, compiled={name+'.mo':sig}), indent=2)+'\n')
        self.mock(watch, 'ROOT', self.root)
        self.mock(watch, 'fetch', lambda url, *args, **kwargs: self.feeds[url])
        self.probe = self.mock(watch, 'probe')

    def mock(self, *args):
        mock = patch.object(*args)
        self.addCleanup(mock.stop)
        return mock.start()

    def test_verified_patch(self):
        watch.monitor(self.output)
        self.probe.assert_called_once()
        delta = self.output.read_text()
        self.assertEqual(delta.count('+++ b/'), 4)
        self.assertIn(f"'{NEW}' => ", delta)
        self.assertIn(f'"mcp-adapter": "{NEW}"', delta)
        self.assertIn(watch.digest(self.feeds[watch.DOWNLOAD.format(NEW)]), delta)
        self.assertNotIn(f"'{NEW}' => ", (self.root / watch.POLICY).read_text())

    def test_idempotent_after_review(self):
        watch.monitor(self.output)
        subprocess.run(['git', 'apply', self.output], cwd=self.root, check=True)
        self.assertTrue(self.build.verified())
        destination = self.root / 'fresh' / 'staged-translations'
        subprocess.run([sys.executable, '-I', 'build/i18n.py', 'stage', destination], cwd=self.root, check=True)
        self.assertEqual((destination / 'languages/itc-abilities-mcp-nl_NL.mo').read_bytes(), b'fixture')
        self.output.unlink()
        self.probe.reset_mock()
        watch.monitor(self.output)
        self.probe.assert_called_once()
        self.assertFalse(self.output.exists())

    def test_mismatched_policy(self):
        policy = self.root / watch.POLICY
        policy.write_text(policy.read_text().replace(f"'{OLD}' => '", f"'{OLD}' => '0"))
        self.assertRaises(subprocess.CalledProcessError, watch.monitor, self.output)
        self.probe.assert_not_called()
        self.assertFalse(self.output.exists())

    def test_existing_patch(self):
        self.output.write_text('earlier review')
        self.assertRaises(FileExistsError, watch.monitor, self.output)
        self.probe.assert_not_called()
        self.assertEqual(self.output.read_text(), 'earlier review')

    def test_translation_change_holds(self):
        (self.root / 'uninstall.php').write_bytes(b'<?php // unrelated change')
        self.assertRaises(ValueError, watch.monitor, self.output)
        self.assertFalse(self.output.exists())

    def test_only_literal_version(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / watch.POLICY
            path.parent.mkdir()
            path.write_bytes((self.root / watch.POLICY).read_bytes()+b'// extra')
            self.assertRaises(ValueError, watch.translation_pin, Path(temp))

    def test_static_only(self):
        self.assertRaises(ValueError, watch.monitor)
        self.probe.assert_not_called()

    def test_probe_failure(self):
        self.probe.side_effect = subprocess.CalledProcessError(1, 'probe')
        self.assertRaises(subprocess.CalledProcessError, watch.monitor, self.output)
        self.assertFalse(self.output.exists())

    def test_wrong_checksum(self):
        self.feeds[watch.DOWNLOAD.format(NEW)] = pack(fixtures(OLD))
        self.assertRaises(ValueError, watch.monitor, self.output)
        self.probe.assert_not_called()
        self.assertFalse(self.output.exists())

    def test_bundled_hold(self):
        policy = self.root / watch.POLICY
        policy.write_text(policy.read_text().replace('const BLOCKED = array(', f"const BLOCKED = array( array( '{NEW}', '{NEW}' ),"))
        self.assertRaises(subprocess.CalledProcessError, watch.monitor, self.output)
        self.probe.assert_not_called()
        self.assertFalse(self.output.exists())


if __name__ == '__main__':
    unittest.main()
