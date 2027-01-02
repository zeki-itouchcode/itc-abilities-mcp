"""Publish the verified installable release and directory media in one SVN commit."""
import argparse
import hashlib
import os
from pathlib import Path
import re
import stat
import subprocess
import tempfile
import zipfile

SLUG = 'itc-abilities-mcp'
URL = 'https://plugins.svn.wordpress.org/' + SLUG
ROOT = Path(__file__).resolve().parents[1]
VERSION = r'(?:0|[1-9][0-9]*)'
NUMBER = rf'{VERSION}\.{VERSION}\.{VERSION}'
PREVIEW = 'blueprints/blueprint.json'
ART = {PREVIEW, 'icon-128x128.png', 'icon-256x256.png', 'banner-772x250.png',
       'banner-1544x500.png', 'screenshot-1.png', 'screenshot-2.png',
       'screenshot-3.png', 'screenshot-4.png'}


def require(ok, message):
    if not ok:
        raise ValueError(message)


def files(root):
    result = {}
    for item in root.rglob('*'):
        path = item.relative_to(root)
        if '.svn' in path.parts:
            continue
        require(not item.is_symlink(), 'Unexpected symbolic link')
        if item.is_file():
            result[str(path)] = item.read_bytes()
    return result


def package(archive, version):
    require(re.fullmatch(NUMBER, version), 'Expected a stable three-part version')
    require(archive.name == f'{SLUG}-{version}.zip', 'Unexpected filename')
    digest = hashlib.sha256(archive.read_bytes()).hexdigest()
    checksum = Path(str(archive) + '.sha256').read_text().split()
    require(checksum == [digest, archive.name], 'Checksum mismatch')
    result = {}
    with zipfile.ZipFile(archive) as z:
        require(sum(f.file_size for f in z.infolist()) < 32_000_000, 'Unexpected package size')
        for member in z.infolist():
            parts = member.filename.removesuffix('/').split('/')
            require(parts[0] == SLUG and all(re.fullmatch(r'[A-Za-z0-9_-][.A-Za-z0-9_-]*', p)
                                            for p in parts), 'Unsafe archive path')
            require(not stat.S_ISLNK(member.external_attr >> 16), 'Archive links are forbidden')
            if member.is_dir():
                continue
            path = '/'.join(parts[1:])
            require(path and path not in result, 'Duplicate or empty archive path')
            result[path] = z.read(member)
    for path in ('LICENSE', 'composer.lock', 'readme.txt', 'uninstall.php', SLUG + '.php'):
        require(result.get(path) == (ROOT / path).read_bytes(), f'Mismatch with tag for {path}')
    for folder in ('assets', 'includes'):
        expected = files(ROOT / folder)
        actual = {k[len(folder)+1:]: v for k,v in result.items() if k.startswith(folder + '/')}
        require(actual == expected, f'Mismatch with tag for {folder}')
    translations = files(ROOT / 'languages')
    require(all(re.fullmatch(r'itc-abilities-mcp-[a-z]{2,3}(?:_[A-Za-z0-9]+)*\.mo', name)
                for name in translations), 'Unexpected translation file')
    require({k[10:]: v for k,v in result.items() if k.startswith('languages/')} == translations,
            'Mismatch with tag for translations')
    require({k.split('/')[0] for k in result} == ({
        'assets','includes','vendor','composer.json','composer.lock','uninstall.php',
        'readme.txt','LICENSE',SLUG + '.php'} | ({'languages'} if translations else set())), 'Unexpected package layout')
    require('vendor/autoload.php' in result, 'Missing runtime dependencies')
    require(re.findall(r'^ \* Version: (\S+)$',result[SLUG+'.php'].decode(),re.M)==[version]
            and re.findall(r'^Stable tag: (\S+)$',result['readme.txt'].decode(),re.M)==[version],
            'Version mismatch')
    print(f'Validated {archive.name} ({len(result)} files), SHA-256 {digest}')
    return result


def publish(payload, art, version, url, commit=False, preview_only=False):
    require(re.fullmatch(NUMBER, version), 'Invalid release')
    require(set(art) == ART, 'Unexpected directory media')
    require(url == URL or url.startswith('file:///'), 'Invalid SVN destination')
    password = os.environ.pop('SVN_PASSWORD', '')
    with tempfile.TemporaryDirectory() as work:
        def svn(*args, secret=None):
            return subprocess.run(['svn', '--non-interactive', '--no-auth-cache',
                                   '--config-dir',work + '/config', *args], cwd=work,
                                  input=secret, text=True, stdout=subprocess.PIPE,
                                  check=True, timeout=180).stdout

        def commit_wc(target, message):
            auth = []
            if url == URL:
                require(password and os.environ.get('SVN_USERNAME') == 'aytac',
                        'Configure the wordpress-org environment')
                auth = ['--username','aytac','--password-from-stdin']
            print(svn('commit',target,'-m',message,*auth,
                      secret=password+'\n' if auth else None).splitlines()[-1])

        def verify(media=art, phase='after'):
            for src, expected in [('tags/'+version, payload), ('trunk',payload), ('assets',media)]:
                dest = Path(work) / ('verify-' + phase + '-' + src.split('/')[0])
                svn('export','--ignore-externals',url+'/'+src,str(dest))
                # Separate directories for preflight and post-commit readback.
                require(files(dest) == expected, 'SVN readback differs at '+src)

        svn('checkout','--ignore-externals','--depth','immediates',url,'wc')
        svn('update','--ignore-externals','--set-depth','infinity','wc/trunk','wc/assets')
        tags = svn('list','wc/tags@HEAD').splitlines()
        if preview_only:
            require(version+'/' in tags, 'Preview needs an existing release')
            before = files(Path(work)/'wc/assets')
            if before != art:
                # Permit only the reviewed 1.5.0 Adapter URL repair or initial addition.
                old = before.get(PREVIEW)
                expected = {k:v for k,v in art.items() if k != PREVIEW}
                if old is not None:
                    require(version == '1.5.0' and
                            hashlib.sha256(old).hexdigest() == 'ba7a563c7fc853540f09ac4aed86bc1cd6ca4de2c07a0d42d54413f8b1af75f9' and
                            hashlib.sha256(art[PREVIEW]).hexdigest() == 'c710e2ef8ad3489f477ff291396b7dbe58eec5fa4e6b88643e34b1d8d7aacc12',
                            'Unexpected preview replacement')
                    expected[PREVIEW] = old
                require(before == expected, 'Unexpected other asset changes')
                verify(before, 'before')
                target = Path(work)/'wc/assets'/PREVIEW
                target.parent.mkdir(exist_ok=True)
                target.write_bytes(art[PREVIEW])
                if old is None:
                    svn('add','--parents','--no-auto-props',str(target))
                if not commit:
                    print('Preview change verified. No commit.')
                    return
                commit_wc('wc/assets/blueprints', 'Update Playground preview for ITC Abilities MCP '+version)
            verify()
            print('Verified directory preview with unchanged trunk and tag.')
            return
        if version+'/' in tags:
            verify()
            print('Already published and verified. No changes.')
            return
        current = Path(work)/'wc/trunk/readme.txt'
        versions = [x.rstrip('/') for x in tags]
        if current.exists():
            versions += re.findall(r'^Stable tag: (\S+)$',current.read_text(),re.M)
        for previous in versions:
            require(re.fullmatch(NUMBER, previous) and
                    tuple(map(int, previous.split('.'))) < tuple(map(int, version.split('.'))),
                    'Existing release is newer or inconsistent')
        for name, wanted in [('trunk',payload), ('assets',art)]:
            root = Path(work)/'wc'/name
            before = files(root)
            if name == 'assets':
                require(set(before) <= ART, 'Review unmanaged SVN assets before replacing')
            for path in sorted(before.keys()-wanted.keys()):
                svn('delete',str(root/path)+'@')
            for path, data in wanted.items():
                target = root/path
                target.parent.mkdir(parents=True,exist_ok=True)
                target.write_bytes(data)
            svn('add','--force','--no-ignore','--no-auto-props',str(root))
            require(files(root)==wanted, 'Working copy differs at '+name)
        svn('copy','wc/trunk','wc/tags/'+version)
        require(files(Path(work)/'wc/tags'/version)==payload, 'Tag differs')
        if not commit:
            print('Dry run passed. No commit.')
            return
        commit_wc('wc', 'Release ITC Abilities MCP '+version)
        verify()
        print('Verified SVN trunk, tag and assets.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('version')
    parser.add_argument('archive',type=Path)
    parser.add_argument('--commit',action='store_true')
    parser.add_argument('--preview-only',action='store_true')
    args = parser.parse_args()
    publish(package(args.archive,args.version),files(ROOT/'.wordpress-org'),args.version,URL,args.commit,args.preview_only)
