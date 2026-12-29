"""Update only reviewed distribution defaults and packaging code, never installed settings."""
from pathlib import Path
import json, re, shutil
root=Path(__file__).resolve().parents[2]
private=root/'license/private/commercial'
backup=private/'backups/commercial-neutral-defaults'
def save(path,text):
    if path.read_text(encoding='utf-8-sig')==text:return
    target=backup/path.relative_to(private)
    if not target.exists():
        target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(path,target)
    path.write_text(text,encoding='utf-8',newline='\n')
defaults=private/'defaults'
for path in defaults.rglob('*'):
    if not path.is_file() or 'php-runtime' in path.parts or path.suffix not in ('.json','.default','.xml'):continue
    text=path.read_text(encoding='utf-8-sig')
    text=re.sub(r'https://(?:www\.)?zendamu\.com', 'https://example.com',text,flags=re.I)
    text=re.sub(r'noreply@zendamu\.com', 'noreply@example.com',text,flags=re.I)
    text=re.sub(r' #ZendaMU', '', text, flags=re.I)
    text=text.replace('zendamu-community','community')
    text=re.sub('zendamu', 'MU Online',text,flags=re.I)
    text=text.replace('Zenda Points','Community Points').replace('Zenda Point','Community Point')
    if path.name in ('webengine.json','webengine.json.default'):
        data=json.loads(text)
        data.update(server_name='MU Online',website_title='MU Online',website_meta_description='Explore our MU Online server, download the client, view rankings and join the community.',website_meta_keywords='MU Online, MMORPG, community',website_logo_url='',website_public_url='',website_social_image='',website_forum_link='',maintenance_page='https://example.com/maintenance',social_link_facebook='',social_link_instagram='',social_link_discord='',server_info_season='',server_info_exp='',server_info_masterexp='',server_info_drop='',ip_game_server='127.0.0.1',error_reporting=False,language_debug=False,webengine_cms_installed=False)
        text=json.dumps(data,ensure_ascii=False,indent=2)+'\n'
    if path.name=='voteshop.json':
        data=json.loads(text);data['active']=False
        for site in data.get('vote_sites',[]):
            site['active']=False
            site['url']='https://example.com/vote' if site.get('title') else ''
        text=json.dumps(data,ensure_ascii=False,indent=2)+'\n'
    if path.name=='socialshares.json':
        data=json.loads(text);data['active']=False
        for campaign in data.get('campaigns',[]):
            campaign['active']=False
            for post in campaign.get('posts',{}).values():post['active']=False
        text=json.dumps(data,ensure_ascii=False,indent=2)+'\n'
    save(path,text)
path=private/'src/Manifest.php'
text=path.read_text(encoding='utf-8-sig').replace('2026.10-commercial.4','2026.10-commercial.5')
needle="                // These exclusions describe directories, not PHP source basenames."
text=text.replace(needle,"                // Installation-specific wordmarks are opt-in assets, never release defaults.\n                if (stripos(basename($relative),'zendamu')!==false) continue;\n"+needle)
save(path,text)
path=private/'src/Builder.php'
text=path.read_text(encoding='utf-8-sig').replace("$zipName='ZendaMU-'", "$zipName='Website-'")
text=text.replace("'XAMPP_DEPENDENCIES.md']", "'XAMPP_DEPENDENCIES.md','CUSTOMIZATION.md']")
save(path,text)
print('Neutral release defaults prepared; existing installed settings and issued licenses preserved.')
