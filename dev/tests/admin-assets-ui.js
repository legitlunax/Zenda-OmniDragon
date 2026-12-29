'use strict';
// Execute the real shared initializer with and without optional DataTables.
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');
const source = fs.readFileSync(path.join(__dirname, '../../admincp/js/admincp.js'), 'utf8');
let checks = 0;
for (const plugin of [false, true]) {
    for (const tables of [[], ['zero_config'], ['zero_config', 'zero_config2']]) {
        const initialized = [], widgets = [];
        const document = {getElementById: id => tables.includes(id) ? {id} : null};
        function $(selector) {
            if (typeof selector === 'function') { selector(); return; }
            return {
                ready: callback => callback(),
                DataTable: options => { assert.ok(plugin); assert.strictEqual(options.pageLength, 10); initialized.push(selector); },
                tooltip: () => widgets.push('tooltip'),
                popover: () => widgets.push('popover')
            };
        }
        $.fn = plugin ? {DataTable() {}} : {};
        vm.runInNewContext(source, {$, document});
        assert.deepStrictEqual(initialized, plugin ? tables.map(id => '#' + id) : []);
        assert.deepStrictEqual(widgets, ['tooltip', 'popover']);
        checks += 2;
    }
}
console.log(`PASS: ${checks} AdminCP optional-table initialization checks.`);