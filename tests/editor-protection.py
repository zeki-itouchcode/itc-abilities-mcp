"""Load the installed block library offline and exercise the ITC filter and real block serializer."""
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
WP = ROOT / 'dist/site/wordpress'
assert (WP / '.itc-lab').is_file()
scripts = WP / 'wp-includes/js/dist'
packages = json.loads(subprocess.check_output([
    'php', '-r', 'echo json_encode(require $argv[1]);', WP / 'wp-includes/assets/script-loader-packages.php'
]))
sources = {}


def enqueue(handle):
    if handle in sources:
        return
    if handle.startswith('wp-'):
        name = handle[3:]
        for dep in packages[name + '.js']['dependencies']:
            enqueue(dep)
    else:
        assert handle in ('react', 'react-dom', 'react-jsx-runtime', 'moment')
        name = 'vendor/' + handle
    source = (scripts / (name + '.min.js')).resolve()
    assert scripts in source.parents and source.is_file()
    sources[handle] = source.as_uri()


enqueue('wp-block-library')
bootstrap = """<!doctype html><meta charset="utf-8">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src file: 'unsafe-inline'; style-src 'unsafe-inline'">
<title>WAIT</title><body>
<script>
window.itcabmcBlock={label:'Protect',help:'Save the post'};
window.addEventListener('error',e=>{document.title='ERROR '+e.message;});
</script>"""
assets = ''.join(f'<script src="{src}"></script>' for src in sources.values())
# Exercise this filter independently of unrelated editor wrappers in the core library.
assets += '<script>wp.blockLibrary.registerCoreBlocks();wp.hooks.removeAllFilters("editor.BlockEdit");</script>'
assets += '<script src="' + (ROOT / 'assets/js/protect-block.js').as_uri() + '"></script>'
probe = """
<script>
const ensure=(value,where)=>{if(!value)throw Error(where)};
const Original=()=>null;
const Edit=wp.hooks.applyFilters('editor.BlockEdit',Original);
ensure(Edit!==Original,'editor filter missing');
function toggle(block,enabled) {
  let attrs;
  const props={...block,isSelected:true,setAttributes:next=>attrs=next};
  ensure(Edit({...props,isSelected:false}).type===Original,'unselected');
  const panel=Edit(props).props.children[1].props.children;
  const control=panel.props.children;
  ensure(control.type===wp.components.ToggleControl && control.props.checked===!enabled,'toggle state');
  control.props.onChange(enabled);
  return wp.blocks.cloneBlock(block,attrs);
}
const p=wp.blocks.createBlock('core/paragraph',{content:'Book a visit',className:'hero blue'});
const g=wp.blocks.createBlock('core/group',{},[p]);
for(const before of [p,g]){
  const saved=wp.blocks.serialize(toggle(before,true));
  const [loaded]=wp.blocks.parse(saved);
  ensure(loaded.isValid && loaded.attributes.className.split(' ').includes('itc-protect'),'saved marker');
  ensure(wp.blocks.serialize(toggle(loaded,false))===wp.blocks.serialize(before),'reversible class change');
}
if(document.title==='WAIT')document.title='PASS';
</script>"""
chrome = os.environ.get('CHROME', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome')
with tempfile.TemporaryDirectory() as temp:
    html = Path(temp) / 'editor.html'
    html.write_text(bootstrap + assets + probe)
    result = subprocess.run([
        chrome, '--headless', '--disable-background-networking', '--disable-sync', '--no-first-run',
        '--no-default-browser-check', '--host-resolver-rules=MAP * ~NOTFOUND',
        '--user-data-dir=' + str(html.parent / 'profile'), '--virtual-time-budget=3000', '--dump-dom', html.as_uri()
    ], timeout=45, capture_output=True, check=True)
    title = re.search(r'<title>(.*?)</title>', result.stdout.decode()).group(1)
    assert title == 'PASS', title
    print('PASS WordPress paragraph and nested group toggle, serialize, reload and restore.')
