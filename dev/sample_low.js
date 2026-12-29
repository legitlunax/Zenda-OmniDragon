const fs = require('fs');
const path = require('path');

const dir = 'E:/ZendaMuPyke/Pyke - Full/MuServer/Data/MonsterSetBase';
['001 - Dungeon.txt', '002 - Devias.txt', '004 - Lost Tower.txt', '007 - Atlans.txt', '008 - Tarkan.txt', '010 - Icarus.txt', '033 - Aida.txt', '037 - Kanturu 1.txt', '051 - Elbeland.txt'].forEach(f => {
  console.log('=== ' + f + ' ===');
  const content = fs.readFileSync(path.join(dir, f), 'utf8');
  const lines = content.split(/\r?\n/).filter(l => l.trim() && !l.trim().startsWith('//') && !['0','1','2','3','4','5','end'].includes(l.trim()));
  console.log(lines.slice(0, 10).join('\n'));
});
