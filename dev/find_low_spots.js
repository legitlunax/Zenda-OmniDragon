const fs = require('fs');
const path = require('path');

const dir = 'E:/ZendaMuPyke/Pyke - Full/MuServer/Data/MonsterSetBase';
const files = fs.readdirSync(dir).filter(f => f.endsWith('.txt'));

const lowSpots = [];

files.forEach(f => {
  const content = fs.readFileSync(path.join(dir, f), 'utf8');
  const lines = content.split(/\r?\n/);
  let curSec = -1;
  lines.forEach((l, lineIdx) => {
    const tr = l.trim();
    if (['0','1','2','3','4','5'].includes(tr)) {
      curSec = parseInt(tr);
    } else if (tr === 'end') {
      curSec = -1;
    } else if ((curSec === 1 || curSec === 4) && tr && !tr.startsWith('//')) {
      const parts = tr.split(/\s+/);
      const qty = parseInt(parts[8]);
      if (!isNaN(qty)) {
        if (qty < 6) {
          lowSpots.push({ file: f, lineIdx, line: tr, qty, sec: curSec });
        }
      }
    }
  });
});

console.log('Total low quantity spot lines (< 6):', lowSpots.length);
lowSpots.forEach(s => {
  console.log(`${s.file}:${s.lineIdx} (Qty: ${s.qty}) -> ${s.line}`);
});
