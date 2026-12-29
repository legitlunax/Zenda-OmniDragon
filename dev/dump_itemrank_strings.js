const fs = require('fs');
const buf = fs.readFileSync('E:/ZendaMuPyke/Pyke - Full/Cliente & MainInfo/Full Client/Main.exe');

const peOffset = buf.readUInt32LE(0x3C);
const imageBase = buf.readUInt32LE(peOffset + 0x34);
const numSections = buf.readUInt16LE(peOffset + 0x06);
const optHeaderSize = buf.readUInt16LE(peOffset + 0x14);
const secTableOffset = peOffset + 0x18 + optHeaderSize;

function fileOffsetToVA(offset) {
  for (let i = 0; i < numSections; i++) {
    const secOffset = secTableOffset + i * 40;
    const virtAddr = buf.readUInt32LE(secOffset + 12);
    const rawSize = buf.readUInt32LE(secOffset + 16);
    const rawAddr = buf.readUInt32LE(secOffset + 20);
    if (offset >= rawAddr && offset < rawAddr + rawSize) {
      return imageBase + virtAddr + (offset - rawAddr);
    }
  }
  return 0;
}

function VAToFileOffset(va) {
  const rva = va - imageBase;
  for (let i = 0; i < numSections; i++) {
    const secOffset = secTableOffset + i * 40;
    const virtSize = buf.readUInt32LE(secOffset + 8);
    const virtAddr = buf.readUInt32LE(secOffset + 12);
    const rawAddr = buf.readUInt32LE(secOffset + 20);
    if (rva >= virtAddr && rva < virtAddr + virtSize) {
      return rawAddr + (rva - virtAddr);
    }
  }
  return -1;
}

for (let off = 0x15d000; off < 0x165000; off++) {
  if (buf[off] === 0x68) {
    const imm = buf.readUInt32LE(off + 1);
    const strOff = VAToFileOffset(imm);
    if (strOff > 0 && strOff < buf.length) {
      let len = 0;
      while (strOff + len < buf.length && buf[strOff + len] >= 32 && buf[strOff + len] <= 126 && len < 60) {
        len++;
      }
      if (len >= 3 && buf[strOff + len] === 0) {
        const s = buf.toString('ascii', strOff, strOff + len);
        const va = fileOffsetToVA(off);
        console.log('VA: 0x' + va.toString(16) + ' push "' + s + '"');
      }
    }
  }
}

