'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
const source = fs.readFileSync(path.join(__dirname, '../../admincp/js/configuration.js'), 'utf8');
let checks = 0;
function check(condition, label) { if (!condition) throw new Error('FAIL: ' + label); checks++; }
function node(extra) {
    const listeners = {}, attributes = {}, classes = new Set();
    return Object.assign({name:'setting', type:'text', value:'', textContent:'', hidden:false,
        classList:{contains:name=>classes.has(name),add:name=>classes.add(name),toggle:name=>{if(classes.has(name)){classes.delete(name);return false;}classes.add(name);return true;}}, addEventListener:(name,fn)=>{listeners[name]=fn;},
        fire:(name,event={})=>{if(listeners[name])listeners[name](Object.assign({target:{classList:{contains:()=>false}}},event));},
        setAttribute:(name,value)=>{attributes[name]=value;}, getAttribute:name=>attributes[name]||null,
        hasAttribute:name=>Object.prototype.hasOwnProperty.call(attributes,name), removeAttribute:name=>{delete attributes[name];},
        querySelector:()=>null, querySelectorAll:()=>[], attributes}, extra||{});
}
function setup() {
    const filter=node(), help=node(), body=node(), notes=[node({textContent:'Optional description'})], type=node({value:'internal'}), internal=node(), external=node(), button=node({disabled:false});
    const form=node({querySelector:selector=>selector==='[data-admin-link-type]'?type:null,
        querySelectorAll:selector=>selector==='[data-admin-link-internal]'?[internal]:selector==='[data-admin-link-external]'?[external]:selector==='button[type="submit"]'?[button]:[]});
    const options=Array.from({length:20},(_,index)=>node({textContent:'Choice '+index,selected:index===0}));
    const inserted=[],select=node({options,name:'currency',multiple:false,parentNode:{insertBefore:element=>inserted.push(element)}});
    const rows=[node({textContent:'Password setting',querySelector:()=>node(),querySelectorAll:()=>[node({name:'password',type:'password',value:'not-searchable-secret'})]}),node({textContent:'Daily rewards',querySelector:()=>node(),querySelectorAll:()=>[node({name:'reward_coins',value:'2'})]})];
    const documentEvents={},windowEvents={},timeouts=[];
    const document={body,getElementById:id=>id==='admin-config-filter'?filter:id==='admin-help-toggle'?help:null,
        querySelectorAll:selector=>selector==='form'?[form]:selector==='select'?[select]:selector.indexOf('h1 + p')!==-1?notes:selector==='form[aria-busy]'?(form.hasAttribute('aria-busy')?[form]:[]):rows,
        createElement:()=>node(),addEventListener:(name,fn)=>{documentEvents[name]=fn;}};
    let confirmAllowed=true;
    const window={confirm:()=>confirmAllowed,setTimeout:fn=>timeouts.push(fn),addEventListener:(name,fn)=>{windowEvents[name]=fn;}};
    vm.runInNewContext(source,{document,window});
    return {filter,help,body,notes,type,internal,external,form,button,select,rows,inserted,documentEvents,windowEvents,
        timers:()=>{while(timeouts.length)timeouts.shift()();},confirm:value=>{confirmAllowed=value;}};
}
let ui=setup();
check(!ui.body.classList.contains('admin-show-help')&&ui.notes[0].classList.contains('admin-page-help'),'Optional descriptions start compact.');
ui.help.fire('click');check(ui.body.classList.contains('admin-show-help')&&ui.help.getAttribute('aria-pressed')==='true'&&ui.help.textContent==='Hide help','Show help reveals descriptions with an accessible toggle.');
ui.help.fire('click');check(!ui.body.classList.contains('admin-show-help')&&ui.help.textContent==='Show help','Help can be hidden again.');
check(!ui.internal.hidden&&ui.external.hidden,'Internal and external URL fields follow the chosen link type.');
ui.type.value='external';ui.form.fire('change');check(ui.internal.hidden&&!ui.external.hidden,'Changing link type updates its visible controls.');
check(ui.inserted.length===1&&ui.inserted[0].type==='search','Long option lists gain a search field.');
ui.inserted[0].value='Choice 19';ui.inserted[0].fire('input');
check(ui.select.options[1].hidden&&!ui.select.options[19].hidden&&!ui.select.options[0].hidden,'Option search retains the current selected value.');
ui.documentEvents['admin:controls-changed']();check(ui.inserted.length===1,'Dynamic controls do not duplicate existing search inputs.');
ui.filter.value='reward';ui.filter.fire('input');check(ui.rows[0].hidden&&!ui.rows[1].hidden,'Setting search works on configuration rows with header cells.');
ui.filter.value='not-searchable-secret';ui.filter.fire('input');check(ui.rows[0].hidden,'Setting search never searches credential values.');
ui.filter.value='';ui.filter.fire('input');check(!ui.rows[0].hidden&&!ui.rows[1].hidden,'Clearing the setting filter restores rows.');
let prevented=false;ui.windowEvents.beforeunload({preventDefault:()=>{prevented=true;}});check(prevented,'Changed configuration warns before leaving.');
ui=setup();prevented=false;ui.form.fire('input',{target:{classList:{contains:name=>name==='admin-config-option-filter'}}});ui.windowEvents.beforeunload({preventDefault:()=>{prevented=true;}});check(!prevented,'Searching choices alone does not mark configuration dirty.');
ui.form.setAttribute('data-confirm','Delete?');ui.confirm(false);prevented=false;ui.form.fire('submit',{preventDefault:()=>{prevented=true;}});check(prevented&&!ui.button.disabled,'Canceled confirmation leaves the form available.');
ui.confirm(true);ui.form.fire('submit');ui.timers();check(ui.button.disabled&&ui.form.getAttribute('aria-busy')==='true','Submitted forms prevent duplicate clicks.');
prevented=false;ui.form.fire('submit',{preventDefault:()=>{prevented=true;}});check(prevented,'Duplicate submission is rejected.');
ui.windowEvents.pageshow();check(!ui.button.disabled&&!ui.form.hasAttribute('aria-busy'),'Browser back navigation restores controls.');
ui=setup();ui.form.fire('submit',{defaultPrevented:true});ui.timers();check(!ui.button.disabled&&!ui.form.hasAttribute('aria-busy'),'Validation canceled by another handler never freezes the form.');

// Schema-driven conditional visibility, bitmask sum, slider sync, and preset loader checks
(function testSchemaDrivenUi() {
    const depSwitch = node({name:'drop_system_enabled', value:'0'});
    const depTarget = node({hidden:false});
    depTarget.setAttribute('data-depends-on-field', 'drop_system_enabled');
    depTarget.setAttribute('data-depends-on-operator', '==');
    depTarget.setAttribute('data-depends-on-value', '1');

    const bit1 = node({checked:true}), bit2 = node({checked:true}), bit4 = node({checked:false});
    bit1.setAttribute('data-bitmask-bit', '1');
    bit2.setAttribute('data-bitmask-bit', '2');
    bit4.setAttribute('data-bitmask-bit', '4');
    const bitOut = node({textContent:''}), bitCount = node({textContent:''});
    const bitGroup = node({
        querySelectorAll: sel => sel === '[data-bitmask-bit]' ? [bit1, bit2, bit4] : [],
        querySelector: sel => sel.indexOf('data-bitmask-output') !== -1 ? bitOut : sel.indexOf('data-bitmask-count') !== -1 ? bitCount : null
    });
    bitGroup.setAttribute('data-bitmask-group', 'moderator_permission_mask');

    const slider = node({value:'100'}), numBox = node({value:'100'});
    const rangeWrap = node({
        querySelector: sel => sel === '[data-range-slider]' ? slider : sel === '[data-range-number]' ? numBox : null
    });

    const expControl = node({name:'server_exp_rate', value:'100'});
    const schemaForm = node({
        querySelector: sel => sel === '[name="drop_system_enabled"]' ? depSwitch
            : sel === '[name="server_exp_rate"]' ? expControl
            : sel === '[data-range-slider="server_exp_rate"]' ? slider
            : sel === '[data-bitmask-group="moderator_permission_mask"]' ? bitGroup
            : null,
        querySelectorAll: sel => sel === '[data-depends-on-field]' ? [depTarget]
            : sel === '[data-bitmask-group]' ? [bitGroup]
            : sel === '[data-range-sync]' ? [rangeWrap]
            : []
    });

    const presetSelect = node({value:'high_rate_speed'});
    const presetApply = node();
    const presetStatus = node({textContent:''});
    const workspace = node({
        querySelector: sel => sel === '[data-config-preset-select]' ? presetSelect
            : sel === '[data-config-preset-apply]' ? presetApply
            : sel === '[data-config-preset-status]' ? presetStatus
            : sel === 'form' ? schemaForm : null,
        querySelectorAll: () => []
    });
    workspace.setAttribute('data-schema-workspace', '1');
    workspace.setAttribute('data-config-presets', JSON.stringify({
        high_rate_speed: {
            label: 'High-Rate Speed Server',
            values: { server_exp_rate: 5000, drop_system_enabled: true, moderator_permission_mask: 7 }
        }
    }));

    const doc = {
        body: node(),
        getElementById: () => null,
        querySelectorAll: sel => sel === 'form' ? [schemaForm] : sel === '[data-schema-workspace]' ? [workspace] : [],
        createElement: () => node(),
        addEventListener: () => {}
    };
    const win = { confirm: () => true, setTimeout: () => {}, addEventListener: () => {} };
    vm.runInNewContext(source, { document: doc, window: win });

    check(depTarget.hidden === true, 'Dependent field starts hidden when parent switch is 0.');
    check(bitOut.textContent === 'Bitmask = 3' && bitCount.textContent === '2 / 3', 'Bitmask output displays live bitwise sum.');
    slider.value = '250';
    slider.fire('input');
    check(numBox.value === '250', 'Dragging range slider synchronizes number input.');
    presetApply.fire('click');
    check(expControl.value === '5000' && slider.value === '5000', 'Preset Quick-Loader updates range and number inputs.');
    check(depTarget.hidden === false && bitOut.textContent === 'Bitmask = 7', 'Preset Quick-Loader updates dependent visibility and bitmask checkboxes.');
}());

console.log('PASS: '+checks+' administration UI behavior checks. No browser requests or writes.');
