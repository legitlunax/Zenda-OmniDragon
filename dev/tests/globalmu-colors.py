"""Offline CSS contracts: schemes, contrast, parsed source and optional pre-migration snapshot.

Requires tinycss2. No browser, installed settings, SQL or network access.
"""
import importlib.util
import json
import re
import sys
from collections import defaultdict, Counter
from pathlib import Path
import tinycss2 as css
sys.dont_write_bytecode = True

SOURCE = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('gm_migration', SOURCE / 'dev/tools/globalmu-colors.py')
migration = importlib.util.module_from_spec(spec)
spec.loader.exec_module(migration)
ROOT = migration.ROOT
checks = 0


def check(value, label):
    global checks
    assert value, label
    checks += 1


def declarations(items, context=''):
    for rule in items:
        if rule.type == 'error':
            raise AssertionError(rule.message)
        if rule.type == 'qualified-rule':
            selector = css.serialize(rule.prelude).strip()
            values = css.parse_declaration_list(rule.content, skip_whitespace=True, skip_comments=True)
            check(not any(v.type == 'error' for v in values), 'Valid declarations: ' + selector)
            yield context + selector, values
        elif rule.type == 'at-rule' and rule.content is not None and rule.lower_at_keyword in ('media', 'supports', 'keyframes', '-webkit-keyframes', 'layer'):
            yield from declarations(css.parse_rule_list(rule.content), context + '@' + rule.lower_at_keyword + css.serialize(rule.prelude))


def luminance(rgb):
    channels = [v / 255 for v in rgb]
    channels = [v / 12.92 if v <= .04045 else ((v + .055) / 1.055) ** 2.4 for v in channels]
    return sum(v * weight for v, weight in zip(channels, (.2126, .7152, .0722)))


def ratio(a, b):
    a, b = sorted((luminance(a), luminance(b)))
    return (b + .05) / (a + .05)


def layout(items, filename):
    result = Counter()
    for selector, values in items:
        for value in values:
            prop = value.lower_name
            if prop.startswith('--') or re.search(r'color|background|border|outline|shadow|filter|fill|stroke', prop):
                continue
            if filename == 'components/paymentwall-email.css' and (prop == 'font-family' or selector == '.paymentwall-card > .paymentwall-note'):
                continue
            if filename == 'commerce.css' and selector == '.commerce-table-wrap' and prop == 'position':
                continue
            result[(selector, prop, css.serialize(value.value).strip(), value.important)] += 1
    return result


palette_css = (ROOT / 'palettes.css').read_text(encoding='utf-8')
catalog = json.loads((ROOT / 'palettes.json').read_text(encoding='utf-8'))
shared_catalog = json.loads((SOURCE / 'templates/default/css/palettes.json').read_text(encoding='utf-8'))
check([p['id'] for p in catalog] == [p['id'] for p in shared_catalog], 'Administrator and visitor scheme IDs agree')
check(':root, :root[data-theme-color="blue"]' in palette_css, 'Blue also applies without an explicit scheme attribute')
defined = set(re.findall(r'(--gm-[a-z-]+)\s*:', palette_css))
minimum = 100
accents = set()
for scheme in catalog:
    block = re.search(r':root\[data-theme-color="' + scheme['id'] + r'"\]\{([^}]+)', palette_css).group(1)
    accent = tuple(map(int, re.search(r'--gm-accent-rgb:([\d,]+)', block).group(1).split(',')))
    action = tuple(map(int, re.search(r'--gm-action-rgb:([\d,]+)', block).group(1).split(',')))
    accents.add(accent)
    for foreground, background in [(accent, (16, 23, 33)), ((10, 17, 26), action), ((230, 237, 245), (24, 33, 45)), ((166, 181, 201), (24, 33, 45))]:
        contrast = ratio(foreground, background)
        minimum = min(minimum, contrast)
        check(contrast >= 4.5, scheme['id'] + ' normal text contrast')
check(len(accents) == len(catalog), 'Every scheme has a distinct accent')

baseline = Path(sys.argv[sys.argv.index('--baseline') + 1]) if '--baseline' in sys.argv else None
protected = 0
for path in sorted(ROOT.rglob('*.css')):
    relative = path.relative_to(ROOT)
    if set(relative.parts) & {'vendor', 'admin'}:
        if baseline:
            check(path.read_bytes() == (baseline / relative).read_bytes(), 'Vendor/admin source unchanged: ' + str(relative))
        continue
    source = path.read_text(encoding='utf-8')
    items = css.parse_stylesheet(source)
    list(declarations(items))
    if path.name == 'palettes.css':
        continue
    check(set(re.findall(r'var\((--gm-[a-z-]+)', source)) <= defined, 'All semantic color tokens are defined: ' + str(relative))
    migration.rules(items)
    check(css.serialize(items) == source, 'No presentation colors still require migration: ' + str(relative))
    if baseline:
        original = list(declarations(css.parse_stylesheet((baseline / relative).read_text(encoding='utf-8'))))
        rendered_items = list(declarations(css.parse_stylesheet(source)))
        check(layout(original, relative.as_posix()) == layout(rendered_items, relative.as_posix()), 'Non-color layout preserved: ' + str(relative))
        urls = lambda text: re.findall(r'url\(\s*[\"\x27]?([^\"\x27)]+)', text)
        check(urls((baseline / relative).read_text(encoding='utf-8')) == urls(source), 'Asset URLs preserved: ' + str(relative))
        current = defaultdict(list)
        for selector, values in rendered_items:
            current[selector].append(css.serialize(values))
        for selector, values in original:
            # VIP display trims now follow the scheme; names/levels remain unchanged.
            if migration.PROTECTED.search(selector) and 'commerce-tier-' not in selector:
                check(bool(current[selector]) and current[selector].pop(0) == css.serialize(values), 'Game/status colors preserved: ' + selector)
                protected += 1

snapshot_result = f'; {protected} preserved game/status rules' if baseline else ''
print(f'PASS: {checks} GlobalMu CSS/schema/contrast checks{snapshot_result}. Minimum token text contrast {minimum:.2f}:1.')
