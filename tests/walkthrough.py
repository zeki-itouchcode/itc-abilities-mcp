"""Exercise both local walkthroughs in headless Chrome with a virtual clock. No server."""
import os
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
chrome = os.environ.get('CHROME', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome')
source = (root / 'docs/walkthrough.html').read_text()
probe = """<script>
(async()=>{
 const check=(v,msg)=>{if(!v)throw Error(msg)};
 const byId=id=>document.getElementById(id);
 const click=id=>{
   const button=byId(id);
   button.focus();
   check(button.tabIndex===0 && document.activeElement===button,id+' focus');
   button.click();
 };
 const wait=ms=>new Promise(resolve=>setTimeout(resolve,ms));
 const draft=[
   ['Contributor','draft-writer','Leave existing roles unchanged'],
   ['ITC MCP → Overview','Allow assistants to connect on this site','Save connection settings','Load user'],
   ['Create new drafts','Review selection','Create a draft post','Save individual access'],
   ['MCP URL and app instructions','draft-writer','60 seconds','Invalid or expired state','Test AI access','Tools in scope','itcabmc-content/create-draft-post'],
   ['My first MCP draft','Posts → All Posts','Draft'],
   ['ITC MCP → Connections','Require a new sign-in for this connection.','End connection','Other connections']
 ];
 function step(path,index){
   const count=path==='draft'?draft.length:4;
   const label=path+' step '+(index+1);
   check(byId(path).getAttribute('aria-pressed')==='true' &&
         document.querySelectorAll('button[aria-pressed=true]').length===1,label+' selection');
   const visible=[...document.querySelectorAll('article')].filter(a=>a.getClientRects().length);
   check(visible.length===1 && visible[0].parentNode.id===path+'-steps',label+' visibility');
   check(byId('step').textContent==='Step '+(index+1)+' of '+count,label+' counter');
   check(byId('prev').disabled===(index===0) && byId('next').disabled===(index===count-1),label+' controls');
   check(document.documentElement.scrollWidth<=window.innerWidth,label+' width');
   const article=visible[0],image=article.querySelector('img');
   if(path==='draft'){
     check(!image && !article.querySelector('a,button,form'),label+' illustrative only');
     for(const phrase of draft[index])check(article.innerText.includes(phrase),label+' missing '+phrase);
   }else{
     check(image.src.endsWith(index===0?'workshop-editor.png':'screenshot-'+(index+1)+'.png') && image.naturalWidth>=700,label+' image');
     check(image.alt && article.querySelector('a').href===image.src,label+' full image');
     if(index===0)check(article.innerText.includes('Workshop Editor') && image.alt.includes('Workshop Editor'),label+' match example account');
   }
 }
 function atStart(path){
   step(path,0);
   check(byId('play').textContent==='Play 60s' && byId('progress').value===0,path+' did not start paused');
 }
 check(window.innerWidth===Number(location.hash.slice(1)),'unexpected width '+window.innerWidth);
 // Wait for file loads, not asynchronous image decoding outside Chrome's virtual clock.
 if(document.readyState!=='complete')await new Promise(resolve=>window.addEventListener('load',resolve,{once:true}));
 check([...document.images].every(image=>image.complete && image.naturalWidth>=700),'walkthrough screenshots failed to load');
 await wait(1200);
 atStart('draft');
 for(const [path,count] of [['draft',6],['suggestion',4]]){
   click(path);
   atStart(path);
   for(let i=1;i<count;i++){click('next');step(path,i)}
   for(let i=count-2;i>=0;i--){click('prev');step(path,i)}
   click('play');
   await wait(16000);
   click('play');
   step(path,1);
   const elapsed=byId('progress').value;
   await wait(1000);
   check(elapsed===byId('progress').value,path+' pause');
   click('play');
   await wait(45000);
   step(path,count-1);
   check(byId('time').textContent==='1:00' && byId('play').textContent==='Replay',path+' timer');
   click('play');
   step(path,0);
   check(byId('play').textContent==='Pause',path+' replay');
   click('next');
   step(path,1);
   check(byId('play').textContent==='Play',path+' manual pause');
 }
 click('play');
 click('draft');
 await wait(1200);
 atStart('draft');
 click('suggestion');
 atStart('suggestion');
 parent.postMessage('PASS','*');
})().catch(err=>parent.postMessage('FAIL '+err.message,'*'))
</script>"""

with tempfile.TemporaryDirectory() as temp:
    html = Path(temp) / 'test.html'
    html.write_text(source.replace('artwork/', (root/'docs/artwork').as_uri()+'/').replace('../.wordpress-org/', (root / '.wordpress-org').as_uri() + '/')
                    .replace('</html>', probe + '</html>'))
    # Chrome enforces a minimum outer window width of 500px on macOS.
    wrapper = Path(temp) / 'frame.html'
    for width in (320, 390, 768, 1280):
        wrapper.write_text(f"""<!doctype html><title>Pending</title>
            <script>onmessage=event=>document.title=event.data</script>
            <iframe src="test.html#{width}" width="{width}" height="850"></iframe>""")
        result = subprocess.run([
            chrome, '--headless', '--disable-background-networking', '--disable-sync', '--no-first-run',
            '--host-resolver-rules=MAP * ~NOTFOUND', '--user-data-dir=' + temp + '/profile',
            '--window-size=1360,1050', '--virtual-time-budget=140000', '--dump-dom', wrapper.as_uri()
        ], capture_output=True, timeout=40, check=True)
        assert '<title>PASS</title>' in result.stdout.decode(), result.stdout.decode()[:500]
        print('PASS both walkthroughs at', width, 'CSS pixels')
