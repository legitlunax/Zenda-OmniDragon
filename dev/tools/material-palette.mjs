/**
 * Material Color Utilities palette engine.
 *
 * The palettes are defined by an HSL hue, the language the palette catalogue
 * has always used. This engine converts every seed and every colour token
 * into Material's HCT space, where hue, chroma and tone are perceptual, and
 * rebuilds the schemes from there. The lightness a designer wrote in HSL
 * survives as the tone of the same colour, so a scheme keeps its intent while
 * every scheme now shares one perceptual ramp.
 *
 * The colour tokens, the semantic frame tokens and the Material scheme roles
 * of one palette are written to a JSON payload that the PHP generator reads.
 */
import { readFile } from 'node:fs/promises';
import { Hct, SchemeTonalSpot, hexFromArgb, argbFromHex, argbFromRgb } from '@material/material-color-utilities';

const [payloadPath] = process.argv.slice(2);
if (!payloadPath) {
  console.error('usage: node material-palette.mjs <payload.json>');
  process.exit(1);
}
const payload = JSON.parse(await readFile(payloadPath, 'utf8'));
const palettes = Array.isArray(payload.palettes) ? payload.palettes : [];
const tokens = payload.tokens && typeof payload.tokens === 'object' ? payload.tokens : {};

/** HSL to RGB. The catalogue speaks HSL; Material speaks HCT. */
function hslToRgb(h, s, l) {
  const c = (1 - Math.abs(2 * l - 1)) * s;
  const x = c * (1 - Math.abs(((h / 60) % 2) - 1));
  const m = l - c / 2;
  let rgb;
  if (h < 60) rgb = [c, x, 0];
  else if (h < 120) rgb = [x, c, 0];
  else if (h < 180) rgb = [0, c, x];
  else if (h < 240) rgb = [0, x, c];
  else if (h < 300) rgb = [x, 0, c];
  else rgb = [c, 0, x];
  return rgb.map((value) => Math.round((value + m) * 255));
}

/** RGB to a hex string the library accepts. */
function rgbToHex(rgb) {
  return '#' + rgb.map((value) => Math.min(255, Math.max(0, value)).toString(16).padStart(2, '0')).join('');
}

/** The argb of an HSL colour, so its perceptual tone can be read. */
function hslArgb(h, s, l) {
  return argbFromHex(rgbToHex(hslToRgb(h, s, l)));
}

/** The HSL of an argb, so a Material colour can be written in the catalogue's language. */
function argbToHsl(argb) {
  const r = ((argb >> 16) & 255) / 255;
  const g = ((argb >> 8) & 255) / 255;
  const b = (argb & 255) / 255;
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  const delta = max - min;
  const l = (max + min) / 2;
  if (delta === 0) return [0, 0, l];
  const s = delta / (1 - Math.abs(2 * l - 1));
  let h;
  if (max === r) h = ((g - b) / delta) % 6;
  else if (max === g) h = (b - r) / delta + 2;
  else h = (r - g) / delta + 4;
  return [(h * 60 + 360) % 360, s, l];
}

/** The seed of a palette: its catalogue hue read in Material's space. */
function seedOf(palette) {
  const saturation = palette.mode === 'neutral' ? 0 : (palette.mode === 'gold' ? 0.70 : 0.70);
  const lightness = palette.mode === 'original' ? 0.543 : 0.50;
  return Hct.fromInt(hslArgb(palette.hue, saturation, lightness));
}

/** The chroma a palette offers at a given tone. */
function chromaFor(seed, mode, requested) {
  if (mode === 'neutral') return 0;
  if (mode === 'gold') return Math.min(requested, seed.chroma) * 0.70;
  return Math.min(requested, seed.chroma);
}

/** The tone a mode asks for, translated from the HSL lightness it replaces. */
function toneFor(mode, tone) {
  if (mode === 'light') return tone < 45 ? 98 - tone * 0.22 : 10 + (100 - tone) * 0.40;
  if (mode === 'dark') return tone < 25 ? tone * 0.60 : tone;
  return tone;
}

/** One colour token in one scheme. */
function tokenColor(entry, seed, mode) {
  if (mode === 'original') return null;
  const argb = argbFromRgb(entry.rgb[0], entry.rgb[1], entry.rgb[2]);
  const hct = Hct.fromInt(argb);
  // A translucent black shadow keeps its own value: it is a shadow, not a colour.
  if (mode === 'light' && entry.hsl[2] === 0 && entry.alpha < 0.75) return entry.literal;
  const tone = toneFor(mode, hct.tone);
  const chroma = chromaFor(seed, mode, hct.chroma);
  const result = Hct.from(seed.hue, chroma, tone).toInt();
  const hex = hexFromArgb(result).slice(1);
  const rgb = [parseInt(hex.slice(0, 2), 16), parseInt(hex.slice(2, 4), 16), parseInt(hex.slice(4, 6), 16)];
  return `rgba(${rgb.join(',')},${Math.round(entry.alpha * 10000) / 10000})`;
}

/**
 * The semantic frame tokens of a palette.
 *
 * The frame is decoration, so it follows the palette hue and keeps the
 * lightness each frame slot was designed with, read as a Material tone.
 */
function frameTokens(palette, seed) {
  const saturation = palette.mode === 'neutral' ? 0 : (palette.mode === 'gold' ? 48 : 52);
  const end = (palette.hue + 18) % 360;
  const color = (hue, sat, lightness, alpha) => {
    const tone = Hct.fromInt(hslArgb(hue, sat / 100, lightness / 100)).tone;
    const chroma = chromaFor(seed, palette.mode, Hct.fromInt(hslArgb(hue, sat / 100, lightness / 100)).chroma);
    const [h, s, l] = argbToHsl(Hct.from(seed.hue, chroma, tone).toInt());
    return 'hsla(' + h.toFixed(1) + ',' + (s * 100).toFixed(1) + '%,' + (l * 100).toFixed(1) + '%,' + alpha + ')';
  };
  return {
    'start': color(palette.hue, saturation, 62, 0.68),
    'end': color(end, saturation, 56, 0.58),
    'line': color(palette.hue, saturation, 60, 0.38),
    'glow': color(palette.hue, saturation, 58, 0.10),
    'glow-hover': color(palette.hue, saturation, 62, 0.17),
    'card-start': color(palette.hue, saturation, 61, 0.48),
    'card-end': color(end, saturation, 56, 0.40),
    'card-line': color(palette.hue, saturation, 60, 0.28),
    'card-glow': color(palette.hue, saturation, 58, 0.06),
    'control-start': color(palette.hue, saturation, 64, 0.52),
    'control-end': color(end, saturation, 58, 0.44),
    'control-line': color(palette.hue, saturation, 63, 0.46),
    'control-glow': color(palette.hue, saturation, 58, 0.05),
    'separator': color(palette.hue, saturation, 61, 0.18),
    'focus': color(palette.hue, Math.min(65, saturation), 78, 1),
    // Functional states do not rotate with decorative visitor colors.
    'error': '#f18c98',
    'success': '#75d6a2',
    'warning': '#e8c477',
  };
}

/** The Material scheme roles of a palette, so the site can bind to them. */
function schemeRoles(seed) {
  const scheme = new SchemeTonalSpot(Hct.from(seed.hue, seed.chroma, 50), false, 0);
  const roles = {};
  // The scheme exposes its colour roles as getters, so they live on the
  // prototype chain of the scheme.
  const names = [];
  let proto = Object.getPrototypeOf(scheme);
  while (proto && proto !== Object.prototype) {
    for (const name of Object.getOwnPropertyNames(proto)) {
      if (name === 'constructor' || names.includes(name)) continue;
      const descriptor = Object.getOwnPropertyDescriptor(proto, name);
      if (descriptor && typeof descriptor.get === 'function') names.push(name);
    }
    proto = Object.getPrototypeOf(proto);
  }
  for (const role of names) {
    const value = scheme[role];
    if (typeof value !== 'number') continue;
    roles[role] = hexFromArgb(value);
  }
  return roles;
}

/** The relative luminance of a colour, for the text that sits on it. */
function luminance(argb) {
  const channel = (value) => {
    const srgb = value / 255;
    return srgb <= 0.04045 ? srgb / 12.92 : Math.pow((srgb + 0.055) / 1.055, 2.4);
  };
  return 0.2126 * channel((argb >> 16) & 255) + 0.7152 * channel((argb >> 8) & 255) + 0.0722 * channel(argb & 255);
}

const result = { palettes: {} };
for (const palette of palettes) {
  const seed = seedOf(palette);
  const colors = {};
  for (const [key, entry] of Object.entries(tokens)) {
    if (!entry || !Array.isArray(entry.rgb) || entry.rgb.length !== 3) continue;
    const value = tokenColor(entry, seed, palette.mode);
    if (value !== null) colors[key] = value;
  }
  const buttonArgb = Hct.from(seed.hue, palette.mode === 'neutral' ? 0 : seed.chroma, 55).toInt();
  result.palettes[palette.id] = {
    colors,
    frames: frameTokens(palette, seed),
    roles: schemeRoles(seed),
    buttonText: luminance(buttonArgb) > 0.179 ? '#10151b' : '#ffffff',
  };
}
process.stdout.write(JSON.stringify(result));
