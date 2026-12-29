'use strict';
// Actual production script with isolated DOM and deterministic timers; no I/O beyond source read.
const fs = require('fs'), path = require('path'), vm = require('vm'), assert = require('assert');
const source = fs.readFileSync(path.join(__dirname,'../../templates/default/js/home-rankings.js'),'utf8');
let checks = 0;
function check(ok,label) { assert.ok(ok,label);checks++; }
function fixture(count, present=true) {
    const timers=new Map(), events={}, handlers={};let serial=0;
    const control=()=>({disabled:false,addEventListener(type,fn){this[type]=fn;}});
    const previous=control(),next=control(),label={textContent:''};
    const groups=Array.from({length:count},()=>({hidden:false}));
    const root={dataset:{},querySelectorAll(){return groups;},querySelector(selector){return selector.includes('prev')?previous:selector.includes('next')?next:label;},addEventListener(type,fn){handlers[type]=fn;},contains(element){return element===previous||element===next||element===groups[0];}};
    const document={hidden:false,activeElement:null,querySelector(){return present?root:null;},addEventListener(type,fn){events[type]=fn;}};
    const window={setInterval(fn,delay){check(delay===3000,'Exactly three-second interval');timers.set(++serial,fn);return serial;},clearInterval(id){timers.delete(id);}};
    vm.runInNewContext(source,{document,window});
    return {root,groups,previous,next,label,document,events,handlers,timers,tick(){[...timers.values()].forEach(fn=>fn());}};
}
const page=fixture(3);
check(page.label.textContent==='1','Starts at first ranking');
page.tick();check(page.label.textContent==='2','First tick advances');
page.tick();check(page.label.textContent==='3','Second tick advances');
page.tick();check(page.label.textContent==='1','Last loops to first');
for(let i=0;i<12;i++)page.tick();
check(page.label.textContent==='1'&&page.groups.filter(group=>!group.hidden).length===1,'Repeated full loops show exactly one ranking');
page.previous.click();check(page.label.textContent==='3','Manual previous wraps backwards');
page.next.click();check(page.label.textContent==='1','Manual next wraps forwards');
check(page.timers.size===1,'Manual navigation never duplicates timers');
page.document.activeElement=page.groups[0];page.tick();check(page.label.textContent==='1','Keyboard focus prevents disappearing content');
page.document.activeElement=null;page.tick();check(page.label.textContent==='2','Rotation resumes outside panel');
page.document.hidden=true;page.events.visibilitychange();check(page.timers.size===0,'Hidden tab stops timer');
page.document.hidden=false;page.events.visibilitychange();check(page.timers.size===1,'Visible tab restarts one timer');
page.handlers.keydown({target:page.next,key:'ArrowRight',preventDefault(){}});check(page.label.textContent==='3','Keyboard controls remain available');
check(!page.previous.disabled&&!page.next.disabled,'Loop controls stay enabled at ends');
check(fixture(1).timers.size===0,'Single ranking needs no timer');
check(fixture(0).timers.size===0,'Empty panel needs no timer');
check(fixture(0,false).timers.size===0,'Other pages need no timer');
console.log(`PASS: ${checks} homepage ranking rotation checks.`);