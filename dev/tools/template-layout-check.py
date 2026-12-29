"""Read-only public page snapshots for template cleanup verification."""
from pathlib import Path
from urllib.request import urlopen
import json
import re

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / 'dev/artifacts/template-cleanup'
OUT.mkdir(parents=True, exist_ok=True)
ROUTES = ['', 'news/', 'info/', 'downloads/', 'login/', 'register/',
          'forgotpassword/', 'events/', 'newrankings/', 'rankings/hall-of-honor/',
          'castlesiege/', 'tos/', 'privacy/', 'refunds/', 'rules/', 'contact/',
          'ayuda/', 'changelogs/']
for index, route in enumerate(ROUTES):
    with urlopen('http://localhost/' + route, timeout=15) as response:
        markup = response.read().decode('utf-8')
    markup = re.sub(r'<script\b[^>]*>.*?</script\s*>', '', markup, flags=re.I | re.S)
    markup = markup.replace('<head>', '<head><base href="http://localhost/">')
    (OUT / f'page-{index}.html').write_text(markup, encoding='utf-8')

markup = '''<!doctype html><meta charset="utf-8"><pre id="result">RUNNING</pre><script>
(async()=>{const snapshots={};const routes=ROUTES;
for(const width of [1440,390])for(let i=0;i<routes.length;i++){
 const frame=document.createElement('iframe');frame.width=width;frame.height=1100;
 const loaded=new Promise(resolve=>frame.onload=resolve);frame.src='page-'+i+'.html';document.body.append(frame);await loaded;await frame.contentDocument.fonts.ready;
 const props=['display','position','width','height','margin','padding','font-family','font-size','font-weight','line-height','color','background-color','background-image','border','border-radius','box-shadow','grid-template-columns','gap','justify-content','align-items','opacity','visibility','transform'];
 snapshots[width+':'+routes[i]]=[...frame.contentDocument.querySelectorAll('body,body *')].map(el=>{const style=frame.contentWindow.getComputedStyle(el);return [el.tagName,el.className,...props.map(p=>style.getPropertyValue(p))];});frame.remove();
}document.getElementById('result').textContent=JSON.stringify(snapshots);})();</script>'''
(OUT / 'layout-check.html').write_text(markup.replace('ROUTES', json.dumps(ROUTES)), encoding='utf-8')
print('Captured 18 public pages for before/after desktop and mobile checks.')
