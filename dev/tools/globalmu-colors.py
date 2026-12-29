"""Migrate GlobalMu presentation colors to semantic tokens; never reads installed settings.

Requires tinycss2. Default is a dry run; --write changes public CSS only.
Vendor/admin CSS, assets, game item descriptions, rarity and status colors are excluded.
"""
import colorsys
import re
import sys
from pathlib import Path
import tinycss2 as css

ROOT = Path(__file__).resolve().parents[2] / 'templates/GlobalMu/css'
PROTECTED = re.compile(r'mu-(?:tt|tooltip|socket|item-style)|workshop-(?:tooltip|quality)|quality-|commerce-tier-|mu-card-private|success|danger|error|warning|(?:badge|status|state)-(?:paid|pending|failed|delivered|cancelled|refunded|processing|online|offline|complete|queued|review|ready)|is-running|\.on\b|\.off\b', re.I)


def rgba(token):
    if token.type == 'hash':
        value = token.value
        if len(value) in (3, 4):
            value = ''.join(c * 2 for c in value)
        if len(value) not in (6, 8):
            return None
        try:
            values = [int(value[i:i + 2], 16) for i in range(0, len(value), 2)]
        except ValueError:
            return None
        return values[:3], values[3] / 255 if len(values) == 4 else 1
    if token.type == 'function' and token.lower_name in ('rgb', 'rgba'):
        values = [t.value for t in token.arguments if t.type == 'number']
        if len(values) in (3, 4):
            return values[:3], values[3] if len(values) == 4 else 1
    return None


def paint(token, prop):
    value = rgba(token)
    if value is None:
        return None
    rgb, alpha = value
    h, light, sat = colorsys.rgb_to_hls(*(v / 255 for v in rgb))
    h *= 360
    # Green/red/orange carry operational or game meaning. Blue/purple and gold are UI accents.
    accent = (sat > .42 and 185 <= h <= 290) or (sat > .18 and 30 <= h <= 65)
    foreground = prop in ('color', 'fill', 'stroke', 'caret-color') or bool(re.search(r'text|muted', prop))
    background = prop.startswith('background') or bool(re.search(r'bg|panel|surface|input|stone', prop))
    border = bool(re.search(r'border|outline|line', prop))
    if background and .005 < light < .3:
        role = 'bg' if light < .055 else ('panel' if light < .10 else ('panel-raised' if light < .17 else 'surface-hover'))
    elif foreground and light < .22:
        role = 'on-accent'
    elif foreground and (light > .86 or sat < .42):
        role = 'muted' if light < .73 else 'text'
    elif accent:
        if background and alpha >= .95:
            role = 'panel' if light < .16 else ('panel-raised' if light < .3 else 'action')
        else:
            role = 'accent'
    elif sat > .42:
        return None
    elif foreground:
        role = 'on-accent' if light < .22 else ('muted' if light < .73 else 'text')
    elif border and .1 < light < .8:
        role = 'border'
    else:
        return None  # Transparent white highlights and black shadows retain their alpha/luminance.
    if alpha == 1:
        return f'var(--gm-{role})'
    return f'rgba(var(--gm-{role}-rgb),{alpha:.4f})'


def tokens(values, prop):
    result = []
    for token in values:
        if token.type == 'function' and token.lower_name == 'var' and token.arguments and token.arguments[0].type == 'ident' and token.arguments[0].value.startswith('--theme-color-'):
            # The old generator encoded a blue value in the name but sometimes had a gold fallback.
            comma = next((i for i, t in enumerate(token.arguments) if t.type == 'literal' and t.value == ','), None)
            if comma is not None:
                result.extend(tokens(token.arguments[comma + 1:], prop))
                continue
        replacement = paint(token, prop)
        if replacement:
            result.extend(css.parse_component_value_list(replacement))
        else:
            if token.type == 'function' and token.lower_name != 'url':
                token.arguments = tokens(token.arguments, prop)
            result.append(token)
    return result


def rules(items):
    for rule in items:
        if rule.type == 'qualified-rule':
            selector = css.serialize(rule.prelude)
            if PROTECTED.search(selector):
                continue
            declarations = css.parse_declaration_list(rule.content)
            changed = False
            for declaration in declarations:
                if declaration.type == 'declaration':
                    before = css.serialize(declaration.value)
                    declaration.value = tokens(declaration.value, declaration.lower_name)
                    changed = changed or before != css.serialize(declaration.value)
            if changed:
                rule.content = css.parse_component_value_list(css.serialize(declarations))
        elif rule.type == 'at-rule' and rule.content is not None and rule.lower_at_keyword in ('media', 'supports', 'keyframes', '-webkit-keyframes', 'layer'):
            children = css.parse_rule_list(rule.content)
            rules(children)
            rule.content = css.parse_component_value_list(css.serialize(children))


if __name__ == '__main__':
    changed = []
    for path in sorted(ROOT.rglob('*.css')):
        if set(path.relative_to(ROOT).parts) & {'vendor', 'admin'} or path.name == 'palettes.css':
            continue
        original = path.read_text(encoding='utf-8')
        source = original
        if path.name in ('globalmu.css', 'globalmu-gaming.css'):
            source = re.sub(r'html\[data-theme-color="[a-z]+"\] \.globalmu-body\{--gm-accent:[^\n]+\}\n?', '', source)
            source = re.sub(r'--gm-(?:accent(?:-rgb)?|ice|stone|muted|line|gold)\s*:[^;}]+;?', '', source)
        parsed = css.parse_stylesheet(source)
        rules(parsed)
        rendered = css.serialize(parsed)
        if rendered != original:
            changed.append(str(path.relative_to(ROOT)))
            if '--write' in sys.argv:
                path.write_text(rendered, encoding='utf-8', newline='\n')
    print(('Updated' if '--write' in sys.argv else 'Would update') + f' {len(changed)} public stylesheets.')
    print('\n'.join(changed))
