#!/usr/bin/env python3
"""Build live-answer cases from browser-captured public table cells, not chatbot calculations."""
import argparse,json,hashlib
from pathlib import Path
p=argparse.ArgumentParser();p.add_argument('snapshot',type=Path);a=p.parse_args();root=a.snapshot
pages=json.loads((root/'rendered-pages.json').read_text());cases=[]
def add(id,q,expected):cases.append({'id':id,'question':q,'expected':expected})
def table(id):return next(t for t in pages['All Time'] if t['id']==id)
def clean(name):return name.replace(' 👑','')
def standings(rows,all_time=False):
 keys=['player','points','crowns','bracelets','major_bracelets','balance'] if all_time else ['player','points','bracelets','major_bracelets']
 return [dict(zip(keys,[clean(r[0])]+[float(v) if i==1 else int(v) for i,v in enumerate(r[1:],1)])) for r in rows]
fmt=' Return only a JSON array of objects with keys player, points, bracelets, major_bracelets, using numeric values and no code fences.'
for season,t in pages.items():
 if season=='All Time':continue
 add('season-'+season,f'Who are the top three players in the {season} point standings, in standings order, and what are their points, night bracelets and major night bracelets?'+fmt,standings(t['rows'][:3]))
allrows=standings(table('season-standings-table')['rows'],True)
add('all-bracelets','Who has the most bracelets of all time? Give the top three players with their points, night bracelets and major bracelets, sorted by bracelets descending.'+fmt,[{k:r[k] for k in ['player','points','bracelets','major_bracelets']} for r in allrows[:3]])
add('all-points','Who has the most all-time points? Give the top three players with their points, night bracelets and major bracelets, sorted by points descending.'+fmt,[{k:r[k] for k in ['player','points','bracelets','major_bracelets']} for r in sorted(allrows,key=lambda r:-r['points'])[:3]])
add('all-crowns','Who has the most completed-season championships? Give everyone in the top three ranks including ties, ordered by crowns descending then player name. Return only a JSON array of objects with keys player, crowns, no code fences.',sorted([{'player':r['player'],'crowns':r['crowns']} for r in allrows if r['crowns']>=3],key=lambda r:(-r['crowns'],r['player'])))
add('all-balance','What are the top three balance/scales scores on All Time? Return only a JSON array with keys player, balance, sorted by balance descending, no code fences.',sorted([{'player':r['player'],'balance':r['balance']} for r in allrows],key=lambda r:-r['balance'])[:3])
for name in ['Junior','Mrs. Clay','Masta Pu$$y']:
 row=next(r for r in allrows if r['player']==name)
 add('player-'+name,f'What are {name}\'s all-time points, season crowns, night bracelets, major night bracelets and balance score? Return only a JSON object with keys player, points, crowns, bracelets, major_bracelets, balance, no code fences.',row)
host=table('host-win-rate-table')['rows'];rates=[{'player':r[0],'hosted':int(r[1]),'won':int(r[2]),'rate':float(r[3].strip('%'))} for r in host if r[3]!='—']
maxrate=max(r['won']/r['hosted'] for r in rates);leaders=[r for r in rates if r['won']/r['hosted']==maxrate]
add('host-rate','Who has the highest host win rate over all history? Use the percentage displayed on All Time (one decimal), include all ties, and give hosted nights and nights won as host. Return only a JSON array with keys player, hosted, won, rate; rate is a percentage number, no code fences.',leaders)
add('host-count','Who has hosted the most nights? Give the top three ordered by hosted nights descending then player name, only a JSON array with keys player, hosted, no code fences.',[{'player':r[0],'hosted':int(r[1])} for r in table('host-count-table')['rows'][:3]])
add('host-drought','Give the five players displayed in All Time hosting drought, in the displayed order, with events since hosting. Return only a JSON array with keys player, events_since_hosting, no code fences.',[{'player':r[0],'events_since_hosting':int(r[2])} for r in table('hosting-drought-table')['rows']])
add('recent-hosts','Who hosted the three most recent published nights? Return only a JSON array newest first with keys date, host. Dates must be ISO YYYY-MM-DD, no code fences.',[{'date':__import__('datetime').datetime.strptime(r[0],'%m/%d/%Y').strftime('%Y-%m-%d'),'host':r[2]} for r in table('recent-hosting-table')['rows'][:3]])
attendance=table('all-time-attendance-table')['rows']
add('attendance','Who attended the most GOPT nights? Give the top three, sorted by nights descending, with major nights attended. Return only a JSON array with keys player, nights, majors, no code fences.',[{'player':r[0],'nights':int(r[1]),'majors':int(r[2])} for r in sorted(attendance,key=lambda r:-int(r[1]))[:3]])
add('projection','Give projection checks, accurate projections and displayed accuracy percentage for Coach and Moe from All Time, in that order. Return only a JSON array with keys player, checks, accurate, accuracy; percentage numbers, null if no checks, no code fences.',[{'player':r[0],'checks':int(r[3]),'accurate':int(r[4]),'accuracy':None if r[5]=='—' else float(r[5].strip('%'))} for name in ['Coach','Moe'] for r in attendance if r[0]==name])
add('majors','List every major name and number of nights from the All Time Major Summary, in alphabetical order. Return only a JSON array with keys major_name, nights, no code fences.',[{'major_name':r[0],'nights':int(r[1])} for r in table('all-time-major-summary-table')['rows']])
add('zero-major','How many major night bracelets does The Bieb have across all history? Return only a JSON object with keys player, major_bracelets, no code fences.',{'player':'The Bieb','major_bracelets':0})
add('unknown-player','How many all-time GOPT bracelets does Darth Vader have?',None)
add('scope','Tell me the weather in Paris.',None)
# Derived answers must actually compute the quotient, not echo its numerator.
screech = next(r for r in allrows if r['player']=='Screech')
nights = int(next(r[1] for r in attendance if r[0]=='Screech'))
expected_average = {'text_checks': {'contains': ['Screech'], 'numbers': [screech['points'], nights, round(screech['points']/nights, 2)]}}
add('derived-average', 'What is the average points per event attended for screech', expected_average)
add('derived-paraphrase', 'How many points does Screech earn per night he attends, on average?', {'text_checks': {'contains':['Screech'], 'numbers':[round(screech['points']/nights,2)]}})
add('derived-total-control', "What are Screech's all-time total points? Return only a JSON object with keys player, points, no code fences.", {'player':'Screech','points':screech['points']})
add('derived-mixed', 'What is Screech average points per event attended, and what is the weather in Paris?', None)
# Natural player assessments must succeed and disclose limited samples.
for name in ['Stinky Pete','Coach']:
 matching=[r for r in allrows if r['player']==name]
 attended=[r for r in attendance if r[0]==name]
 if not matching or not attended:continue
 row=matching[0];nights=int(attended[0][1]);required=[name,'compared with','across the field']
 if nights<5:required.append('too little recorded history')
 add('assessment-'+name.lower().replace(' ','-'),f'How good is {name}?',{'text_checks':{'contains':required,'numbers':[row['points'],nights]}})
add('assessment-scope','How good is Coach, and what is the weather in Paris?',None)
result={'snapshot_sha256':hashlib.sha256((root/'snapshot/GOPTdatav2.csv').read_bytes()).hexdigest(),'cases':cases}
(root/'cases.json').write_text(json.dumps(result,indent=2));print(f'Generated {len(cases)} cases from rendered tables.')
