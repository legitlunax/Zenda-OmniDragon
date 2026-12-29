'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm');
let checks = 0, click;
function check(ok, label) { if (!ok) throw new Error('FAIL: ' + label); checks++; }
function field(index) {
    const attrs = {name:'public_content[footer][' + index + '][link]', id:'public_content[footer][' + index + '][link]'};
    return {hasAttribute:key=>key in attrs, getAttribute:key=>attrs[key], setAttribute:(key,value)=>{attrs[key]=value;}, attrs};
}
const body = {children:[], insertBefore(row, before) {
    this.children.splice(this.children.indexOf(row), 1);
    this.children.splice(this.children.indexOf(before), 0, row);
}};
function row(index) {
    const control = field(index);
    return {parentElement:body, control, querySelectorAll:()=>[control],
        get previousElementSibling() { return body.children[body.children.indexOf(this)-1] || null; },
        get nextElementSibling() { return body.children[body.children.indexOf(this)+1] || null; }};
}
body.children = [row(0), row(1), row(2)];
const first = body.children[0], second = body.children[1], buttons = {hidden:true};
const document = {querySelectorAll:selector=>selector==='.public-row-order'?[buttons]:[], addEventListener:(type,handler)=>{click=handler;}};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../admincp/js/public-content.js'), 'utf8'), {document});
check(!buttons.hidden, 'Row ordering is progressively enabled');
function move(current, direction) {
    const button = {dataset:{publicRowMove:String(direction)}, closest:()=>current, focus(){this.focused=true;}};
    click({target:{closest:selector=>selector==='[data-public-row-move]'?button:null}});
    return button;
}
check(move(second, -1).focused && body.children[0]===second, 'Move up reorders and keeps keyboard focus');
check(second.control.attrs.name==='public_content[footer][0][link]' && first.control.attrs.id==='public_content[footer][1][link]', 'Reordering renumbers submitted names and control IDs');
move(second, 1);
check(body.children[0]===first && body.children[1]===second, 'Move down restores display order');
move(first, -1);
check(body.children[0]===first, 'Moving first row up is a safe no-op');
move(body.children[2], 1);
check(body.children.length===3 && body.children[1]===second, 'Moving last row down is a safe no-op');
check(body.children.every((item,index)=>item.control.attrs.name==='public_content[footer]['+index+'][link]'), 'Names stay unique after repeated ordering');
console.log('PASS: '+checks+' public footer ordering checks. Offline DOM fixture only.');