const fs = require('fs');
const path = require('path');

const dir = 'E:/ZendaMuPyke/Pyke - Full/MuServer/Data/MonsterSetBase';
const files = fs.readdirSync(dir).filter(f => f.endsWith('.txt'));

files.forEach(f => {
  const content = fs.readFileSync(path.join(dir, f), 'utf8');
  const lines = content.split(/\r?\n/);
  let sec = -1;
  const spots = [];
  lines.forEach((l, i) => {
    const tr = l.trim();
    if (['0','1','2','3','4','5'].includes(tr)) sec = parseInt(tr);
    else if (tr === 'end') sec = -1;
    else if ((sec === 1 || sec === 4) && tr && !tr.startsWith('//')) {
      const parts = tr.split(/\s+/);
      // In Section 1: Monster Map Range BeginX BeginY EndX EndY Dir Qty
      // Sometimes columns vary slightly, let's parse numbers
      const nums = parts.filter(p => !isNaN(parseInt(p))).map(p => parseInt(p));
      spots.push({ lineIdx: i, text: tr, nums, parts });
    }
  });

  if (spots.length > 0) {
    const qtys = spots.map(s => {
      // Find quantity column: usually the last or second to last number before comment
      // Standard: Monster, Map, Range, X1, Y1, X2, Y2, Dir, Qty
      return s.nums[s.nums.length - 1]; // or parts[8]
    });
    const low = spots.filter((s, idx) => qtys[idx] < 6);
    console.log(`${f.padEnd(28)}: Total spots: ${String(spots.length).padEnd(4)} Min Qty: ${Math.min(...qtys)} Max Qty: ${Math.max(...qtys)} Low (<6): ${low.length}`);
    if (low.length > 0 && !f.includes('ChaosCastle')) {
      low.forEach(l => console.log(`   Line ${l.lineIdx}: Qty=${l.nums[l.nums.length - 1]} -> ${l.text}`));
    }
  }
});

