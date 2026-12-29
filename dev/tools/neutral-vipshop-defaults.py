"""Keep package placeholders out of live payment settings; installed config is untouched."""
from pathlib import Path
import json, shutil
root=Path(__file__).resolve().parents[2]
private=root/'license/private/commercial'
path=private/'defaults/vipshop.json'
backup=private/'backups/commercial-payment-urls/vipshop.json'
if not backup.exists():
    backup.parent.mkdir(parents=True,exist_ok=True)
    shutil.copy2(path,backup)
data=json.loads(path.read_text(encoding='utf-8'))
fields=['site_base_url','paypal_webhook_url','paypal_return_url','paypal_cancel_url','mercadopago_webhook_url',
        'mercadopago_return_url','mercadopago_pending_url','mercadopago_cancel_url',
        'tebex_return_url','tebex_cancel_url','tebex_webhook_url',
        'paymentwall_return_url','paymentwall_cancel_url','paymentwall_webhook_url']
for field in fields:data[field]=''
path.write_text(json.dumps(data,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print('Commercial payment URLs now derive from the configured or detected site; installed settings unchanged.')
