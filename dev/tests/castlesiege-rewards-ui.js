'use strict';
// Production dynamic reward editor in a small synthetic DOM. No browser, CMS, configuration or SQL.
const fs = require('fs'), path = require('path'), vm = require('vm');
let checks = 0, focused = null;
function check(value, label) { if (!value) throw new Error(label); ++checks; }
const camel = value => value.replace(/-([a-z])/g, (_, letter) => letter.toUpperCase());
class Node {
    constructor(tag, attributes = {}, value = '') {
        this.tag = tag;this.attributes = {...attributes};this.dataset = {};this.children = [];this.parent = null;this.listeners = {};this.value = value;this.textContent = '';this.disabled = false;this.required = false;this.hidden = false;
        Object.entries(attributes).forEach(([key, data]) => { if (key.startsWith('data-')) this.dataset[camel(key.slice(5))] = data; });
    }
    appendChild(child) { if (child.tag === 'fragment') { child.children.slice().forEach(node => this.appendChild(node)); return child; }child.parent=this;this.children.push(child);return child; }
    get lastElementChild() { return this.children[this.children.length - 1]; }
    hasAttribute(key) { return Object.hasOwn(this.attributes,key); }
    setAttribute(key,value) { this.attributes[key]=String(value); }
    matches(selector) {
        const tag = selector.match(/^[a-z]+/);if(tag&&this.tag!==tag[0])return false;
        const parts = [...selector.matchAll(/\[([^\]=]+)(?:="([^"]*)")?\]/g)];
        return parts.every(([,key,value]) => this.hasAttribute(key)&&(value===undefined||this.attributes[key]===value));
    }
    querySelectorAll(selector) { const queries=selector.split(',');const nodes=[];const walk=node=>node.children.forEach(child=>{if(queries.some(query=>child.matches(query.trim())))nodes.push(child);walk(child);});walk(this);return nodes; }
    querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
    closest(selector) { for(let node=this;node;node=node.parent)if(node.matches(selector))return node;return null; }
    contains(node) { for(let current=node;current;current=current.parent)if(current===this)return true;return false; }
    remove() { this.parent.children=this.parent.children.filter(child=>child!==this);this.parent=null; }
    focus() { focused=this; }
    addEventListener(name,fn) { (this.listeners[name] ||= []).push(fn); }
    dispatchEvent(event) { this.emit(event.type,this); }
    emit(name,target) { (this.listeners[name] || []).forEach(fn=>fn({target})); }
    cloneNode(deep) { const node=new Node(this.tag,this.attributes,this.value);node.textContent=this.textContent;if(deep)this.children.forEach(child=>node.appendChild(child.cloneNode(true)));return node; }
}
function row(kind = '') {
    const node=new Node('section',{'data-siege-reward':''});const header=node.appendChild(new Node('header'));header.appendChild(new Node('span',{'data-reward-number':''}));header.appendChild(new Node('button',{'type':'button','data-siege-remove-reward':''}));
    for(const [field,tag,value,groupAttr] of [['kind','select',kind,''],['amount','input','100','data-siege-currency-field'],['level','select','1','data-siege-vip-field'],['days','input','7','data-siege-vip-field']]){
        const wrap=node.appendChild(new Node('div',groupAttr?{[groupAttr]:''}:{}));wrap.appendChild(new Node('label',{'data-siege-label':field}));wrap.appendChild(new Node(tag,{'data-siege-field':field},value));
    }return node;
}
const document=new Node('document'),editor=document.appendChild(new Node('form',{'data-castle-siege-editor':''})),groups=[];
for(const [role,label,kind] of [['member_rewards','Guild members','credit:1'],['master_rewards','Guild Master','vip']]){
    editor.appendChild(new Node('input',{'data-siege-expected-count':role},'1'));
    const group=editor.appendChild(new Node('fieldset',{'data-siege-reward-group':role,'data-siege-role-label':label}));groups.push(group);
    group.appendChild(new Node('div',{'data-siege-reward-list':''})).appendChild(row(kind));group.appendChild(new Node('button',{'type':'button','data-siege-add-reward':''}));group.appendChild(new Node('p',{'data-siege-reward-feedback':''}));
    const template=group.appendChild(new Node('template',{'data-siege-reward-template':''}));template.content=new Node('fragment');template.content.appendChild(row());
}
class BrowserEvent { constructor(type) { this.type=type; } }
const source=fs.readFileSync(path.join(__dirname,'../../admincp/js/castlesiege-rewards.js'),'utf8');
vm.runInNewContext(source,{document,Event:BrowserEvent,CustomEvent:BrowserEvent,Array,String});
function rows(group) { return group.querySelector('[data-siege-reward-list]').children; }
const member=groups[0],master=groups[1];
check(rows(member).length===1&&rows(master).length===1,'Initial roles keep one row');
check(rows(member)[0].querySelector('[data-siege-field="amount"]').required&&!rows(member)[0].querySelector('[data-siege-field="amount"]').disabled,'Selected currency requires only amount');
check(rows(member)[0].querySelector('[data-siege-field="level"]').disabled&&rows(master)[0].querySelector('[data-siege-field="amount"]').disabled,'Nonapplicable fields disabled for currency/VIP');
check(rows(master)[0].querySelector('[data-siege-field="level"]').required&&rows(master)[0].querySelector('[data-siege-field="days"]').required,'Selected VIP requires level and days');
const add=member.querySelector('[data-siege-add-reward]');for(let index=0;index<11;index++)editor.emit('click',add);
check(rows(member).length===12&&rows(master).length===1,'Add reward has no fixed ten-row cap and roles stay separate');
check(editor.querySelector('[data-siege-expected-count="member_rewards"]').value==='12','Expected role count tracks all additions');
check(focused===rows(member)[11].querySelector('[data-siege-field="kind"]'),'Adding a reward focuses the new choice');
const removed=rows(member)[4];editor.emit('click',removed.querySelector('[data-siege-remove-reward]'));
check(rows(member).length===11&&editor.querySelector('[data-siege-expected-count="member_rewards"]').value==='11','Removing middle row updates expected count');
const ids=new Set();rows(member).forEach((reward,index)=>{
    check(reward.querySelector('[data-reward-number]').textContent===String(index+1),'Summary numbering stays sequential '+index);
    reward.querySelectorAll('[data-siege-field]').forEach(field=>{
        check(field.name==='member_rewards['+index+']['+field.dataset.siegeField+']','Dense native reward field name '+index+' '+field.dataset.siegeField);
        check(!ids.has(field.id),'Unique reward control ID '+field.id);ids.add(field.id);
        check(reward.querySelector('[data-siege-label="'+field.dataset.siegeField+'"]').htmlFor===field.id,'Associated label survives reindex '+field.id);
    });
});
while(rows(member).length>1)editor.emit('click',rows(member)[0].querySelector('[data-siege-remove-reward]'));
const last=rows(member)[0];last.querySelector('[data-siege-field="kind"]').value='credit:1';editor.emit('change',last.querySelector('[data-siege-field="kind"]'));editor.emit('click',last.querySelector('[data-siege-remove-reward]'));
check(rows(member).length===1&&last.querySelector('[data-siege-field="kind"]').value==='','Last removal leaves one blank usable row');
check(last.querySelector('[data-siege-remove-reward]').textContent==='Clear reward','Last remaining row has intuitive Clear label');
check(last.querySelector('[data-siege-field="amount"]').disabled&&last.querySelector('[data-siege-field="level"]').disabled,'Blank row omits unused reward values');
editor.querySelector('[data-siege-expected-count="member_rewards"]').value='99';editor.emit('submit',editor);check(editor.querySelector('[data-siege-expected-count="member_rewards"]').value==='1','Counts refresh immediately before native submission');
check(member.querySelector('[data-siege-reward-feedback]').textContent.includes('1 reward rows'),'Accessible feedback announces remaining rows');
console.log('PASS: '+checks+' Castle Siege dynamic reward editor contracts. Synthetic DOM only.');
