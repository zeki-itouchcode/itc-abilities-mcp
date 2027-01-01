"""Private authoring uses polib. Packaging uses only the Python standard library."""
import argparse
import gettext
import hashlib
import io
import json
from pathlib import Path
import re
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
DOMAIN = 'itc-abilities-mcp'
REVIEWED = ROOT / 'build' / 'reviewed'
LANG = ROOT / 'languages'
LOCK = ROOT / 'build' / 'translations.json'
LOCALE = re.compile(r'[a-z]{2,3}(?:_[A-Za-z0-9]+)*')


def require(ok, message):
    if not ok:
        raise ValueError(message)


def fingerprint(replacements=None):
    """Hash the current inputs, or an exact proposed replacement for a staged build."""
    replacements = replacements or {}
    digest = hashlib.sha256()
    for path in sorted([ROOT / (DOMAIN+'.php'), ROOT / 'uninstall.php',
                        *(ROOT/'includes').rglob('*.php'), *(ROOT/'assets').rglob('*.js')]):
        digest.update(path.relative_to(ROOT).as_posix().encode() + b'\0')
        content = replacements.get(path.relative_to(ROOT), path.read_bytes())
        digest.update(hashlib.sha256(content).digest())
    return digest.hexdigest()


def inventory(folder, extension):
    result = {}
    if folder.exists():
        require(not folder.is_symlink(), 'Linked translation directory')
        for path in sorted(folder.iterdir()):
            require(path.is_file() and not path.is_symlink() and
                    re.fullmatch(DOMAIN + r'-' + LOCALE.pattern + re.escape(extension), path.name),
                    'Unexpected translation file: ' + path.name)
            result[path.name] = hashlib.sha256(path.read_bytes()).hexdigest()
    return result


def verified():
    po = inventory(REVIEWED, '.po')
    mo = inventory(LANG, '.mo')
    if not po and not mo and not LOCK.exists():
        return {}
    require({k[:-3]+'.mo' for k in po} == set(mo), 'Missing translation source or binary')
    require(json.loads(LOCK.read_text()) == dict(source=fingerprint(), reviewed=po, compiled=mo),
            'Translations changed. Refresh and compile before packaging.')
    return {name: (LANG/name).read_bytes() for name in mo}


def key(e):
    return (e.msgctxt, e.msgid, e.msgid_plural)


def tokens(text):
    return sorted(re.findall(r'%(?:[0-9]+\$)?[a-zA-Z%]|https?://[^\s"]+', text))


def validate(entry, count):
    require(not entry.obsolete and 'fuzzy' not in entry.flags, 'Unreviewed entry')
    forms = entry.msgstr_plural if entry.msgid_plural else {0: entry.msgstr}
    require(set(forms) == set(range(count if entry.msgid_plural else 1)), 'Wrong plural count')
    for index, value in forms.items():
        src = entry.msgid_plural if index else entry.msgid
        require(value.strip() and not re.search(r'[\x00-\x08\x0b-\x1f]', value) and
                tokens(src) == tokens(value) and
                re.findall('<[^>]*>', src) == re.findall('<[^>]*>', value),
                'Invalid translation: ' + entry.msgid)


def extract(wp):
    import polib
    with tempfile.TemporaryDirectory() as tmp:
        target = Path(tmp)/'source.pot'
        subprocess.run([wp, 'i18n', 'make-pot', '.', str(target), '--slug='+DOMAIN,
                        '--domain='+DOMAIN, '--exclude=vendor,tests,build,dist,languages',
                        '--skip-audit'], cwd=ROOT, check=True)
        pot = polib.pofile(str(target))
        require(len(pot) > 0, 'Empty source template')
        return pot


def read(path):
    import polib
    cat = polib.pofile(str(path), check_for_duplicates=True)
    locale = cat.metadata['Language']
    require(LOCALE.fullmatch(locale) and path.name.removeprefix('reviewed-') == DOMAIN+'-'+locale+'.po',
            'Expected a plugin catalog matching its locale')
    count = int(re.match(r'nplurals=(\d+);', cat.metadata['Plural-Forms'])[1])
    require(1 <= count <= 6, 'Unsupported plural rule')
    return cat, locale, count


def refresh(pot, source, out):
    import polib
    from copy import deepcopy
    previous, locale, count = read(source)
    old = {key(e): e for e in previous if not e.obsolete}
    reviewed = {}
    require(not source.name.startswith('reviewed-'), 'Refresh from the complete catalog')
    if (REVIEWED/source.name).exists():
        reviewed = {key(e): e for e in read(REVIEWED/source.name)[0]}
    result = polib.POFile()
    result.metadata = dict(previous.metadata)
    result.metadata['Project-Id-Version'] = pot.metadata['Project-Id-Version']
    missing = 0
    for original in pot:
        entry = deepcopy(original)
        entry.msgstr = ''
        entry.msgstr_plural = {}
        match = reviewed.get(key(entry), old.get(key(entry)))
        if match and (match.msgstr or any(match.msgstr_plural.values())):
            validate(match, count)
            entry.msgstr, entry.msgstr_plural = match.msgstr, match.msgstr_plural
        else:
            missing += 1
            if entry.msgid_plural:
                entry.msgstr_plural = dict.fromkeys(range(count), '')
        if key(entry) not in reviewed:
            entry.flags.append('fuzzy')
        result.append(entry)
    out.mkdir(parents=True, exist_ok=True)
    with (out/source.name).open('x', encoding='utf-8') as file:
        file.write(str(result))
    print(locale, 'missing', missing, 'retired', len(set(old)-set(map(key, pot))))


def import_review(pot, path, reviewer):
    require(path.name.startswith('reviewed-') and reviewer.strip() and
            reviewer.isprintable(), 'Use a reviewed plugin export and identify the reviewer')
    incoming, locale, count = read(path)
    require(len(incoming) and incoming.metadata['Project-Id-Version'] ==
            pot.metadata['Project-Id-Version'], 'Empty export or different plugin version')
    target = REVIEWED/path.name.removeprefix('reviewed-')
    require(not REVIEWED.is_symlink() and not target.is_symlink(), 'Linked review path')
    entries = {}
    if target.exists():
        previous = read(target)[0]
        require(previous.metadata['Plural-Forms'] == incoming.metadata['Plural-Forms'],
                'Review the changed plural rules first')
        entries.update((key(e), e) for e in previous)
    entries.update((key(e), e) for e in incoming)
    known = set(map(key, pot))
    for k, entry in entries.items():
        require(k in known, 'Retired entry requires review: '+entry.msgid)
        validate(entry, count)
    incoming[:] = list(entries.values())
    incoming.metadata['Last-Translator'] = reviewer
    incoming.metadata['X-Generator'] = 'ITC reviewed translations'
    REVIEWED.mkdir(exist_ok=True)
    incoming.save(str(target))


def compile_reviewed(pot):
    inventory(REVIEWED, '.po')
    inventory(LANG, '.mo')
    known = set(map(key, pot))
    binaries = {}
    for path in sorted(REVIEWED.glob('*.po')):
        cat, locale, count = read(path)
        require(len(cat) > 0 and 'Language review pending' not in cat.metadata.get('Last-Translator',''),
                'Identify the reviewer before compiling')
        for entry in cat:
            require(key(entry) in known, 'Retired or unknown entry: '+entry.msgid)
            validate(entry, count)
        binary = cat.to_binary()
        test = gettext.GNUTranslations(io.BytesIO(binary))
        require(test.info()['language'] == locale, 'Wrong language')
        for number in range(201):
            require(0 <= test.plural(number) < count, 'Bad plural index')
        binaries[path.stem+'.mo'] = binary
    require(not set(inventory(LANG, '.mo')) - set(binaries), 'Remove stale binaries explicitly')
    if binaries:
        LANG.mkdir(exist_ok=True)
        for name, binary in binaries.items():
            (LANG/name).write_bytes(binary)
        LOCK.write_text(json.dumps(dict(source=fingerprint(), reviewed=inventory(REVIEWED,'.po'),
                                        compiled=inventory(LANG,'.mo')), indent=2)+'\n')
    verified()


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--wp', default='wp')
    commands = parser.add_subparsers(dest='command', required=True)
    commands.add_parser('stage').add_argument('destination', type=Path)
    commands.add_parser('compile')
    review = commands.add_parser('import-reviewed')
    review.add_argument('file', type=Path)
    review.add_argument('--reviewer', required=True)
    draft = commands.add_parser('refresh')
    draft.add_argument('out', type=Path)
    draft.add_argument('sources', type=Path, nargs='+')
    args = parser.parse_args()
    if args.command == 'stage':
        for name, binary in verified().items():
            folder = args.destination/'languages'
            folder.mkdir(parents=True, exist_ok=True)
            (folder/name).write_bytes(binary)
    elif args.command in ('compile', 'import-reviewed'):
        pot = extract(args.wp)
        if args.command == 'import-reviewed':
            import_review(pot, args.file, args.reviewer)
        compile_reviewed(pot)
    else:
        pot = extract(args.wp)
        for source in args.sources:
            refresh(pot, source, args.out)
