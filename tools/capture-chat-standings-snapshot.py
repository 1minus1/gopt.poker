#!/usr/bin/env python3
import importlib.util,subprocess,json,base64
from pathlib import Path
import argparse
root=Path(__file__).resolve().parents[1]
parser=argparse.ArgumentParser(description='Capture public live history and chatbot export over SSH; no secrets are downloaded.')
parser.add_argument('output',type=Path)
args=parser.parse_args();out=args.output;out.mkdir(parents=True,exist_ok=True)
sp=importlib.util.spec_from_file_location('d',root/'tools/deploy.py');d=importlib.util.module_from_spec(sp);sp.loader.exec_module(d)
h,u,r,ssh=d.configuration(root/'.deploy.local.json')
php='''<?php
require ROOT.'/api/chat-lib.php';
$c=gopt_with_history_lock(true,fn()=>gopt_get_current_history());$rows=gopt_chat_rows($c['text']);
$files=[];foreach(['index.html','gopt-data.js','api/chat-front-data.php','api/chat-python.php','api/chat-data.php','api/chat-lib.php'] as$f)$files[$f]=base64_encode(file_get_contents(ROOT.'/'.$f));
echo json_encode(['files'=>$files,'csv'=>base64_encode($c['text']),'metadata'=>$c['metadata'],'chat_data'=>json_decode(gopt_chat_python_data($rows,$c['text']),true)]);
'''.replace('ROOT',json.dumps(r))
p=subprocess.run(ssh+[f'{u}@{h}','php'],input=php.encode(),capture_output=True,check=True);a=json.loads(p.stdout)
for f,v in a.pop('files').items():
 dest=out/'snapshot'/f;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(base64.b64decode(v))
(out/'snapshot/GOPTdatav2.csv').write_bytes(base64.b64decode(a.pop('csv')))
(out/'snapshot/chat-data.json').write_text(json.dumps(a['chat_data'],indent=2))
(out/'snapshot/metadata.json').write_text(json.dumps(a['metadata'],indent=2))
print('Public snapshot saved:',len(a['chat_data']['tournaments']),'tournaments,',len(a['chat_data']['nights']),'nights;',len(set(n[0] for n in a['chat_data']['nights'])),'seasons.')
