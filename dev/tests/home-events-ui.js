'use strict';
const fs = require('fs'), vm = require('vm'), assert = require('assert');
const source = fs.readFileSync(require('path').join(__dirname, '../../templates/default/js/event-calendar.js'), 'utf8');
const origin = Date.parse('2026-10-04T15:00:00Z');
let elapsed = 0, mode = 'ok', checks = 0, requests = 0, responseData;
const intervals = [], handlers = {}, timers = [], order = [];
function check(ok, message) { assert(ok, message);checks++; }
function control() { let value = ''; return {hidden: true, writes: 0, get textContent(){return value;},set textContent(next){value=next;this.writes++;},listeners: {}, addEventListener(name, callback) {this.listeners[name] = callback;}}; }
function card(name, delay) {
    const children = {'[data-event-active]':control(), '[data-event-label]':control(), '[data-event-countdown]':control(), '[data-event-time]':control()};
    return {name, children, dataset:{eventKey:JSON.stringify([name, 'event', ['12:01','13:00']]), eventAt:String(origin + delay), eventLast:String(origin - 86400000)},
        classList:{toggle(name, value){this[name] = value;}}, querySelector(selector){return children[selector];}};
}
const cards = [card('First',60000),card('Second',120000),card('Third',180000),card('Fourth',240000),card('Fifth',300000)];
const pager = control(), prev = control(), next = control(), pageLabel = control();
const grid = {appendChild(node){const index = order.indexOf(node);if(index >= 0)order.splice(index,1);order.push(node);}};
const elements = {'#gb-home-events':grid,'.gb-events-pager':pager,'[data-event-prev]':prev,'[data-event-next]':next,'[data-event-page]':pageLabel};
const root = {dataset:{homeEvents:'',pageSize:'2',serverNow:String(origin),eventZone:'America/Argentina/Buenos_Aires',eventEndpoint:'/api/v1/events?limit=100',eventActiveSeconds:'300',eventStartLabel:'Comienza en',eventEndLabel:'Finaliza en'},
    querySelectorAll(selector){return selector === 'a[data-event-filter]' ? [] : cards;},querySelector(selector){return elements[selector] || null;},addEventListener(){}};
const document = {hidden:false,querySelector(){return root;},getElementById(){return null;},addEventListener(name,fn){handlers[name] = fn;}};
const window = {performance:{now(){return elapsed;}},setInterval(fn,ms){intervals.push({fn,ms,active:true});return intervals.length;},clearInterval(id){intervals[id-1].active=false;},setTimeout(fn,ms){timers.push({fn,ms});return timers.length;},clearTimeout(){},
    AbortController:class {constructor(){this.signal={};}abort(){if(this.signal.onabort)this.signal.onabort();}},
    async fetch(url, options) {
        requests++;
        if(mode === 'offline')throw new Error('Offline');
        if(mode === 'hang')await new Promise((resolve,reject)=>{options.signal.onabort=()=>reject(new Error('Timeout'));});
        return {ok:true,json:async()=>({data:responseData})};
    }};
class SkewedDate extends Date {static now(){return origin + 172800000;}}
const tick = ()=>intervals.find(timer=>timer.ms === 1000).fn();
const poll = ()=>intervals.find(timer=>timer.ms === 30000).fn();
const flush = ()=>new Promise(resolve=>setImmediate(resolve));
function visible(){return order.filter(card=>!card.hidden).map(card=>card.name).join(',');}
function snapshot(){responseData={server_now:new Date(origin+elapsed).toISOString(),active_window_seconds:300,events:cards.map(card=>({name:card.name,category:'event',times:['12:01','13:00'],last_at:new Date(origin-86400000).toISOString(),next_at:new Date(origin+3600000).toISOString()}))};}
(async()=>{
    vm.runInNewContext(source,{window,document,Date:SkewedDate,Intl});
    check(visible()==='First,Second' && !pager.hidden && prev.disabled && !next.disabled,'First page is bounded and controls reflect boundaries');
    check(cards[0].children['[data-event-countdown]'].textContent==='00:01:00','Homepage ignores incorrect device clock');
    check(cards[0].children['[data-event-time]'].textContent==='12:01','Schedule uses configured server timezone');
    const labelWrites=cards[0].children['[data-event-label]'].writes,timeWrites=cards[0].children['[data-event-time]'].writes,countdownWrites=cards[0].children['[data-event-countdown]'].writes;
    tick();check(cards[0].children['[data-event-countdown]'].writes===countdownWrites,'Repeated renders within the same second do not rewrite countdown text');
    elapsed=1000;tick();check(cards[0].children['[data-event-label]'].writes===labelWrites&&cards[0].children['[data-event-time]'].writes===timeWrites&&cards[0].children['[data-event-countdown]'].writes===countdownWrites+1,'Second ticks update changing countdowns without rebuilding unchanged labels or schedule times');
    next.listeners.click();check(visible()==='Third,Fourth'&&pageLabel.textContent==='2','Next page shows the following group');
    next.listeners.click();next.listeners.click();check(visible()==='Fifth'&&next.disabled&&pageLabel.textContent==='3','Final partial page does not overflow');
    prev.listeners.click();check(visible()==='Third,Fourth','Previous returns to the prior group');
    mode='offline';elapsed=60000;tick();await flush();
    check(cards[0].classList['ev-active']&&!cards[0].children['[data-event-active]'].hidden,'Scheduled start becomes active even during network failure');
    check(cards[0].children['[data-event-countdown]'].textContent==='00:05:00'&&cards[0].children['[data-event-label]'].textContent==='Finaliza en','Active event counts down to expiry with translated labels');
    check(pageLabel.textContent==='2','Refresh preserves selected event page');
    tick();await flush();check(requests===1,'Failed requests are not repeated every second');
    elapsed=360000;tick();await flush();check(!cards[0].classList['ev-active']&&cards[0].children['[data-event-countdown]'].textContent==='--:--:--','Expired schedules do not freeze at a misleading zero');
    mode='ok';snapshot();poll();await flush();check(cards[0].children['[data-event-countdown]'].textContent==='00:54:00','Recovery restores future countdown');
    document.hidden=true;handlers.visibilitychange();const count=requests;poll();tick();await flush();check(requests===count,'Background tabs suspend requests');
    check(intervals.every(timer=>!timer.active),'Background tabs stop both interval timers');
    document.hidden=false;handlers.visibilitychange();await flush();check(requests===count+1,'Returning to the page refreshes its schedule');
    check(intervals.filter(timer=>timer.active).length===2,'Returning to the page does not duplicate timers');
    mode='hang';poll();poll();const hanging=requests;timers.at(-1).fn();await flush();
    mode='ok';poll();await flush();check(requests===hanging+1,'Timed-out request unlocks subsequent polling');
    responseData.events[4].last_at=new Date(origin+elapsed-1000).toISOString();poll();await flush();
    prev.listeners.click();check(visible().startsWith('Fifth'),'Currently active events sort before upcoming events');
    console.log(`PASS: ${checks} homepage event checks, including clock skew, paging, outages and timeout recovery.`);
})().catch(error=>{console.error(error);process.exitCode=1;});
