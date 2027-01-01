"""Inspect releases as data. Only --verify runs the offline, containerized probe."""
import argparse
import difflib
import hashlib
import io
import importlib.util
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import tempfile
from urllib.request import Request, urlopen
import zipfile

ROOT = Path(__file__).resolve().parents[1]
POLICY = Path('includes/class-adapter-policy.php')
LOCK = Path('tests/compatibility.json')
PIN = Path('tests/adapter-archive.sha256')
TRANSLATIONS = Path('build/translations.json')
UPSTREAM = 'https://api.github.com/repos/WordPress/mcp-adapter/'
DIRECTORY = 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=mcp-adapter'
DOWNLOAD = 'https://downloads.wordpress.org/plugin/mcp-adapter.{}.zip'


def fetch(url, limit=2_000_000, token=None):
    request = Request(url)
    if token:
        request.add_unredirected_header('Authorization', 'Bearer ' + token)
    with urlopen(request, timeout=30) as response:
        data = response.read(limit + 1)
        if response.geturl() != url or len(data) > limit or response.headers.get('Link'):
            raise ValueError('Redirected, oversized or incomplete response')
        return data


def advisories_check(items):
    if not isinstance(items, list) or len(items) != 1:
        raise ValueError('Review missing or new MCP Adapter advisories on GitHub immediately')
    item = items[0]
    ranges = {(v['package']['ecosystem'], v['package']['name'], v['vulnerable_version_range'], v['patched_versions'])
              for v in item['vulnerabilities']}
    if (item['ghsa_id'] != 'GHSA-7x77-5r4r-q4rf' or item['state'] != 'published' or
            item['withdrawn_at'] is not None or item['updated_at'] != '2026-10-23T19:20:50Z' or ranges != {
                ('wordpress', 'mcp-adapter', '<=0.4.1', '0.5.0'),
                ('composer', 'wordpress/mcp-adapter', '>= 0.3.0, <= 0.4.1', '0.5.0')
            }):
        raise ValueError('Review updated MCP Adapter advisory on GitHub immediately')


def release(info, github, previous):
    version = info['version']
    for value in (previous, version):
        if not re.fullmatch(r'0\.7\.[1-9][0-9]{0,8}', value):
            raise ValueError('Only stable 0.7 patches can be proposed')
    if (int(version.split('.')[-1]) < int(previous.split('.')[-1]) or
            info['slug'] != 'mcp-adapter' or info['download_link'] != DOWNLOAD.format(version) or
            github['tag_name'] != 'v' + version or github['prerelease'] is not False or github['draft'] is not False):
        raise ValueError('Review release mismatch or rollback')
    return version


def digest(data):
    return hashlib.sha256(data).hexdigest()


def unpack(data):
    files = {}
    seen = set()
    with zipfile.ZipFile(io.BytesIO(data)) as archive:
        if len(archive.infolist()) > 2000 or sum(f.file_size for f in archive.infolist()) > 30_000_000:
            raise ValueError('Oversized adapter')
        for f in archive.infolist():
            name = f.filename
            mode = stat.S_IFMT(f.external_attr >> 16)
            key = name.rstrip('/').lower()
            if (not re.fullmatch(r'mcp-adapter/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*)?', name)
                    or name != f.orig_filename or key in seen or f.flag_bits & 1
                    or mode not in (0, stat.S_IFDIR if f.is_dir() else stat.S_IFREG)):
                raise ValueError('Unexpected archive entry')
            seen.add(key)
            if not f.is_dir():
                files[name.removeprefix('mcp-adapter/')] = archive.read(f)
    return files


def checksums(version, files, manifest):
    if (manifest['plugin'] != 'mcp-adapter' or manifest['version'] != version or
            {name: digest(data) for name, data in files.items()} !=
            {name: value['sha256'] for name, value in manifest['files'].items()}):
        raise ValueError('Directory checksums do not match the entire package')


def compare(old, new, previous, version):
    """Derive expected files from pinned bytes, never by rewriting the candidate."""
    if old.keys() != new.keys():
        raise ValueError('Review changed Adapter file list')
    replacements = {
        'mcp-adapter.php': [' * Version:           {}\n'],
        'includes/Core/McpAdapter.php': ["public const VERSION = '{}';"],
        'vendor/composer/installed.php': ["'pretty_version' => 'v{}',", "'version' => '{}.0',"],
        'vendor/composer/jetpack_autoload_classmap.php': ["'version' => '{}.0',"],
    }
    for name, expected in old.items():
        if name in ('README.md', 'readme.txt'):
            continue
        for pattern in replacements.get(name, []):
            before = pattern.format(previous).encode()
            if before not in expected:
                raise ValueError('Review missing version metadata in ' + name)
            expected = expected.replace(before, pattern.format(version).encode())
        if expected != new[name]:
            raise ValueError('Review changed Adapter implementation in ' + name)


def stage(folder, previous, version, files, archive_hash):
    """Prepare a private policy copy. The staged PHP must still pass all security holds."""
    for name in (POLICY, LOCK, PIN, Path('tests/check-adapter.php'), Path('tests/adapter-policy.php')):
        (folder / name).parent.mkdir(exist_ok=True)
        shutil.copyfile(ROOT / name, folder / name)
    root = folder / 'mcp-adapter'
    for name, contents in files.items():
        if name.startswith('includes/') or name == 'mcp-adapter.php':
            if not re.fullmatch(r'(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.php', name):
                raise ValueError('Unexpected adapter source')
            (root / name).parent.mkdir(exist_ok=True, parents=True)
            with (root / name).open('xb') as f:
                f.write(contents)
    checker = ['php', '-n', 'tests/check-adapter.php']
    if version != previous:
        paths = json.loads(subprocess.check_output(checker + ['--files'], cwd=folder, timeout=15))
        fingerprint = digest(''.join(digest(files['includes/' + name + '.php']) for name in paths).encode())
        policy = (folder / POLICY).read_text()
        marker = 'private const REVIEWED = array(\n'
        if policy.count(marker) != 1 or f"'{version}'" in policy.split(marker)[1].split(');')[0]:
            raise ValueError('Review policy format or duplicate version')
        entry = f"\t\t'{version}' => '{fingerprint}',\n"
        (folder / POLICY).write_text(policy.replace(marker, marker + entry))
        refs = json.loads((folder / LOCK).read_text())
        refs['mcp-adapter'] = version
        (folder / LOCK).write_text(json.dumps(refs, indent=2) + '\n')
        (folder / PIN).write_text(f'{archive_hash}  mcp-adapter.{version}.zip\n')
    for command in (checker + [root, version], ['php', '-n', 'tests/adapter-policy.php']):
        result = subprocess.run(command, cwd=folder, timeout=15, stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
        print(result.stdout.decode(), end='')
        result.check_returncode()


def probe(folder, version, data):
    lab = folder / 'lab'
    lab.mkdir()
    (lab / f'mcp-adapter.{version}.zip').write_bytes(data)
    subprocess.run(['bash', 'tests/adapter-probe.sh', lab, version], check=True, cwd=ROOT, timeout=360)


def translation_pin(folder):
    """Only a literal version/digest entry can reuse the existing translations."""
    before = (ROOT / POLICY).read_bytes()
    after = (folder / POLICY).read_bytes()
    marker = b'private const REVIEWED = array(\n'
    entry = after[len(before.partition(marker)[0])+len(marker):].split(b'\n', 1)[0] + b'\n'
    if (before.count(marker) != 1 or after != before.replace(marker, marker + entry) or
            not re.fullmatch(rb"\t\t'0\.7\.[1-9][0-9]{0,8}' => '[0-9a-f]{64}',\n", entry)):
        raise ValueError('Only a literal Adapter policy entry can be staged')
    spec = importlib.util.spec_from_file_location('i18n', ROOT / 'build/i18n.py')
    build = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(build)
    if not build.verified():
        raise ValueError('Missing reviewed translation baseline')
    lock = json.loads((ROOT / TRANSLATIONS).read_text())
    lock['source'] = build.fingerprint({POLICY: after})
    (folder / TRANSLATIONS).parent.mkdir(exist_ok=True)
    (folder / TRANSLATIONS).write_text(json.dumps(lock, indent=2)+'\n')


def review_patch(folder, output):
    translation_pin(folder)
    delta = ''.join(''.join(difflib.unified_diff(
        (ROOT / name).read_text().splitlines(True), (folder / name).read_text().splitlines(True),
        'a/' + str(name), 'b/' + str(name))) for name in (POLICY, LOCK, PIN, TRANSLATIONS))
    subprocess.run(['git', 'apply', '--check', '-'], input=delta.encode(), check=True, cwd=ROOT, timeout=10)
    with output.open('x') as out:
        out.write(delta)


def monitor(output=None):
    if output and output.exists():
        raise FileExistsError('Use a new patch path to avoid stale results')
    token = os.environ.pop('GH_TOKEN', None)
    advisories_check(json.loads(fetch(UPSTREAM + 'security-advisories?per_page=100', token=token)))
    previous = json.loads((ROOT / LOCK).read_text())['mcp-adapter']
    version = release(json.loads(fetch(DIRECTORY)), json.loads(fetch(UPSTREAM + 'releases/latest', token=token)), previous)
    print(f'Latest MCP Adapter {version}, reviewed through {previous}', flush=True)
    data = fetch(DOWNLOAD.format(version), 10_000_000)
    files = unpack(data)
    checksums(version, files, json.loads(fetch(f'https://downloads.wordpress.org/plugin-checksums/mcp-adapter/{version}.json')))
    baseline = data if version == previous else fetch(DOWNLOAD.format(previous), 10_000_000)
    if (ROOT / PIN).read_text() != f'{digest(baseline)}  mcp-adapter.{previous}.zip\n':
        raise ValueError('The reviewed Adapter archive changed')
    with tempfile.TemporaryDirectory() as tmp:
        folder = Path(tmp)
        if version != previous:
            reference = folder / 'reference'
            reference.mkdir()
            reviewed = unpack(baseline)
            stage(reference, previous, previous, reviewed, digest(baseline))
            compare(reviewed, files, previous, version)
            if not output:
                raise ValueError('New Adapter patch. Run the isolated verification workflow.')
        stage(folder, previous, version, files, digest(data))
        if output:
            probe(folder, version, data)
            if version != previous:
                review_patch(folder, output)
                print(f'Adapter {version} passed. Review the patch before applying it.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--verify', type=Path, metavar='PATCH', help='Run the Docker probe and write a new patch on verified drift')
    monitor(parser.parse_args().verify)
