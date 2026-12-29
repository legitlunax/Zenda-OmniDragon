const fs = require('fs');
const content = fs.readFileSync('E:/ZendaMuPyke/Pyke - Full/MuServer/Data/MonsterSetBase/004 - Lost Tower.txt', 'utf8');
const lines = content.split(/\r?\n/);
lines.forEach((l, i) => {
  const tr = l.trim();
  if (['0','1','2','3','4','5','end'].includes(tr)) {
    console.log(`Line ${i}: ${tr}`);
  }
});

