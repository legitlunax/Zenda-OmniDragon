const fs = require('fs');
const content = fs.readFileSync('E:/ZendaMuPyke/Pyke - Full/MuServer/Data/MonsterSetBase/001 - Dungeon.txt', 'utf8');
const lines = content.split(/\r?\n/);
console.log('Total lines in Dungeon:', lines.length);
console.log('First 40 lines:\n' + lines.slice(0, 40).join('\n'));

