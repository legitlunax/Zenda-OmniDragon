const fs = require('fs');
const path = require('path');

const dir = 'E:/ZendaMuPyke/Pyke - Full/MuServer/Data/MonsterSetBase';
const files = fs.readdirSync(dir).filter(f => f.endsWith('.txt'));

console.log('Total MSB files:', files.length);

files.forEach(f => {
  const content = fs.readFileSync(path.join(dir, f), 'utf8');
  const lines = content.split(/\r?\n/);
  let curSec = -1;
  const quantities = [];
  lines.forEach(l => {
    const tr = l.trim();
    if (['0','1','2','3','4','5'].includes(tr)) {
      curSec = parseInt(tr);
    } else if (tr === 'end') {
      curSec = -1;
    } else if (curSec !== -1 && tr && !tr.startsWith('//')) {
      const parts = tr.split(/\s+/);
      // In section 0: NPC or single mob (part 0 is monster)
      // In section 1 or 4: spots (part 8 or 9 is Quantity)
      // In section 2: single mob (PositionX, PositionY)
      // In section 3: invasion mob
      if (curSec === 1 || curSec === 4) {
        // Find quantity column
        // Monster Map Range BeginX BeginY EndX EndY Dir Quantity
        const qty = parseInt(parts[8]);
        if (!isNaN(qty)) quantities.push({ sec: curSec, qty, line: tr });
      } else if (curSec === 2) {
        // Single mob spawn: qty = 1
        quantities.push({ sec: 2, qty: 1, line: tr });
      }
    }
  });

  const lowQty = quantities.filter(q => q.qty < 6);
  console.log(`${f.padEnd(30)}: Total mob lines: ${String(quantities.length).padEnd(4)} Low (<6): ${lowQty.length}`);
});
