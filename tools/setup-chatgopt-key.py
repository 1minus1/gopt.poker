#!/usr/bin/env python3
"""Prompt privately, validate a project key, then install outside the web root."""
import argparse
import getpass
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
CONFIG = ROOT.parent / 'gopt-chat-config.php'
LIMITS = {'enabled': True, 'api_key': '', 'model': 'gpt-4.1-mini',
          'ip_per_minute': 0, 'ip_per_day': 25,
          'daily_tokens': 0, 'monthly_tokens': 0,
          'max_output_tokens': 1600}


def php_config(config):
    payload = json.dumps(config, ensure_ascii=True).replace('\\', '\\\\').replace("'", "\\'")
    return "<?php\n// Private ChatGOPT configuration; keep outside Git and the web root.\nreturn json_decode('" + payload + "', true, 512, JSON_THROW_ON_ERROR);\n"


def validate(key, model):
    body = json.dumps({'model': model, 'input': 'Reply OK.', 'max_output_tokens': 16, 'store': False}).encode()
    req = urllib.request.Request('https://api.openai.com/v1/responses', data=body,
                                 headers={'Authorization': 'Bearer ' + key, 'Content-Type': 'application/json'})
    try:
        with urllib.request.urlopen(req, timeout=30) as response:
            result = json.load(response)
    except urllib.error.HTTPError as error:
        # Never print response bodies: auth errors can contain credential fragments.
        hints = {401: 'The key was rejected. Create a new project key.',
                 403: 'The key lacks permission for this model or Responses API.',
                 429: 'Check API billing, credits, and project limits.'}
        raise RuntimeError(hints.get(error.code, 'OpenAI did not accept the test request.')) from None
    except (urllib.error.URLError, TimeoutError):
        raise RuntimeError('Could not connect to OpenAI; no key was installed.') from None
    if result.get('status') != 'completed':
        raise RuntimeError('The model test did not complete; no key was installed.')


def install_local(config):
    if CONFIG.is_symlink():
        raise RuntimeError('Refusing a symbolic-link configuration path.')
    fd, temp = tempfile.mkstemp(prefix='.chatgopt-config-', dir=CONFIG.parent)
    try:
        with os.fdopen(fd, 'w') as f:
            f.write(php_config(config))
            f.flush()
            os.fsync(f.fileno())
        subprocess.run(['php', '-l', temp], stdout=subprocess.DEVNULL, check=True)
        os.replace(temp, CONFIG)
        os.chmod(CONFIG, 0o600)
    finally:
        if os.path.exists(temp):
            os.unlink(temp)


def install_server(config):
    sys.path.insert(0, str(ROOT / 'tools'))
    import deploy
    host, user, directory, ssh = deploy.configuration(ROOT / '.deploy.local.json')
    remote = str(Path(directory).parent / 'gopt-chat-config.php')
    import shlex
    path = shlex.quote(remote)
    # Secret travels over SSH stdin, never as an argument, shell text, or stdout.
    command = (f'umask 077; test ! -L {path} || exit 1; '
               f'tmp=$(mktemp {path}.XXXXXX) || exit 1; '
               'trap \'rm -f "$tmp"\' EXIT; cat > "$tmp"; '
               f'php -l "$tmp" >/dev/null && chmod 600 "$tmp" && mv "$tmp" {path}')
    subprocess.run(ssh + [user + '@' + host, command], input=php_config(config), text=True, check=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--server', action='store_true', help='Also install on the configured DreamHost server')
    args = parser.parse_args()
    if not sys.stdin.isatty():
        raise RuntimeError('Run this in a terminal so the API key can be entered without echo.')
    # Preserve privately customized limits. Capture JSON without printing any credential.
    config = dict(LIMITS)
    if CONFIG.exists():
        encoded = subprocess.check_output(['php', '-r', 'echo json_encode(require $argv[1]);', str(CONFIG)], text=True)
        existing = json.loads(encoded)
        if isinstance(existing, dict):
            config.update(existing)
    print('Use a dedicated ChatGOPT project key. Set the project monthly hard spend limit to $5 first.')
    key = getpass.getpass('OpenAI API key (hidden): ').strip()
    if not key or any(c.isspace() for c in key):
        raise RuntimeError('Enter a nonempty API key without whitespace.')
    validate(key, config['model'])
    config['api_key'] = key
    config['enabled'] = True
    if args.server:
        server_config = {k: v for k, v in config.items() if k != 'store_dir'}
        install_server(server_config)
    install_local(config)
    print('Key validated and private configuration installed locally' + (' and on DreamHost.' if args.server else '.'))
    print('The key was not printed. This does not deploy the ChatGOPT page or configure OpenAI billing limits.')


if __name__ == '__main__':
    try:
        main()
    except (RuntimeError, subprocess.CalledProcessError) as error:
        print('Setup stopped: ' + str(error), file=sys.stderr)
        sys.exit(1)
    except KeyboardInterrupt:
        print('\nSetup canceled; no key printed.', file=sys.stderr)
        sys.exit(1)
