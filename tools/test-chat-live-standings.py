#!/usr/bin/env python3
"""Run bounded live ChatGOPT accuracy tests over SSH; no public quota-bypass endpoint."""
import argparse,importlib.util,json,subprocess
from pathlib import Path
root=Path(__file__).resolve().parents[1]
p=argparse.ArgumentParser(description=__doc__)
p.add_argument('snapshot',type=Path,help='Directory containing cases.json from browser-captured tables')
p.add_argument('--all',action='store_true',help='Run the full suite (default: six smoke cases)')
p.add_argument('--ids',nargs='+',help='Specific case IDs')
p.add_argument('--max-tokens',type=int,default=None,help='Separate ceiling: default 50,000 for smoke, 200,000 for full; production quotas unchanged')
p.add_argument('--output',type=Path,help='JSONL result path')
p.add_argument('--code-root',help='Optional private candidate checkout on the server')
a=p.parse_args()
if a.max_tokens is None:a.max_tokens=200000 if a.all else 50000
if not 30000<=a.max_tokens<=800000:p.error('Token ceiling must be between 30,000 and 800,000')
payload=json.loads((a.snapshot/'cases.json').read_text());payload['max_tokens']=a.max_tokens
seasons=sorted(c['id'] for c in payload['cases'] if c['id'].startswith('season-'))
smoke=['derived-average' if any(c['id']=='derived-average' for c in payload['cases']) else 'all-points','all-bracelets','host-rate','projection'] + ([seasons[-1],seasons[0]] if seasons else [])
if not a.all:
 ids=a.ids or smoke;payload['cases']=[c for c in payload['cases'] if c['id'] in ids]
if not payload['cases']:p.error('No matching cases')
spec=importlib.util.spec_from_file_location('deploy',root/'tools/deploy.py');deploy=importlib.util.module_from_spec(spec);spec.loader.exec_module(deploy)
host,user,remote,ssh=deploy.configuration(root/'.deploy.local.json');target=f'{user}@{host}'
private=f'/home/{user}/gopt-chat-qa-cli';runner=private+'/test-chat-live-standings.php'
subprocess.run(ssh+[target,f'mkdir -p {private} && chmod 700 {private} && cat > {runner}'],input=(root/'tools/test-chat-live-standings.php').read_bytes(),check=True,capture_output=True)
code_root=a.code_root or remote
import shlex
process=subprocess.Popen(ssh+[target,f'php {shlex.quote(runner)} {shlex.quote(code_root)}'],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.DEVNULL,text=True)
process.stdin.write(json.dumps(payload));process.stdin.close();output=a.output or a.snapshot/'live-results.jsonl'
try:
 with output.open('w') as dest:
  for line in process.stdout:
   try:item=json.loads(line)
   except ValueError:continue
   dest.write(json.dumps(item,ensure_ascii=False)+'\n');dest.flush()
   print(json.dumps({k:item.get(k) for k in ['id','route','tokens','seconds','rejected','error']}),flush=True)
except BaseException:
 if process.poll() is None:process.terminate()
 process.wait()
 raise
raise SystemExit(process.wait())
