const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const {execFileSync} = require('node:child_process');
const GoptData = require('../gopt-data.js');
const csv = fs.readFileSync('data/GOPTdatav2.csv','utf8');
const parsedData = GoptData.parseDataFile(csv,{normalizePlayerName:true});
const nights = GoptData.buildNights(parsedData.rows);
const sampleDate = GoptData.localDateKeyFromTimestamp(nights.at(-1).timestamp);
const matrixData = [{id:'old',name:'Old',deltaLockedDateId:sampleDate,updatedAt:'2026-01-01',createdAt:'2025-01-01',responses:{Coach:{[sampleDate]:'OUT'}}}, {id:'new',name:'Latest',deltaLockedDateId:sampleDate,updatedAt:'2026-10-06',createdAt:'2025-01-01',responses:{Coach:{[sampleDate]:'IN'},Moe:{[sampleDate]:'DOUBTFUL'},Absent:{[sampleDate]:'OUT'},Ignored:{[sampleDate]:''}}}];
const html=fs.readFileSync('index.html','utf8');
// Run the front page's actual data functions, outside its DOM rendering callback.
function source(name) {
 const start=html.indexOf('function '+name+'('); assert.ok(start>=0,name);
 const end=html.indexOf('\n        function ',start+9);
 return html.slice(start,end<0?html.length:end).trim();
}
const context={GoptData,parsedData,matrixData,MATRIX_STATUS_INFO:{OUT:1,DOUBTFUL:1,QUESTIONABLE:1,PROBABLE:1},Map,Set,Date,Intl};
vm.createContext(context);
for(const name of ['formatHostName','getMatrixDeltaLockedDateId','buildMatrixProjectionByDate','isProjectionAccurate','getProjectionForDateKey','buildAllTimeNights','formatHostingDate','getHostingEventLabel','getAllPlayers','getHostedNights','buildHostCountRows','buildHostWinRateRows','buildHostingDroughtRows','buildProjectionAccuracyByPlayer','buildAllTimeAttendanceRows','buildAllTimeMajorSummaryRows','buildAllTimeWinRateRows']) vm.runInContext(source(name),context);

const actual=JSON.parse(execFileSync('php',['-r',`require 'api/chat-lib.php'; $rows=gopt_chat_rows(file_get_contents('data/GOPTdatav2.csv'));$m=json_decode(stream_get_contents(STDIN),true);echo gopt_chat_python_data($rows,file_get_contents('data/GOPTdatav2.csv'),$m);`],{input:JSON.stringify(matrixData),encoding:'utf8'}));
const stats=new Map(Object.entries(actual.front_page_all_time.player_stats));
for(const [name,s] of stats) assert.equal(name,s.player,'Summary identity is its canonical name, never its row index');
for(const n of nights) {
 const exported=actual.nights[n.eventNumber-1];assert.equal(exported[5],GoptData.normalizePlayerNameForDisplay(n.host));assert.equal(exported[6],n.majorName);assert.equal(exported[7],n.eventNumber);
}
for(const r of context.buildHostCountRows()) assert.equal(stats.get(r.player).hosted_nights,r.count);
for(const r of context.buildHostWinRateRows()) {const s=stats.get(r.player);assert.equal(s.hosted_nights,r.hosted);assert.equal(s.won_as_host,r.wonAsHost);assert.equal(s.host_win_rate,r.winRate);}
for(const r of context.buildHostingDroughtRows()) {const s=stats.get(r.player);assert.equal(s.events_since_hosting,r.eventsSince);assert.equal(s.last_hosted===null?'Never':context.formatHostingDate(new Date(s.last_hosted+'T12:00:00').getTime()/1000),r.lastHosted);}
for(const r of context.buildAllTimeAttendanceRows()) {const s=stats.get(r.player);assert.equal(s.nights_attended||0,r.nights);assert.equal(s.major_nights_attended||0,r.majors);assert.equal(s.projection_checks,r.projectionChecks);assert.equal(s.accurate_projections,r.accurateProjections);}
for(const r of context.buildAllTimeWinRateRows()) assert.equal(stats.get(r.player).bracelet_rate,r.winRate);
for(const r of context.buildAllTimeMajorSummaryRows()) {const m=actual.front_page_all_time.major_summary.find(x=>x.major_name===r.majorName);assert.equal(m.nights,r.number);const names=Object.entries(m.wins_by_player).sort((a,b)=>b[1]-a[1]||a[0].localeCompare(b[0])).slice(0,3).map(([p,n])=>`${p} (${n})`).join(', ');assert.equal(names,r.mostFrequentWinners);}
const seasonStats=GoptData.calculateStats(parsedData.rows).bySeason;
const champions={};
for(const [season,bucket] of Object.entries(seasonStats)) {
 if(season===String(new Date().getFullYear()))continue;
 const seasonNights=nights.filter(n=>n.season===season);const last=seasonNights.at(-1);
 const rank=Object.entries(bucket).map(([player,s])=>({player,points:seasonNights.reduce((sum,n)=>sum+(n.players.has(player)?Number(n.players.get(player).points.toFixed(2)):0),0),bracelets:s.bracelets,lastEventRank:last.players.get(player)?.finalPlace??Infinity}));
 rank.sort((a,b)=>Number(b.points.toFixed(2))-Number(a.points.toFixed(2))||b.bracelets-a.bracelets||a.lastEventRank-b.lastEventRank||a.player.localeCompare(b.player));champions[season]=rank[0].player;
}
assert.deepEqual(actual.front_page_all_time.season_champions,champions);
for(const s of stats.values()) if(s.points!==undefined){assert.equal(s.season_championships,Object.values(champions).filter(p=>p===s.player).length);assert.equal(s.balance_stat,s.bracelets+s.major_bracelets+2*s.season_championships);}
console.log('PASS: full night hosts, counts, host win rates, droughts, attendance/projection accuracy, majors, win rates, crowns and balance match All Time.');
