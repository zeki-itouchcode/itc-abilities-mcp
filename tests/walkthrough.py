"""Exercise the local page in headless Chrome with a virtual clock. No server."""
import os
from pathlib import Path
import subprocess
import tempfile
root=Path(__file__).resolve().parents[1]
chrome=os.environ.get('CHROME','/Applications/Google Chrome.app/Contents/MacOS/Google Chrome')
source=(root/'docs/walkthrough.html').read_text()
probe="""<script>
(async()=>{
 const check=(v,msg)=>{if(!v)throw Error(msg)};
 const click=name=>document.getElementById(name).click();
 const image=document.getElementById('shot');
 for(let i=1;i<=4;i++){
   if(!image.complete)await new Promise((ok,fail)=>{image.onload=ok;image.onerror=()=>fail(Error('image load'))});
   check(image.src.endsWith('screenshot-'+i+'.png') && image.naturalWidth>=700,'image '+i);
   check(document.documentElement.scrollWidth<=window.innerWidth,'fit');
   if(i<4)click('next');
 }
 for(let i=0;i<3;i++)click('prev');
 click('play');
 setTimeout(()=>{
   document.title=el('time').textContent==='1:00' && el('play').textContent==='Replay' && image.src.endsWith('4.png')?'PASS':'FAIL timer'
 },61000);
})().catch(err=>document.title='FAIL '+err.message)
</script>"""
with tempfile.TemporaryDirectory() as temp:
    html=Path(temp)/'test.html'
    html.write_text(source.replace('../.wordpress-org/', (root/'.wordpress-org').as_uri()+'/').replace('</html>',probe+'</html>'))
    for width in (390,1280):
        result=subprocess.run([chrome,'--headless','--disable-background-networking','--disable-sync','--no-first-run',
            '--host-resolver-rules=MAP * ~NOTFOUND','--user-data-dir='+temp+'/profile',f'--window-size={width},850',
            '--virtual-time-budget=75000','--dump-dom',html.as_uri()],capture_output=True,timeout=40,check=True)
        assert '<title>PASS</title>' in result.stdout.decode(),result.stdout.decode()[:500]
        print('PASS walkthrough',width)
