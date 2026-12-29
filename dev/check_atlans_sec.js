const fs = require('fs');
const content = fs.readFileSync('E:/ZendaMuPyke/Pyke - Full/MuServer/Data/MonsterSetBase/007 - Atlans.txt', 'utf8');

const lines = content.split(/\r?\n/);
let sec = -1;
lines.forEach((l, i) => {
  const tr = l.trim();
  if (['0','1','2','3','4','5'].includes(tr)) {
    sec = parseInt(tr);
    console.log(`Line ${i}: Start section ${sec}`);
  } else if (tr === 'end') {
    console.log(`Line ${i}: End section ${sec}`);
    sec = -1;
  }
});
