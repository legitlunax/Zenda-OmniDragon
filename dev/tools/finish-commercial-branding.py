from pathlib import Path
import json, re, shutil
root = Path(__file__).resolve().parents[2]
backup = root / 'dev/artifacts/commercial-branding-before'
changed = json.loads((backup/'changed.json').read_text())
def save(rel, text):
    path = root/rel
    if path.read_text(encoding='utf-8-sig') == text: return
    target=backup/rel
    if not target.exists():
        target.parent.mkdir(parents=True,exist_ok=True)
        shutil.copy2(path,target)
    path.write_text(text,encoding='utf-8',newline='\n')
    if rel not in changed: changed.append(rel)
rel='includes/classes/class.newrankings.php'
text=(root/rel).read_text(encoding='utf-8')
text=re.sub('zendamu', "' . SiteBranding::name() . '", text, flags=re.I)
save(rel,text)
rel='templates/default/inc/supporttickets/page.php'
save(rel,(root/rel).read_text(encoding='utf-8').replace('ZENDA<span>MU</span>', '<?php echo SiteBranding::html(); ?>'))
for rel in ['install/README.md','install/SCHEMAS.md','install/lib/SetupSchema.php','install/lib/SetupCurrencies.php','install/install.php']:
    text=(root/rel).read_text(encoding='utf-8')
    text=text.replace('Vote Point / Zenda Point','Community Points').replace('Vote / Zenda Points','Community Points').replace('Zenda Point','Community Point')
    save(rel,text)
for rel in ['modules/login.php','modules/register.php']:
    text=(root/rel).read_text(encoding='utf-8')
    text=text.replace(' · 97D+99I', "<?php if (config('server_info_season', true)): ?> · <?php echo $ae(config('server_info_season', true)); ?><?php endif; ?>")
    if rel.endswith('login.php'):
        text=text.replace('Your password is encrypted and never displayed.', 'Your password is never displayed.').replace('Tu contraseña se cifra y nunca se muestra.', 'Tu contraseña nunca se muestra.').replace('Sua senha é criptografada e nunca é exibida.', 'Sua senha nunca é exibida.')
    save(rel,text)
(backup/'changed.json').write_text(json.dumps(changed,indent=2),encoding='utf-8')
print('Source follow-up complete.')
