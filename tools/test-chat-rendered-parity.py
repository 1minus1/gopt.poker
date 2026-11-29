#!/usr/bin/env python3
"""Zero-token check of browser-captured displayed cells against chatbot data export."""
import argparse,json
from pathlib import Path
p=argparse.ArgumentParser();p.add_argument('snapshot',type=Path);a=p.parse_args();root=a.snapshot
pages=json.loads((root/'rendered-pages.json').read_text());data=json.loads((root/'snapshot/chat-data.json').read_text());stats=data['front_page_all_time']['player_stats'];checks=0

def equal(expected,actual,label):
 global checks
 checks+=1
 if isinstance(expected,(int,float)):assert abs(expected-actual)<.00001,(label,expected,actual)
 else:assert expected==actual,(label,expected,actual)
def table(id):return next(t for t in pages['All Time'] if t['id']==id)
for row in table('season-standings-table')['rows']:
 name=row[0];s=stats[name]
 for col,key in [(1,'points'),(2,'season_championships'),(3,'bracelets'),(4,'major_bracelets'),(5,'balance_stat')]:equal(float(row[col]),s[key],(name,key))
for season,t in pages.items():
 if season=='All Time':continue
 agg={};last={}
 for n in data['nights']:
  if n[0]!=season:continue
  last={data['players'][p[0]]:p[2] for p in n[4]}
  for pid,points,rank in n[4]:
   name=data['players'][pid];s=agg.setdefault(name,[0.,0,0]);s[0]+=points
   if pid==n[3]:s[1]+=1;s[2]+=int(n[2])
 order=sorted(agg,key=lambda name:(-round(agg[name][0],2),-agg[name][1],last.get(name) if last.get(name) is not None else float('inf'),name))
 equal([r[0].replace(' 👑','') for r in t['rows']],order,(season,'standings order'))
 for row in t['rows']:
  name=row[0].replace(' 👑','');s=agg[name]
  for i in range(3):equal(float(row[i+1]),round(s[i],2),(season,name,i))
for row in table('host-win-rate-table')['rows']:
 s=stats[row[0]]
 for col,key in [(1,'hosted_nights'),(2,'won_as_host')]:equal(int(row[col]),s[key],(row[0],key))
 equal(None if row[3]=='—' else float(row[3].strip('%')),None if s['host_win_rate'] is None else float(f"{100*s['host_win_rate']:.1f}"),(row[0],'host rate'))
for row in table('all-time-attendance-table')['rows']:
 s=stats[row[0]]
 for col,key in [(1,'nights_attended'),(2,'major_nights_attended'),(3,'projection_checks'),(4,'accurate_projections')]:equal(int(row[col]),s[key],(row[0],key))
 equal(None if row[5]=='—' else float(row[5].strip('%')),None if s['projection_accuracy'] is None else float(f"{100*s['projection_accuracy']:.1f}"),(row[0],'projection rate'))
for row in table('all-time-major-summary-table')['rows']:
 m=next(m for m in data['front_page_all_time']['major_summary'] if m['major_name']==row[0]);equal(int(row[1]),m['nights'],(row[0],'major nights'))
 winners=sorted(m['wins_by_player'].items(),key=lambda x:(-x[1],x[0]))[:3];equal(row[2],', '.join(f'{p} ({n})' for p,n in winners),(row[0],'frequent winners'))
for row in table('host-count-table')['rows']:equal(int(row[1]),stats[row[0]]['hosted_nights'],(row[0],'host count'))
for row in table('hosting-drought-table')['rows']:equal(int(row[2]),stats[row[0]]['events_since_hosting'],(row[0],'drought'))
print(f'PASS: {checks} displayed values/orders match chatbot data across All Time and {len(pages)-1} season pages. No model calls.')
