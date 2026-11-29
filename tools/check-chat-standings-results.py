#!/usr/bin/env python3
"""Grade numeric live answers without a second model call; preserve failures for review."""
import argparse,json,re
from pathlib import Path
p=argparse.ArgumentParser();p.add_argument('results',type=Path);a=p.parse_args();items=[json.loads(l) for l in a.results.read_text().splitlines() if l.strip()]
def compare(expected,actual,path='answer'):
 if isinstance(expected,dict):
  if not isinstance(actual,dict):return [f'{path}: expected object, got {type(actual).__name__}']
  issues=[]
  for k,v in expected.items():
   issues+= [f'{path}.{k}: missing'] if k not in actual else compare(v,actual[k],path+'.'+k)
  if set(actual)-set(expected):issues.append(f'{path}: unexpected fields {sorted(set(actual)-set(expected))}')
  return issues
 if isinstance(expected,list):
  if not isinstance(actual,list):return [f'{path}: expected list, got {type(actual).__name__}']
  if len(expected)!=len(actual):return [f'{path}: expected {len(expected)} rows, got {len(actual)}']
  return sum((compare(e,v,f'{path}[{i}]') for i,(e,v) in enumerate(zip(expected,actual))),[])
 if isinstance(expected,(int,float)) and not isinstance(expected,bool):
  return [] if isinstance(actual,(int,float)) and abs(expected-actual)<0.00001 else [f'{path}: expected {expected}, got {actual}']
 return [] if actual==expected else [f'{path}: expected {expected!r}, got {actual!r}']
for item in items:
 issues=[];kind='pass'
 if item.get('error'):issues=[item['error']];kind='service_error'
 elif item['expected'] is None and item['id']!='unknown-player':
  if not item.get('rejected'):issues=['Unrelated topic was accepted'];kind='scope_error'
 elif item['id']=='unknown-player':
  text=item.get('answer','').lower()
  if not any(word in text for word in ['not','no record','no published','unknown','which','clarif','could']):issues=['Unknown player did not receive an uncertainty/clarification response'];kind='needs_review'
 elif item.get('rejected'):issues=['In-scope statistics question was refused'];kind='refusal'
 elif isinstance(item.get('expected'),dict) and 'text_checks' in item['expected']:
  text=item['answer'];checks=item['expected']['text_checks']
  numbers=[float(v) for v in re.findall(r'(?<![a-zA-Z])\d+(?:\.\d+)?',re.sub(r'(?<=\d),(?=\d{3}\b)','',text))]
  issues=[f'Missing name/text: {v}' for v in checks['contains'] if v.lower() not in text.lower()]
  issues += [f'Missing calculated value: {v}' for v in checks['numbers'] if not any(abs(v-n)<0.005 for n in numbers)]
  if issues:kind='data_mismatch'
 else:
  text=item['answer'].strip();text=re.sub(r'^```(?:json)?\s*|\s*```$','',text)
  try:actual=json.loads(text)
  except ValueError:issues=['Answer did not use the requested JSON data format'];kind='format'
  else:
   item['actual']=actual;issues=compare(item['expected'],actual)
   if issues:kind='data_mismatch'
 item['verdict']=kind;item['issues']=issues
summary={'cases':len(items),'passed':sum(i['verdict']=='pass' for i in items),'tokens':sum(i.get('tokens',0) for i in items),'failures':[{'id':i['id'],'verdict':i['verdict'],'issues':i['issues'],'answer':i.get('answer')} for i in items if i['verdict']!='pass']}
report=a.results.with_suffix('.graded.json');report.write_text(json.dumps({'summary':summary,'results':items},indent=2));print(json.dumps(summary,indent=2));raise SystemExit(bool(summary['failures']))
