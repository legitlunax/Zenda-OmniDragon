'use strict';
/* Isolated static HTTP server + fresh Chrome profile. Never serves PHP/config/player data.
 * No dependencies beyond Node and installed Chrome. CDP is local to this owned process.
 */
const fs = require('fs'), path = require('path'), os = require('os'), http = require('http');
const {spawn} = require('child_process');
const root = path.resolve(__dirname, '../..');
const chrome = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'zendamu-frames-'));
const paletteIds = JSON.parse(fs.readFileSync(path.join(root, 'templates/default/css/palettes.json'))).map(p => p.id);
const sheets = ['vendor/bootstrap-3.4.1.css','muex-theme.css','modules.css','global-blue.css','footer-blue.css','navigation.css','navbar-extras.css','auth-gaming.css','item-market.css','characterpanel.css','character-armory.css','character-exchange.css','guilds.css','newrankings.css','commerce.css','workshop.css','lottery.css','player-profile.css','profile-rankings.css','components/usercp-myaccount.css','components/home-events.css','components/home-news.css','components/home-rankings.css','components/home-systems.css','site-experience.css','components/containers.css'];
const html = `<!doctype html><html data-theme-color="blue"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">${sheets.map(s=>`<link rel="stylesheet" href="/templates/default/css/${s}">`).join('')}<link id="mu-palette-stylesheet" rel="stylesheet" href="/templates/default/css/palettes/blue.css"><style>
body{overflow-x:visible}main{max-width:1100px;margin:24px auto;padding:16px}.fixture-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px}.fixture-grid>section{min-width:0;padding:20px;margin:0;border-radius:12px}h2{font-size:16px}button{font:inherit}.fixture-grid input{max-width:100%}.fixture-actions{display:flex;gap:14px;flex-wrap:wrap;margin:20px 0}.fixture-grid .gb-home-card{overflow:hidden}.fixture-grid .mu-item-card{width:auto;max-width:100%}.fixture-art{background-image:linear-gradient(120deg,rgba(31,58,80,.8),rgba(7,14,24,.9))}.fixture-grid .commerce-product-inner{padding:20px}.fixture-grid .pr-achievements{padding:20px}.fixture-grid .pp-identity-card{padding:20px;min-height:180px}.fixture-menu{position:relative}.fixture-menu .dropdown-menu{display:block;position:absolute;top:100%;left:0}.fixture-menu{margin-bottom:130px}.fixture-hidden{display:none}dialog{max-width:90vw}.fixture-grid .mu-frame-panel{padding:16px}@media(max-width:650px){.fixture-grid{grid-template-columns:1fr}main{margin:10px auto;padding:12px}}
.fixture-grid .commerce-product-inner{height:auto;min-height:80px}.fixture-grid .workshop-panel{padding:16px;min-height:60px}.fixture-grid .armory-slot{height:72px;min-height:72px;margin-top:16px}.fixture-grid .exchange-card{padding:16px}.fixture-grid .dropdown-menu{background:var(--gb-panel)}.fixture-grid .dropdown-menu a{color:var(--gb-text)}
</style></head><body class="muex-body"><nav id="muex-navbar"><div class="muex-navbar-inner"><a href="#fixture-main">ZendaMu</a><div class="mu-color-picker"><select id="mu-template-color">${paletteIds.map(id=>`<option value="${id}">${id}</option>`).join('')}</select></div><button class="muex-btn" id="nav-click">Menú</button></div></nav>
<main id="fixture-main"><div class="fixture-actions"><button id="click" class="btn btn-primary">Acción</button><button id="disabled" class="btn btn-primary" disabled>Deshabilitado</button><button class="btn btn-danger" id="danger">Eliminar</button><button id="open-modal" class="btn btn-default">Modal</button><a href="#fixture-main" class="mu-frame-control" id="selected" aria-current="page">Seleccionado</a></div>
<div class="fixture-grid">
<section class="gb-home-card fixture-art" id="home"><header><h2>Noticias / Inicio</h2></header><a class="gb-news-story" href="#fixture-main">Noticia de prueba</a><div class="gb-events-card gb-home-card" id="events"><h2>Eventos</h2><p>Horario de invasiones</p></div></section>
<section class="page-content" id="forms"><h2>Formularios</h2><input id="field" class="form-control" aria-label="Nombre" value="Guerrero"><input id="invalid" class="form-control" aria-invalid="true" aria-label="Error"><div class="has-success"><input id="success" class="form-control" aria-label="Correcto"></div><select class="form-control"><option>Servidor</option></select><div class="zauth-control"><i>+</i><input aria-label="Cuenta"></div></section>
<section class="nr-table-shell" id="ranking"><h2>Rankings</h2><table class="table"><thead><tr><th>Nombre</th><th>Nivel</th></tr></thead><tbody><tr><td>Héroe</td><td>400</td></tr></tbody></table><ul class="pagination"><li><a href="#fixture-main">1</a></li><li><a href="#fixture-main">2</a></li></ul></section>
<section class="mu-frame-panel" id="shop"><h2>Tienda / Mercado / Forja</h2><article class="mu-item-card" id="item">Objeto de prueba</article><article class="exchange-card" id="exchange">Personaje a la venta</article><div class="commerce-product-inner" id="tier">Producto VIP</div><div class="workshop-panel" id="forge">Receta</div></section>
<section class="wg-card" id="guild"><h2>Guilds</h2><div class="wg-message">Mensaje</div><div class="wg-success" id="guild-success">Operación correcta</div><div class="armory-slot is-excellent" id="quality">Excellent</div></section>
<section class="ma-panel" id="account"><h2>Panel de usuario</h2><div class="mu-usercp-card" id="user-card">Personaje</div><div class="pp-identity-card" id="identity">Perfil</div><section class="pr-achievements" id="achievements">Logros</section></section>
<section class="mu-frame-panel fixture-menu"><h2>Desplegable</h2><button class="btn" id="menu-toggle">Abrir/cerrar</button><ul class="dropdown-menu" id="menu"><li><a id="menu-link" href="#fixture-main">Destino</a></li></ul></section>
<section class="lottery-card" id="lottery"><h2>Lotería / Footer</h2><footer class="zf"><div class="zf-brand" id="footer">ZendaMu</div></footer></section>
</div></main><dialog class="exchange-dialog" id="modal"><h2>Confirmación</h2><button id="modal-action" class="btn btn-primary">Confirmar</button><button id="close-modal" class="btn">Cerrar</button></dialog>
<script src="/templates/default/js/preferences.js" data-scope="/isolated-frames/" data-colors='${JSON.stringify(paletteIds)}' data-palette-base="/templates/default/css/palettes/" data-palette-version="fixture"></script><script>
window.clicks=0;document.querySelector('#click').onclick=()=>window.clicks++;
document.querySelector('#open-modal').onclick=()=>document.querySelector('#modal').showModal();document.querySelector('#close-modal').onclick=()=>document.querySelector('#modal').close();document.querySelector('#modal-action').onclick=()=>window.clicks++;
document.querySelector('#menu-toggle').onclick=()=>document.querySelector('#menu').hidden=!document.querySelector('#menu').hidden;
</script></body></html>`;
let child, server, ws, checks=0;
const check=(ok,label)=>{if(!ok)throw new Error(label);checks++;};
const pause=ms=>new Promise(r=>setTimeout(r,ms));
(async()=>{
 try {
  server=http.createServer((req,res)=>{
   const url=new URL(req.url,'http://localhost');
   if(url.pathname==='/fixture'){res.setHeader('Content-Type','text/html');return res.end(html);}
   if(url.pathname==='/preferences'){res.setHeader('Content-Type','text/html');return res.end(fs.readFileSync(path.join(root,'dev/tests/preferences.html'),'utf8').replaceAll('../../templates/','/templates/'));}
   if(!/^\/templates\/default\/(css|js)\/[a-zA-Z0-9_./-]+\.(css|js)$/.test(url.pathname)||url.pathname.includes('..')){res.writeHead(404);return res.end();}
   const file=path.join(root,url.pathname);if(!fs.existsSync(file)){res.writeHead(404);return res.end();}
   res.setHeader('Content-Type',file.endsWith('.css')?'text/css':'application/javascript');res.end(fs.readFileSync(file));
  });
  await new Promise(r=>server.listen(0,'127.0.0.1',r));const base=`http://127.0.0.1:${server.address().port}`;
  child=spawn(chrome,['--headless=new','--disable-gpu','--no-first-run','--no-default-browser-check','--remote-debugging-port=0',`--user-data-dir=${temp}`,'about:blank'],{stdio:'ignore'});
  const portFile=path.join(temp,'DevToolsActivePort');for(let i=0;i<100&&!fs.existsSync(portFile);i++)await pause(100);
  check(fs.existsSync(portFile),'Chrome debug port');const port=fs.readFileSync(portFile,'utf8').split('\n')[0];
  const targets=await(await fetch(`http://127.0.0.1:${port}/json/list`)).json();const target=targets.find(t=>t.type==='page');
  ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j;});
  let id=0;const pending=new Map();ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id&&pending.has(m.id)){const p=pending.get(m.id);pending.delete(m.id);m.error?p.reject(new Error(JSON.stringify(m.error))):p.resolve(m.result);}};
  const cdp=(method,params={})=>new Promise((resolve,reject)=>{const n=++id;pending.set(n,{resolve,reject});ws.send(JSON.stringify({id:n,method,params}));});
  const evaluate=async expression=>{const r=await cdp('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw new Error(JSON.stringify(r.exceptionDetails));return r.result.value;};
  const waitFor=async expression=>{for(let i=0;i<80;i++){if(await evaluate(expression))return;await pause(60);}throw new Error('Timed out: '+expression);};
  await cdp('Page.enable');await cdp('Runtime.enable');
  const click=async selector=>{const b=await evaluate(`(()=>{const e=document.querySelector(${JSON.stringify(selector)});e.scrollIntoView({block:'center'});const r=e.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()`);await cdp('Input.dispatchMouseEvent',{type:'mousePressed',button:'left',clickCount:1,...b});await cdp('Input.dispatchMouseEvent',{type:'mouseReleased',button:'left',clickCount:1,...b});};
  const starts=new Set();
  for(const width of [1440,390,320]){
   await cdp('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});
   await cdp('Page.navigate',{url:base+'/fixture'});await waitFor(`document.readyState==='complete'&&!!document.querySelector('#field')`);
   for(const palette of paletteIds){
    await evaluate(`(()=>{const p=document.querySelector('#mu-template-color');p.value='${palette}';p.dispatchEvent(new Event('change'))})()`);
    await waitFor(`document.documentElement.dataset.themeColor==='${palette}'&&document.querySelector('#mu-palette-stylesheet').sheet&&document.querySelector('#mu-palette-stylesheet').sheet.cssRules[0].selectorText.includes('"${palette}"')&&getComputedStyle(document.documentElement).getPropertyValue('--theme-frame-start').trim()!==''`);
    await pause(100);
    const report=await evaluate(`(()=>{const ids=['home','events','forms','ranking','shop','item','exchange','forge','guild','account','lottery','footer'];const frames=ids.map(id=>{const e=document.getElementById(id),s=getComputedStyle(e),p=getComputedStyle(e,id==='events'?'::after':'::before');return {id,gradient:p.backgroundImage,events:p.pointerEvents,shadow:s.boxShadow,radius:p.borderRadius}});return {frames,overflow:document.documentElement.scrollWidth>innerWidth,saved:JSON.parse(localStorage.getItem('mu.preferences:/isolated-frames/')).color,quality:getComputedStyle(document.getElementById('quality')).borderColor,error:getComputedStyle(document.getElementById('invalid')).borderColor,success:getComputedStyle(document.getElementById('success')).borderColor,disabled:getComputedStyle(document.getElementById('disabled')).boxShadow,art:getComputedStyle(document.getElementById('home')).backgroundImage,overlay:getComputedStyle(document.getElementById('identity'),'::before').height,root:getComputedStyle(document.documentElement).getPropertyValue('--theme-frame-start')}})()`);
    check(!report.overflow,`${palette}/${width}: overflow`);check(report.saved===palette,`${palette}: persistence`);
    if(width===1440)starts.add(report.root);
    for(const frame of report.frames){check(frame.gradient.includes('linear-gradient'),`${palette}/${width}/${frame.id}: gradient`);check(frame.events==='none',`${frame.id}: click interception`);}
    check(report.disabled==='none',`${palette}: disabled glow (${report.disabled})`);check(report.error!==report.success,`${palette}: semantic states`);check(report.overlay==='150px','Profile artwork pseudo preserved');check(report.art.includes('gradient'),'Background preserved');
    await evaluate(`document.getElementById('field').focus()`);check(await evaluate(`getComputedStyle(document.getElementById('field')).borderColor!==getComputedStyle(document.getElementById('invalid')).borderColor`),'Focus does not erase error');
    await cdp('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});await cdp('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});check(await evaluate(`document.activeElement.matches(':focus-visible')&&parseFloat(getComputedStyle(document.activeElement).outlineWidth)>=2`),'Keyboard focus remains visible');
   }
   await click('#click');check(await evaluate('window.clicks===1'),'Actual pointer click through frame');
   await click('#open-modal');check(await evaluate(`document.querySelector('#modal').open`),'Modal opens');await click('#modal-action');check(await evaluate('window.clicks===2'),'Modal frame permits click');
   await cdp('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await cdp('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});check(await evaluate(`!document.querySelector('#modal').open`),'Escape closes modal');
   await evaluate(`document.querySelector('#menu').hidden=false`);await click('#menu-link');check(await evaluate(`location.hash==='#fixture-main'`),'Dropdown link remains clickable');
   await cdp('Page.reload');await waitFor(`document.readyState==='complete'&&document.documentElement.dataset.themeColor==='navy'`);check(await evaluate(`document.getElementById('mu-template-color').value==='navy'`),'Reload restores existing preference');
   await evaluate(`(()=>{const key='mu.preferences:/isolated-frames/';localStorage.setItem(key,JSON.stringify({color:'red',accounts:[]}));dispatchEvent(new StorageEvent('storage',{key}))})()`);await waitFor(`document.getElementById('mu-palette-stylesheet').sheet.cssRules[0].selectorText.includes('"red"')&&document.documentElement.dataset.themeColor==='red'`);check(await evaluate(`document.querySelector('#mu-template-color').value==='red'`),'Cross-tab palette event works without login form');
   await cdp('Emulation.setEmulatedMedia',{features:[{name:'prefers-reduced-motion',value:'reduce'}]});check(await evaluate(`parseFloat(getComputedStyle(document.getElementById('home')).transitionDuration)<=0.00001`),'Reduced motion');await cdp('Emulation.setEmulatedMedia',{features:[]});
   console.log(`PASS: nine palettes at ${width}px, components, controls, persistence, modal and pointer checks.`);
   await evaluate(`scrollTo(0,0)`);const screenshot=await cdp('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});fs.writeFileSync(path.join(os.tmpdir(),`zendamu-frames-${width}.png`),Buffer.from(screenshot.data,'base64'));
  }
  check(starts.size===9,'All palette border hues are distinct');
  await cdp('Page.navigate',{url:base+'/preferences'});await waitFor(`document.title.startsWith('PASS:')||document.title.startsWith('FAIL:')`);const title=await evaluate('document.title');check(title.startsWith('PASS:'),title);console.log(title);
  console.log(`PASS: ${checks} isolated browser checks. No CMS bootstrap, SQL or real accounts.`);
 } finally {
  if(ws)ws.close();if(child&&!child.killed)child.kill();if(server)await new Promise(r=>server.close(r));await pause(500);
  try{fs.rmSync(temp,{recursive:true,force:true,maxRetries:5,retryDelay:200});}catch(e){console.error('Temporary Chrome profile cleanup failed: '+temp);}
 }
})().catch(e=>{console.error(e.stack);process.exitCode=1;});