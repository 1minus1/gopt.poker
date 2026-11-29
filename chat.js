(() => {
  'use strict';
  const form = document.querySelector('#chat-form');
  const question = document.querySelector('#chat-question');
  const send = document.querySelector('#chat-send');
  const status = document.querySelector('#chat-status');
  const log = document.querySelector('#chat-log');
  let messages = [];
  let busy = false;
  let available = false;
  let consultationPending = new URLSearchParams(location.search).get('consult') === 'matrix';
  const consultationQuestion = 'Consult the Matrix: who is still in bracelet contention, and what needs to happen for each person to win?';
  if (consultationPending) history.replaceState(null, '', location.pathname);

  let liveRecord = null;
  async function showRecordDraft() {
    const note = document.querySelector('#chat-record-draft'), button = document.querySelector('#chat-consult-matrix');
    try {
      const response = await fetch('api/live-record.php', {cache:'no-store'});
      if (!response.ok) throw new Error();
      liveRecord = await response.json();
      note.hidden = !liveRecord.active; button.hidden = !liveRecord.active;
      note.textContent = liveRecord.active ? `Live event: ${liveRecord.draft.date}, ${liveRecord.draft.details.roster.length} players. Shared results are included with your questions.` : '';
    } catch { note.hidden=false; note.textContent='Live event status is temporarily unavailable.'; button.hidden=true; }
  }
  document.querySelector('#chat-consult-matrix').addEventListener('click',()=>{
    if(busy || !available)return;
    consultationPending=true; question.value=consultationQuestion; form.requestSubmit();
  });
  window.addEventListener('focus', showRecordDraft);
  setInterval(showRecordDraft,5000);
  showRecordDraft();
  function controls() {
    send.disabled = busy || !available;
    document.querySelector('#chat-consult-matrix').disabled = busy || !available;
    question.disabled = busy;
    log.setAttribute('aria-busy', String(busy));
    document.querySelectorAll('[data-question]').forEach(button => { button.disabled = busy; });
  }
  function addMessage(role, text, sources = []) {
    const article = document.createElement('article');
    article.className = `chat-message chat-${role}`;
    const heading = document.createElement('h2');
    heading.textContent = role === 'user' ? 'You' : 'ChatGOPT';
    const paragraph = document.createElement('p');
    const safeSource = source => {
      if (['rules.html', 'data.html', 'index.html', 'record.html'].includes(source.url)) return true;
      if (source.external !== true) return false;
      try { const url = new URL(source.url); return url.protocol === 'https:' && !url.username && !url.password; } catch { return false; }
    };
    const citations = new Map(sources.filter(safeSource).filter(s => Number.isInteger(s.citation)).map(s => [s.citation, s]));
    let cursor = 0;
    for (const match of text.matchAll(/\[(\d+)\]/g)) {
      const source = citations.get(Number(match[1]));
      if (!source) continue;
      paragraph.append(document.createTextNode(text.slice(cursor, match.index)));
      const citation = document.createElement('a'); citation.href = source.url; citation.textContent = match[0]; citation.rel = 'noopener noreferrer'; citation.target = '_blank';
      paragraph.append(citation); cursor = match.index + match[0].length;
    }
    paragraph.append(document.createTextNode(text.slice(cursor)));
    article.append(heading, paragraph);
    for (const source of sources) {
      // Only site links or validated provider citations are clickable; no model HTML.
      if (!safeSource(source)) continue;
      const link = document.createElement('a');
      link.className = 'chat-source'; link.href = source.url; link.textContent = source.label;
      if (source.external) { link.rel = 'noopener noreferrer'; link.target = '_blank'; }
      article.append(link);
    }
    log.append(article); log.scrollTop = log.scrollHeight;
  }
  document.querySelectorAll('[data-question]').forEach(button => {
    button.addEventListener('click', () => { question.value = button.dataset.question; question.focus(); });
  });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !available) return;
    const text = question.value.trim();
    const recordSummary = consultationPending && text === consultationQuestion;
    consultationPending = false;
    if (!text) return;
    if (new TextEncoder().encode(text).length > 2000) { status.textContent = 'Please shorten your question.'; return; }
    // Preserve complete user/assistant pairs and stay below the server byte ceiling.
    let context = messages.slice(-8);
    const user = { role: 'user', content: text };
    while (context.length && new TextEncoder().encode(JSON.stringify({ messages: [...context, user] })).length > 15000) context = context.slice(2);
    addMessage('user', text);
    busy = true; controls(); status.textContent = 'Working on your answer…';
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 175000);
    try {
      const response = await fetch('api/chat', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ messages: [...context, user], record_summary: recordSummary }), signal: controller.signal });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'ChatGOPT is temporarily unavailable.');
      if (typeof data.answer !== 'string') throw new Error('ChatGOPT could not finish that answer.');
      addMessage('assistant', data.answer, data.sources || []);
      // Rejected questions cannot become context for subsequent attempts.
      if (!data.rejected) messages = [...context, user, { role: 'assistant', content: data.answer }];
      question.value = ''; status.textContent = 'Ready for your next question.';
    } catch (error) {
      status.textContent = error.name === 'AbortError' ? 'That request took too long. Please try again shortly.' : error.message;
    } finally { clearTimeout(timeout); busy = false; controls(); question.focus(); }
  });
  fetch('api/chat').then(response => { if (!response.ok) throw new Error(); return response.json(); }).then(data => {
    available = data.available === true;
    status.textContent = available ? 'Ready for your question.' : 'ChatGOPT is not available yet. Please check back soon.';
    controls();
    if (consultationPending && available) {
      question.value = consultationQuestion;
      form.requestSubmit();
    }
  }).catch(() => { status.textContent = 'ChatGOPT is temporarily unavailable. Please check back soon.'; controls(); });
})();
