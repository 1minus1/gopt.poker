const assert=require('node:assert/strict');
const fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const GoptData=require('../gopt-data.js');
const csv=fs.readFileSync(process.argv[2]||'data/GOPTdatav2.csv','utf8');
const parsed=GoptData.parseDataFile(csv,{normalizePlayerName:true});
const nights=GoptData.buildNights(parsed.rows);
const backend=JSON.parse(execFileSync('php',['-r',`require 'api/chat-lib.php';$csv=stream_get_contents(STDIN);$rows=gopt_chat_rows($csv);echo json_encode(gopt_chat_front_data($rows,gopt_chat_nights($rows),[]));`],{input:csv,encoding:'utf8'}));
let checks=0;const seasons=[...new Set(nights.map(n=>n.season))];
for(const season of seasons){
 const filtered=nights.filter(n=>n.season===season),latest=filtered.at(-1),totals=new Map();
 for(const night of filtered)for(const [player,p] of night.players){
  if(!totals.has(player))totals.set(player,{player,points:0,bracelets:0,major_bracelets:0,nights_attended:0,major_nights_attended:0,last_event_rank:latest.players.get(player)?.finalPlace??Infinity});
  const s=totals.get(player);s.points+=Number(p.points.toFixed(2));s.nights_attended++;
  if(night.isMajor==='YES')s.major_nights_attended++;
  if(night.winner===player){s.bracelets++;if(night.isMajor==='YES')s.major_bracelets++;}
 }
 const expected=[...totals.values()].sort((a,b)=>Number(b.points.toFixed(2))-Number(a.points.toFixed(2))||b.bracelets-a.bracelets||a.last_event_rank-b.last_event_rank||a.player.localeCompare(b.player));
 const actual=backend.season_standings[season];assert.deepEqual(actual.map(r=>r.player),expected.map(r=>r.player),'Full official season order '+season);checks++;
 for(let i=0;i<expected.length;i++)for(const field of ['points','bracelets','major_bracelets','nights_attended','major_nights_attended']){assert.equal(actual[i][field],field==='points'?Number(expected[i][field].toFixed(2)):expected[i][field],season+' '+expected[i].player+' '+field);checks++;}
}
console.log(`PASS: ${checks} independent JS/PHP season values and ranking checks across ${seasons.length} seasons; no model calls.`);
