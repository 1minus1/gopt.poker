const assert=require('node:assert/strict'),fs=require('node:fs'),{execFileSync}=require('node:child_process'),GoptData=require('../gopt-data.js');
const roster=['Junior','Coach','Moe','Siri'];
function perms(a){return a.length?a.flatMap((p,i)=>perms(a.filter((_,j)=>j!==i)).map(rest=>[p,...rest])):[[]];}
const all=perms(roster), outs=[...new Map(all.flatMap(o=>Array.from({length:5},(_,k)=>{const out=o.slice().reverse().slice(0,k);return [JSON.stringify(out),out];}))).values()];
const fixtures=[];
for(const major of [false,true])for(const first of all)for(const out of outs)fixtures.push({date:'2099-01-01',savedAt:'2099-01-01T20:00:00Z',details:{season:'2099',host:'Coach',majorName:major?'Test major':'',isMajor:major,pointsAtStake:major?40:20,tournamentCount:2,roster},tournaments:[{outOrder:first.slice().reverse()},{outOrder:out}]});
const results=JSON.parse(execFileSync('php',['-r',`require 'api/chat-lib.php';$a=json_decode(stream_get_contents(STDIN),true);echo json_encode(array_map(fn($d)=>gopt_chat_record_analysis(gopt_chat_record_draft($d)),$a));`],{input:JSON.stringify(fixtures),encoding:'utf8',maxBuffer:30*1024*1024}));
let completions=0;
for(let i=0;i<fixtures.length;i++){
 const f=fixtures[i],r=results[i],first=f.tournaments[0].outOrder.slice().reverse(),out=f.tournaments[1].outOrder;
 const possible=new Set(),positions={};
 const scenarios=all.filter(o=>JSON.stringify(o.slice().reverse().slice(0,out.length))===JSON.stringify(out)).map(last=>{
  const csv='history_version,league,season,date,is_major,major_name,host,points_at_stake,tournament_number,is_ordered,finisher_1,finisher_2,finisher_3,finisher_4\n'+[first,last].map((o,j)=>[2,'GOPT','2099','1/1/2099',f.details.isMajor?'YES':'NO',f.details.majorName,'Coach',f.details.pointsAtStake,j+1,'YES',...o].join(',')).join('\n');
  const winner=GoptData.buildNights(GoptData.parseDataFile(csv,{normalizePlayerName:true}).rows)[0].winner;possible.add(winner);(positions[winner]??=new Set()).add(last.indexOf(winner)+1);completions++;return{last,winner};
 });
 assert.deepEqual(r.possible_winners.slice().sort(),[...possible].sort());assert.equal(r.clinched,possible.size===1?[...possible][0]:null);assert.equal(r.exact,true);
 for(const [p,statements]of Object.entries(r.conditions))for(const statement of statements){
  if(statement.startsWith('Possible final-tournament places')){const ranks=[...statement.matchAll(/\b\d+\b/g)].map(m=>Number(m[0]));assert.deepEqual(ranks,[...positions[p]].sort((a,b)=>a-b));continue;}
  const q=roster.find(q=>q!==p&&statement.includes('ahead of '+q));assert.ok(q,statement);
  for(const s of scenarios){const ahead=s.last.indexOf(p)<s.last.indexOf(q);if(s.winner===p)assert.equal(ahead,true,statement);if(statement.includes('if and only if'))assert.equal(s.winner===p,ahead,statement);}
 }
}
console.log(`PASS: ${fixtures.length} partially recorded nights and ${completions} compatible completions match the existing JavaScript scorer, including every contender, clinch, winning rank and necessary/sufficient condition.`);
