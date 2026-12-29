'use strict';
/* Owned static HTML from the isolated PHP fixture; no CMS/HTTP/database calls. */
const fs = require('fs'), path = require('path'), os = require('os');
const {spawn, spawnSync} = require('child_process');
const chrome = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const php = process.env.PHP_PATH || 'C:/xampp/php/php.exe';
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'zendamu-home-layout-'));
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
let child, ws;
(async function () {
    try {
        const fixture = spawnSync(php, [path.join(__dirname, 'home-ranking-compact.php'), '--html'], {encoding:'utf8'});
        if (fixture.status !== 0 || fixture.stderr) throw new Error(fixture.stderr || 'PHP fixture failed.');
        const file = path.join(temp, 'fixture.html');
        fs.writeFileSync(file, fixture.stdout);
        child = spawn(chrome, ['--headless=new','--disable-gpu','--no-first-run','--no-default-browser-check','--allow-file-access-from-files','--remote-debugging-port=0',`--user-data-dir=${path.join(temp,'profile')}`,'about:blank'], {stdio:'ignore'});
        const portFile = path.join(temp, 'profile', 'DevToolsActivePort');
        for (let i=0;i<100&&!fs.existsSync(portFile);i++) await pause(100);
        if (!fs.existsSync(portFile)) throw new Error('Chrome did not start.');
        const port = fs.readFileSync(portFile,'utf8').split('\n')[0];
        const targets = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
        ws = new WebSocket(targets.find(target=>target.type==='page').webSocketDebuggerUrl);
        await new Promise((resolve,reject)=>{ws.onopen=resolve;ws.onerror=reject;});
        let id=0;const pending=new Map();
        ws.onmessage=event=>{const data=JSON.parse(event.data);if(pending.has(data.id)){const item=pending.get(data.id);pending.delete(data.id);data.error?item.reject(Error(JSON.stringify(data.error))):item.resolve(data.result);}};
        const cdp=(method,params={})=>new Promise((resolve,reject)=>{const current=++id;pending.set(current,{resolve,reject});ws.send(JSON.stringify({id:current,method,params}));});
        const evaluate=async expression=>{const result=await cdp('Runtime.evaluate',{expression,returnByValue:true});if(result.exceptionDetails)throw Error(JSON.stringify(result.exceptionDetails));return result.result.value;};
        await cdp('Page.enable');
        for (const width of [1440,1100,768,390,320]) {
            await cdp('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:false});
            await cdp('Page.navigate',{url:'file:///'+file.replaceAll('\\','/')});
            let title='';
            for(let i=0;i<100;i++){title=await evaluate('document.title');if(/^(PASS|FAIL):/.test(title))break;await pause(50);}
            if(!title.startsWith('PASS:'))throw new Error(title || 'Timed out.');
            console.log(title);
            await evaluate(`document.querySelectorAll('[data-ranking-group]').forEach((group,index)=>group.hidden=index!==0)`);
            const shot=await cdp('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});
            const screenshot=path.join(os.tmpdir(),`zendamu-home-layout-${width}.png`);
            fs.writeFileSync(screenshot,Buffer.from(shot.data,'base64'));
            console.log('Screenshot: '+screenshot);
        }
    } finally {
        if(ws)ws.close();
        if(child&&!child.killed)child.kill();
        await pause(600);
        fs.rmSync(temp,{recursive:true,force:true,maxRetries:5,retryDelay:200});
    }
})().catch(error=>{console.error(error.stack);process.exitCode=1;});