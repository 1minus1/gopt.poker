"""Check complete-CSV weekday win leaders against independent Python arithmetic."""
import csv
from collections import Counter, defaultdict
from datetime import datetime
import json
from pathlib import Path
import subprocess

root = Path(__file__).resolve().parents[1]
wins = defaultdict(Counter)
with (root / 'data/GOPTdatav2.csv').open(newline='') as f:
    for row in csv.DictReader(f):
        day = datetime.strptime(row['date'], '%m/%d/%Y').strftime('%A')
        winner = row['finisher_1'].strip().replace('Mrs. Clay Matthews', 'Mrs. Clay')
        wins[day][winner] += 1
expected = {(day, player, count) for day, counts in wins.items()
            for player, count in counts.items() if count == max(counts.values())}
query = {'unit': 'tournaments', 'metric': 'wins', 'group_by': ['weekday', 'player'],
         'season': '', 'since': '', 'until': '', 'majors': 'all', 'players': [],
         'weekdays': [], 'ranking': 'leaders', 'limit': 20, 'minimum_sample': 1}
script = ('require "api/chat-lib.php"; $r=gopt_chat_rows(file_get_contents("data/GOPTdatav2.csv")); '
          'echo json_encode(gopt_chat_analyze($r,json_decode($argv[1],true)));')
result = json.loads(subprocess.check_output(['php', '-r', script, json.dumps(query)], cwd=root))
actual = {(r['group']['weekday'], r['group']['player'], r['value']) for r in result['results']}
assert actual == expected, (actual, expected)
assert result['events_considered'] == sum(sum(counts.values()) for counts in wins.values())
assert not result['truncated']
print('PASS: every weekday winner and tied count matches independent Python over the complete CSV.')
