from pathlib import Path
root=Path(__file__).resolve().parents[2]
path=root/'license/private/commercial/src/Builder.php'
text=path.read_text(encoding='utf-8')
old="?(string)getenv(\\'ZENDAMU_LICENSE_HOST\\'):"
new="?(string)(getenv(\\'WEBSITE_LICENSE_HOST\\')?:getenv(\\'ZENDAMU_LICENSE_HOST\\')):"
assert old in text or new in text
text=text.replace(old,new)
path.write_text(text,encoding='utf-8',newline='\n')
print('Generic CLI license context added with legacy compatibility.')
