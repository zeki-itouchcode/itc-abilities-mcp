"""Replay failed HTTP responses in Chrome using the disposable MySQL lab's actual forms."""
from pathlib import Path
import os
import subprocess
import sys

lab = Path(sys.argv[1]).resolve()
if lab.parent != Path("/private/tmp") or not lab.name.startswith("itc-mysql.") or not (lab / "wordpress/.itc-lab").is_file():
    raise SystemExit("Use the disposable MySQL test runner")
chrome = os.environ.get("CHROME", "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome")
js = (lab / "wordpress/wp-content/plugins/itc-abilities-mcp/assets/settings.js").read_text()
probe = """
(async () => {
    const form = document.querySelector('[data-access-editor]');
    const role = form.dataset.accessEditor === 'role';
    const status = form.querySelector('[data-save-status]');
    const warning = form.querySelector('.notice-warning');
    const problem = role ? 'options table' : 'usermeta tables';
    if (!warning.innerText.includes(problem) || !warning.innerText.includes('InnoDB')) throw Error('missing warning');
    for (const [code, message] of [[422,'storage'], [409,'conflict'], [500,'error']]) {
        let calls = 0;
        window.fetch = async (url, opts) => {
            if (opts.method === 'POST' && opts.body.get('baseline')) calls++;
            return {status:code, ok:false, url};
        };
        form.dispatchEvent(new Event('submit', {bubbles:true, cancelable:true}));
        await new Promise(resolve => setTimeout(resolve, 0));
        if (calls !== 1 || form.inert || !status.innerText || status.innerText !== form.dataset[message]) throw Error('wrong status ' + code);
        if (code === 422 && status.innerText !== warning.innerText) throw Error('storage explanation');
        if (code === 409 && !status.innerText.includes('changed')) throw Error('conflict explanation');
        if (code === 500 && !status.innerText.includes('Could not confirm')) throw Error('write failure explanation');
    }
    document.title = 'PASS';
})().catch(err => document.title = 'FAIL ' + err.message);
"""
for editor in ("role", "user"):
    markup = (lab / (editor + ".html")).read_text()
    page = lab / "errors.html"
    page.write_text("""<!doctype html><meta charset="utf-8"><title>Pending</title>
        <meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline'; form-action 'none'">
        <body><div id="itcabmc-connections"></div>""" + markup + "<script>" + js + "\n" + probe + "</script>")
    result = subprocess.run([chrome, "--headless", "--no-first-run", "--disable-sync", "--disable-background-networking",
                             "--host-resolver-rules=MAP * ~NOTFOUND", "--user-data-dir=" + str(lab / ("profile-" + editor)),
                             "--virtual-time-budget=3000", "--dump-dom", page.as_uri()],
                            timeout=40, capture_output=True)
    if result.returncode:
        raise SystemExit(editor + " Chrome failed " + result.stderr.decode()[-900:])
    if b"<title>PASS</title>" not in result.stdout:
        raise SystemExit(editor + " editor failed " + result.stdout.decode().split("</title>")[0][:160])
    print("PASS Chrome", editor, "editor distinguishes unsupported tables, stale forms and failed saves.")
