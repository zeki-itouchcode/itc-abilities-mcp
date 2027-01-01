"""Offline smoke checks on admin fragments rendered by the disposable lab."""
from html import escape
import os
from pathlib import Path
import subprocess
import tempfile
import re

ROOT = Path(__file__).resolve().parents[1]
LAB = ROOT / "dist/site"
WP = LAB / "wordpress"
assert (WP / ".itc-lab").is_file()
CHROME = os.environ.get("CHROME", "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome")
js = """
(async()=>{
 const $=s=>document.querySelector(s);
 const ensure=(condition,why)=>{ if(!condition) throw Error(why) };
 for(const d of document.querySelectorAll('details'))d.open=true;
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
 }
 if($('#itcabmc-setup')){
   const person=$('#itcabmc-person');
   person.value='Different';
   person.dispatchEvent(new Event('input'));
   ensure($('#itcabmc-presets').hidden && $('#itcabmc-simulator').hidden,'previous user');
   person.value=person.defaultValue;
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
styles = [WP / "wp-admin/css" / f"{n}.min.css" for n in ("common","forms")] + [
    assets / name for name in ("settings.css","work.css","css/guided-setup.css")]
css = "\n".join(path.read_text() for path in styles)
scripts = "\n".join((assets / name).read_text() for name in ("js/guided-setup.js","js/agency.js"))
with tempfile.TemporaryDirectory() as temp:
    html = Path(temp) / "offline.html"
    parts = []
    for name in ("overview","study","review"):
        markup=(LAB / (name+".html")).read_text()
        parts.append(f'<section>{markup}</section>')
    body=''.join(parts)
    assert 'Sharing is off' in body and 'data-itc-agency' in body and 'itcabmc-setup' in body
    frame=("""<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; form-action 'none'"><style>""" +css+"""body{padding:10px;box-sizing:border-box}</style><body class="wp-admin">"""+body+"<script>"+scripts+js+"</script>")
    for width in (320,390,768,1280):
        html.write_text(f'<!doctype html><meta charset="utf-8"><iframe width="{width}" height="850" srcdoc="{escape(frame,quote=True)}"></iframe>')
        result=subprocess.run([CHROME,"--headless","--disable-background-networking","--disable-sync","--no-first-run",
            "--no-default-browser-check","--host-resolver-rules=MAP * ~NOTFOUND","--user-data-dir="+temp+"/profile",
            "--window-size="+str(width)+",860","--virtual-time-budget=5000","--dump-dom",html.as_uri()],
            timeout=40,capture_output=True,check=True)
        status=re.search(r'<title>(.*?)</title>',result.stdout.decode()).group(1)
        print(width,status)
        assert status=='PASS '+str(width),status
