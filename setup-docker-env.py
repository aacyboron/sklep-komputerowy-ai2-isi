"""Przygotowanie brakujących plików środowiska przed uruchomieniem Compose."""

import base64
from pathlib import Path
import re
import secrets


root = Path(__file__).resolve().parent
root_env = root / '.env'
app_env = root / 'laravel' / '.env'


def create_if_missing(path, contents):
    try:
        with path.open('x', encoding='utf-8', newline='') as stream:
            stream.write(contents)
        return True
    except FileExistsError:
        return False


if create_if_missing(root_env, (root / '.env.example').read_text(encoding='utf-8')):
    print('Utworzono .env z .env.example.')

if not app_env.exists():
    contents = (root / 'laravel' / '.env.example').read_text(encoding='utf-8')
    values = {
        'APP_KEY': 'base64:' + base64.b64encode(secrets.token_bytes(32)).decode('ascii'),
        'JWT_SECRET': secrets.token_hex(32),
    }
    root_contents = root_env.read_text(encoding='utf-8-sig')
    for name in ('DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'):
        match = re.search(rf'^{name}=(.*)$', root_contents, re.MULTILINE)
        if match:
            values[name] = match.group(1).rstrip('\r')
    port = re.search(r'^NGINX_PORT=(\d+)\s*$', root_contents, re.MULTILINE)
    if port:
        values['APP_URL'] = 'http://localhost' + ('' if port.group(1) == '80' else ':' + port.group(1))
    for name, value in values.items():
        contents = re.sub(rf'^{name}=.*$', lambda match: f'{name}={value}', contents, flags=re.MULTILINE)
    if create_if_missing(app_env, contents):
        print('Utworzono laravel/.env i wygenerowano klucze aplikacji.')
