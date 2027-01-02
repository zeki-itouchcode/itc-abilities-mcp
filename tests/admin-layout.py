"""Test offline admin fragments and optionally capture the lab's onboarding screen."""
import argparse
from html import escape
import os
from pathlib import Path
import re
import struct
import subprocess
import tempfile

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--screenshots", type=Path, metavar="DIRECTORY",
                    help="Save desktop and mobile PNGs from the synthetic WordPress Overview.")
args = parser.parse_args()

ROOT = Path(__file__).resolve().parents[1]
LAB = ROOT / "dist/site"
WP = LAB / "wordpress"
assert (WP / ".itc-lab").is_file()
CHROME = os.environ.get("CHROME", "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome")
js = """
(async()=>{
 const $=s=>document.querySelector(s);
 const ensure=(condition,why)=>{ if(!condition) throw Error(why) };
 const review=$('[data-setup-review]');
 if(review){
   const advanced=$('[data-setup-choices] .itcabmc-advanced');
   const custom=$('[data-setup-custom]');
   const confirm=review.querySelector('[name=itcabmc_confirm]');
   const visible=[...document.querySelectorAll('[name=itcabmc_preset]')].filter(n=>!n.closest('details:not([open])') && n.getClientRects().length);
   ensure(visible.map(n=>n.value).join()==='researcher,writer,draft','three primary actions');
   ensure(!advanced.open && custom.disabled && custom.hidden,'optional tools closed');
   confirm.click();
   ensure(confirm.checked && !review.hidden,'current review');
   $('[value=writer]').click();
   ensure(!confirm.checked && review.hidden,'choice clears previous confirmation');
   advanced.open=true;
   $('[value=custom]').click();
   ensure(!custom.disabled && !custom.hidden && $('[data-setup-choice]').textContent.includes('Custom'),'show custom choices');
   custom.querySelector('input').click();
   $('[value=draft]').click();
   ensure(custom.disabled && custom.hidden && !review.hidden && !confirm.checked,'ignore inactive custom picks');
   $('[value=custom]').click();
 }
 for(const d of document.querySelectorAll('details'))d.open=true;
 const headings=[...document.querySelectorAll('details > summary')].filter(s=>s.getClientRects().length);
 ensure(headings.length>0,'missing expandable rows');
 for(const heading of headings){
   const toggle=heading.querySelector(':scope > .itcabmc-toggle');
   const icon=()=>toggle?getComputedStyle(toggle):getComputedStyle(heading,'::after');
   ensure(heading.tabIndex===0 && getComputedStyle(heading).listStyleType==='none','native keyboard control and hidden marker');
   ensure(icon().backgroundSize==='12px 2px, 0px 0px','open minus '+heading.textContent.trim().slice(0,40));
   heading.click();
   ensure(!heading.parentElement.open && icon().backgroundSize==='12px 2px, 2px 12px','closed plus');
   heading.click();
   ensure(heading.parentElement.open,'restore expanded row');
 }
 const compare=$('[data-itc-agency]');
 if(compare){
   const base={site:'https://demo.invalid',pending:3,paused:false,roles:1,active:0,connections:2,approved:1,rejected:0,restored:1,nextExpiry:0,observed:Math.floor(Date.now()/1000)};
   const set=new DataTransfer();
   const completed=new Promise(resolve=>{
     new MutationObserver(resolve).observe($('.itc-sites'),{childList:true});
   });
   for(const data of [base,{...base,pending:1,observed:base.observed-30},{...base,site:'https://second.invalid',observed:10,paused:true,pending:5},{...base,site:'javascript:alert(0)'}]){
     set.items.add(new File([JSON.stringify(data)],'summary.json'));
   }
   const picker=compare.querySelector('input[type=file]');
   picker.files=set.files;
   picker.dispatchEvent(new Event('change'));
   await completed;
   ensure(document.querySelectorAll('.itc-sites article').length===2,'summaries '+picker.files.length+' '+compare.querySelector('[role=alert]').hidden+' '+document.querySelectorAll('.itc-sites article').length);
   ensure($('.itc-sites h3').textContent==='second.invalid/','priority');
   ensure(!$('.itc-sites mark').hidden && !$('.itc-sites strong').hidden,'stale and paused');
   ensure(!compare.querySelector('[role=alert]').hidden,'invalid');
   ensure([...document.querySelectorAll('.itc-sites [data-count=pending]')].map(e=>e.textContent).join()==='5,3','duplicate');
   ensure($('input[name="pick[]"]')&&$('[value=approve]')&&$('[value=reject]'),'review actions');
   const form=$('[data-itc-assignment]');
   const search=form.querySelector('input[type=search]');
   ensure(search.getClientRects().length && $('.itc-deadline'),'visible search and review deadline');
   const original=form.querySelector('input[name="pick[]"]');
   original.click();
   ensure(original.closest('[data-itc-selected]'),'pin selected item');
   const query=async term=>{
     search.value=term;
     search.dispatchEvent(new Event('input'));
     await new Promise(resolve=>setTimeout(resolve,300));
   };
   await query('Test');
   const match=form.querySelector('.itc-choose label');
   ensure(match && match.textContent.includes('<em>Test</em>') && !match.querySelector('em'),'title treated as text');
   match.querySelector('input').click();
   await query('');
   const picked=new FormData(form).getAll('pick[]');
   ensure(picked.length===2 && picked.includes(original.value) && picked.includes('88888888'),'preserve selections when resetting search');
   const session=form.elements.connection;
   session.options[1].dataset.propose='0';
   session.selectedIndex=1;
   session.dispatchEvent(new Event('change'));
   ensure(form.elements.mode.options[1].disabled && !form.querySelector('[data-itc-readonly]').hidden,'explain unavailable suggestions');
 }
 const draft=$('#itcabmc-first-draft');
 if(draft){
   let copied='';
   Object.defineProperty(navigator,'clipboard',{value:{writeText:async text=>{copied=text}}});
   const button=draft.querySelector('button');
   const status=draft.querySelector('[role=status]');
   const prompt=draft.querySelector('code').textContent;
   ensure(!button.hidden && prompt.includes('My first MCP draft'),'visible prompt');
   button.click();
   await Promise.resolve();
   ensure(copied===prompt && status.textContent===status.dataset.copied,'copy only the prompt');
   navigator.clipboard.writeText=async()=>{throw Error('disabled')};
   button.click();
   await Promise.resolve();
   ensure(window.getSelection().toString()===prompt && status.textContent===status.dataset.failed,'select prompt for manual copy');
 }
 if($('#itcabmc-setup')){
   const person=$('#itcabmc-person');
   const initial=person.value;
   person.value='Different';
   person.dispatchEvent(new Event('input'));
   ensure($('#itcabmc-presets').hidden && $('#itcabmc-simulator').hidden,'previous user');
   if(draft)ensure(!draft.getClientRects().length,'do not show the previous account prompt');
   person.value=initial;
   person.dispatchEvent(new Event('input'));
   ensure(!$('#itcabmc-presets').hidden,'reset user');
 }
 ensure(compare||$('#itcabmc-setup')||document.body.textContent.includes('Sharing is off'),'empty fragment');
 const width=document.documentElement.clientWidth;
 const overflow=[...document.querySelectorAll('body *')].filter(n=>n.getBoundingClientRect().right>width+2&&n.clientWidth>0).slice(0,6).map(n=>n.tagName+'.'+n.className);
 ensure(document.documentElement.scrollWidth<=width+2,'overflow '+overflow.join(','));
 parent.document.title='PASS '+width;
})().catch(err=>parent.document.title='FAIL '+err.message);
"""
assets = ROOT / "assets"
styles = [WP / "wp-includes/css/buttons.min.css"] + [WP / "wp-admin/css" / f"{n}.min.css" for n in ("common","forms")] + [
    assets / name for name in ("settings.css","work.css","css/guided-setup.css")]
css = "\n".join(path.read_text() for path in styles)
scripts = """
window.ajaxurl='offline';
window.fetch=async (url,{body})=>{
  if(url!=='offline'||body.get('title')!=='Test'||body.get('action')!=='itcabmc_find_items'||!body.get('_ajax_nonce'))throw Error('search contract');
  return {ok:true,json:async()=>({success:true,data:[{id:88888888,label:'<em>Test</em>'}]})};
};
""" + "\n".join((assets / name).read_text() for name in ("settings.js","js/guided-setup.js","js/agency.js","js/assign.js"))


def browser(html, markup, width, script, height=850, png=None):
    """Keep a precise content viewport even when Chrome clamps the outer window."""
    frame = ("""<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; form-action 'none'"><style>"""
             + css + """body{padding:10px;box-sizing:border-box}</style><body class="wp-admin wp-core-ui">"""
             + markup + "<script>" + scripts + script + "</script>")
    html.write_text('<!doctype html><meta charset="utf-8"><style>body{margin:0}iframe{display:block;border:0}</style>'
                    f'<iframe width="{width}" height="{height}" srcdoc="{escape(frame,quote=True)}"></iframe>')
    result = subprocess.run([
        CHROME, "--headless", "--disable-background-networking", "--disable-sync", "--no-first-run",
        "--no-default-browser-check", "--host-resolver-rules=MAP * ~NOTFOUND", "--hide-scrollbars",
        "--user-data-dir=" + str(html.parent / "profile"), f"--window-size={width},{height}",
        "--virtual-time-budget=5000", "--dump-dom" if png is None else "--screenshot=" + str(png),
        html.as_uri()], timeout=40, capture_output=True, check=True)
    if png is None:
        return re.search(r'<title>(.*?)</title>', result.stdout.decode()).group(1)
    assert struct.unpack(">II", png.read_bytes()[16:24]) == (width, height)


def capture(html, overview, directory):
    """Capture only the visible Overview through guided setup, before UI tests change it."""
    if "pilot.invalid" not in overview or "data-setup-choice>" not in overview:
        raise SystemExit("Refresh the synthetic pilot.invalid Overview before taking screenshots.")
    measure = """
    const setup=document.querySelector('#itcabmc-setup');
    const actions=setup.querySelectorAll('fieldset > .itcabmc-presets [type=radio]');
    const account=setup.querySelector('.itcabmc-person');
    if(account?.textContent.includes('draft-writer') && account.textContent.includes('Contributor') &&
       setup.querySelector('#itcabmc-account-tip')?.textContent.includes('Contributor') &&
       actions.length===3 && setup.querySelector('#itcabmc-presets').open &&
       !setup.querySelector('.itcabmc-advanced').open &&
       document.documentElement.scrollWidth<=document.documentElement.clientWidth){
        parent.document.title=String(Math.ceil(setup.getBoundingClientRect().bottom)+12);
    }else{
        parent.document.title='Unexpected first-use layout';
    }
    """
    directory.mkdir(parents=True, exist_ok=True)
    for label, width in (("desktop", 960), ("mobile", 390)):
        height = browser(html, overview, width, measure)
        assert height.isdigit(), height
        png = directory.resolve() / f"onboarding-{label}.png"
        browser(html, overview, width, "", int(height), png)
        print(png, f"{width}×{height}")


def capture_decisions(html, directory):
    """Isolate a single card without changing its content, labels or controls."""
    for name, action in (("request","once"), ("proposal","approve"), ("approved","undo")):
        markup=(LAB / (name+".html")).read_text()
        assert "https://pilot.invalid/" in markup and "Workshop Editor" in markup
        script = """
        const selected = document.querySelector('[name=operation][value=ACTION]').closest('.itc-sheet');
        if(!selected.textContent.includes('Workshop Editor') || !selected.textContent.includes('Workshop')) throw Error('Wrong fixture');
        const wrap=selected.closest('.itc-work');
        wrap.replaceChildren(selected);
        document.body.replaceChildren(wrap);
        if (document.documentElement.scrollWidth <= document.documentElement.clientWidth) {
          parent.document.title=String(Math.ceil(selected.getBoundingClientRect().bottom)+18);
        }
        """.replace('ACTION', action)
        for width in (320, 760):
            height = browser(html, markup, width, script)
            assert height.isdigit() and int(height)<2000, (name, width, height)
            if width==760:
                png=directory.resolve() / f"{name}.png"
                browser(html, markup, width, script, int(height), png)
                print(png, f"{width}×{height}")


with tempfile.TemporaryDirectory() as temp:
    html = Path(temp) / "offline.html"
    parts = []
    for name in ("overview","study","review"):
        markup=(LAB / (name+".html")).read_text()
        parts.append(f'<section>{markup}</section>')
    body=''.join(parts)
    assert 'Sharing is off' in body and 'data-itc-agency' in body and 'itcabmc-setup' in body
    review=subprocess.check_output(["php",ROOT / "tests/guided-setup.php","--review-markup"],text=True)
    assert "data-setup-review" in review
    draft=subprocess.check_output(["php",ROOT / "tests/guided-setup.php","--draft-markup"],text=True)
    assert 'id="itcabmc-first-draft"' in draft
    for label,markup in (("lab",body),("setup",'<div class="wrap itcabmc-admin">'+review+'</div>'),
                         ("draft",'<div class="wrap itcabmc-admin">'+draft+'</div>')):
        for width in (320,390,768,1280):
            status=browser(html,markup,width,js)
            print(label,width,status)
            assert status=='PASS '+str(width),status
    if args.screenshots:
        capture(html, parts[0], args.screenshots)
        capture_decisions(html, args.screenshots)
