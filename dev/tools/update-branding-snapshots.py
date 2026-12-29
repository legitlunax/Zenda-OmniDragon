from pathlib import Path
import re, shutil
root=Path(__file__).resolve().parents[2]
path=root/'dev/tests/ranking-rendering.php'
text=path.read_text(encoding='utf-8')
raw=(root/'dev/artifacts/commercial-ranking-capture.txt').read_bytes()
capture=raw.decode('utf-16') if raw.startswith(b'\xff\xfe') else raw.decode('utf-8-sig')
start=text.index('$expected = ')
end=text.index('$actual = [];',start)
old=text[start:end]
pattern=r"'([a-z.\-]+)' =>\s*array \(\s*0 => '([a-f0-9]{64})',\s*1 => '([a-f0-9]{64})'"
before={k:(html,sql) for k,html,sql in re.findall(pattern,old)}
after={k:(html,sql) for k,html,sql in re.findall(pattern,capture)}
assert len(before)==42 and before.keys()==after.keys()
assert all(before[k][1]==after[k][1] for k in before),'Database read fingerprint changed'
backup=root/'dev/artifacts/commercial-branding-before/dev/tests/ranking-rendering.php'
backup.parent.mkdir(parents=True,exist_ok=True)
if not backup.exists():shutil.copy2(path,backup)
text=text[:start]+'// Neutral-brand rendering baseline; all 42 SQL fingerprints verified unchanged.\n$expected = '+capture.strip()+';\n'+text[end:]
path.write_text(text,encoding='utf-8',newline='\n')
print('Updated neutral-brand HTML snapshots; 42 SQL fingerprints unchanged.')
