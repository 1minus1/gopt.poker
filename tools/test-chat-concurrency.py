"""Competing processes must not reserve the same remaining allowance."""
import subprocess
import tempfile
from pathlib import Path
root = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='gopt-chat-concurrency-') as tmp:
    script = '''require "api/chat-lib.php"; $c=gopt_chat_config(); $c["store_dir"]=$argv[1]; $c["daily_tokens"]=100; $c["monthly_tokens"]=100; try {gopt_chat_reserve($c,60); echo "admitted";} catch (GoptHistoryException $e) {echo "limited";}'''
    processes = [subprocess.Popen(['php', '-r', script, tmp], cwd=root, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) for _ in range(6)]
    results = [p.communicate() for p in processes]
    assert all(p.returncode == 0 for p in processes), results
    assert sorted(out for out, err in results) == ['admitted'] + ['limited'] * 5, results
print('PASS: six concurrent budget reservations admit exactly one request.')
