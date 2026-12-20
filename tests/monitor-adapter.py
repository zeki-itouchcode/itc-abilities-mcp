"""Public metadata only. Never load the external package as PHP."""
import io
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
from urllib.request import Request, urlopen
import zipfile


def fetch(url, limit=2000000):
    with urlopen(url, timeout=30) as response:
        data = response.read(limit+1)
        if len(data)>limit or not response.geturl().startswith('https://'):
            raise ValueError('Invalid response')
        return data


def inspect(version, data):
    if not re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+',version):
        raise ValueError('Expected a stable version')
    with tempfile.TemporaryDirectory() as tmp, zipfile.ZipFile(io.BytesIO(data)) as archive:
        if sum(f.file_size for f in archive.infolist()) > 30000000:
            raise ValueError('Oversized adapter')
        for f in archive.infolist():
            if f.is_dir():
                continue
            if f.filename.startswith('mcp-adapter/includes/') or f.filename=='mcp-adapter/mcp-adapter.php':
                if not re.fullmatch(r'mcp-adapter/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.php',f.filename):
                    raise ValueError('Unexpected adapter source')
                file=Path(tmp)/f.filename
                file.parent.mkdir(parents=True,exist_ok=True)
                with file.open('xb') as stream:
                    stream.write(archive.read(f))
        subprocess.run(['php','-n',Path(__file__).with_name('check-adapter.php'),
                        Path(tmp)/'mcp-adapter',version],check=True,timeout=15)


def advisories_check():
    request = Request('https://api.github.com/repos/WordPress/mcp-adapter/security-advisories?per_page=100')
    # Hosted runners share the anonymous quota. Never forward credentials on redirects.
    token = os.environ.get('GH_TOKEN')
    if token:
        request.add_unredirected_header('Authorization', 'Bearer ' + token)
    advisories = json.loads(fetch(request))
    if not isinstance(advisories,list) or len(advisories)>=100:
        raise ValueError('Incomplete advisory data')
    for item in advisories:
        if item['withdrawn_at']:
            continue
        ranges={(entry['package']['name'],entry['vulnerable_version_range'],entry['patched_versions'])
                for entry in item['vulnerabilities']}
        if item['ghsa_id']!='GHSA-7x77-5r4r-q4rf' or ranges!={
            ('mcp-adapter','<=0.4.1','0.5.0'),('wordpress/mcp-adapter','>= 0.3.0, <= 0.4.1','0.5.0')
        }:
            raise RuntimeError('Review new or updated MCP Adapter advisory on GitHub immediately')


def package_check():
    info=json.loads(fetch('https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=mcp-adapter'))
    version=info['version']
    if info['slug']!='mcp-adapter' or not re.fullmatch(r'[0-9]+\.[0-9]+\.[0-9]+',version):
        raise ValueError('Check published adapter release')
    inspect(version,fetch('https://downloads.wordpress.org/plugin/mcp-adapter.'+version+'.zip',10000000))



if __name__=='__main__':
    try:
        advisories_check()
    finally:
        package_check()
