const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const data = require('../gopt-data.js');
const root = path.resolve(__dirname, '..');
const csv = fs.readFileSync(path.join(root, 'data/GOPTdatav2.csv'), 'utf8');
const rows = data.parseDataFile(csv, {normalizePlayerName: true}).rows;
const actual = JSON.parse(execFileSync('php', ['-r', 'require "api/chat-lib.php"; $rows=gopt_chat_rows(file_get_contents("data/GOPTdatav2.csv")); echo json_encode(["allTime"=>gopt_chat_stats($rows), "bySeason"=>array_combine(array_unique(array_column($rows,"season")),array_map(fn($s)=>gopt_chat_stats(array_values(array_filter($rows,fn($r)=>$r["season"]===$s))),array_unique(array_column($rows,"season"))))]);'], {cwd: root, encoding:'utf8'}));
const expected = data.calculateStats(rows);
// index.html totals the displayed two-decimal night scores.
for (const r of Object.values(expected.allTime)) r.points = 0;
for (const bucket of Object.values(expected.bySeason)) for (const r of Object.values(bucket)) r.points = 0;
for (const night of data.buildNights(rows)) for (const r of night.players.values()) {
  const displayed = Number(r.points.toFixed(2));
  expected.allTime[r.player].points += displayed;
  expected.bySeason[night.season][r.player].points += displayed;
}
function compare(stats, reference) {
  assert.equal(stats.length, Object.keys(reference).length);
  for (const s of stats) {
    const r = reference[s.player]; assert.ok(r, s.player);
    assert.ok(Math.abs(s.points-r.points)<0.000001, `${s.player}: points`);
    assert.equal(s.bracelets, r.bracelets, `${s.player}: bracelets`);
    assert.equal(s.major_bracelets, r.majorBracelets, `${s.player}: major bracelets`);
  }
}
compare(actual.allTime,expected.allTime);
for (const [season,stats] of Object.entries(actual.bySeason)) compare(stats,expected.bySeason[season]);
console.log('PASS: ChatGOPT points and bracelets match the existing JavaScript standings for every player, all time and every season.');
