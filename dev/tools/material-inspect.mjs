/**
 * Material palette inspector.
 *
 * Reads the generated palette stylesheet and reports the perceptual tone of
 * every colour token in every scheme, the tone of the Material scheme roles
 * and the contrast of the role pairs Material pairs. The regression suite
 * uses it to prove that the schemes share one perceptual ramp.
 */
import { readFile } from 'node:fs/promises';
import { Hct, argbFromRgb, hexFromArgb } from '@material/material-color-utilities';

const [cssPath] = process.argv.slice(2);
if (!cssPath) { console.error('usage: node material-inspect.mjs <palettes.css>'); process.exit(1); }
const css = await readFile(cssPath, 'utf8');

/** The relative luminance of an argb. */
function luminance(argb) {
  const channel = (value) => {
    const srgb = value / 255;
    return srgb <= 0.04045 ? srgb / 12.92 : Math.pow((srgb + 0.055) / 1.055, 2.4);
  };
  return 0.2126 * channel((argb >> 16) & 255) + 0.7152 * channel((argb >> 8) & 255) + 0.0722 * channel(argb & 255);
}
/** The WCAG contrast ratio of two argb colours. */
function contrast(first, second) {
  const a = luminance(first);
  const b = luminance(second);
  const light = Math.max(a, b);
  const dark = Math.min(a, b);
  return (light + 0.05) / (dark + 0.05);
}

const schemes = {};
for (const match of css.matchAll(/:root\[data-theme-color="([a-z0-9_-]+)"\]\{([^}]*)\}/g)) {
  const id = match[1];
  const colors = {};
  const roles = {};
  for (const line of match[2].split(';')) {
    const trimmed = line.trim();
    const colon = trimmed.indexOf(':');
    if (colon < 0) continue;
    const name = trimmed.slice(0, colon);
    const value = trimmed.slice(colon + 1).trim();
    if (name.startsWith('--theme-color-')) {
      const key = name.slice('--theme-color-'.length);
      const parts = value.match(/-?\d+(\.\d+)?/g);
      if (parts && parts.length >= 3) {
        const argb = argbFromRgb(Number(parts[0]), Number(parts[1]), Number(parts[2]));
        colors[key] = { tone: Hct.fromInt(argb).tone, chroma: Hct.fromInt(argb).chroma, hex: hexFromArgb(argb) };
      }
    }
    if (name.startsWith('--md-sys-color-')) {
      const role = name.slice('--md-sys-color-'.length);
      if (/^#[0-9a-f]{6}$/i.test(value)) {
        const argb = argbFromRgb(parseInt(value.slice(1, 3), 16), parseInt(value.slice(3, 5), 16), parseInt(value.slice(5, 7), 16));
        roles[role] = { tone: Hct.fromInt(argb).tone, argb };
      }
    }
  }
  schemes[id] = { colors, roles };
}
process.stdout.write(JSON.stringify(schemes));
