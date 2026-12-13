<?php

if (!empty($GLOBALS['nx_chat_widget_done'])) return;
$GLOBALS['nx_chat_widget_done'] = true;
?>
<div id="nxChat" data-api="chat-api.php">
  <button type="button" class="nxc-fab" aria-label="Open the Nexora assistant" aria-expanded="false">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.9A8 8 0 1 1 21 12z"/><path d="M8.5 11h.01M12 11h.01M15.5 11h.01"/></svg>
  </button>
  <section class="nxc-panel" role="dialog" aria-label="Nexora assistant" hidden>
    <header class="nxc-head">
      <div><b>Nexora Assistant</b><small>Admission, exam, scholarships, fees</small></div>
      <button type="button" class="nxc-x" aria-label="Close">&times;</button>
    </header>
    <div class="nxc-log" aria-live="polite"></div>
    <div class="nxc-chips"></div>
    <form class="nxc-form" autocomplete="off">
      <input type="text" maxlength="800" placeholder="Ask anything, e.g. about scholarships" aria-label="Your question">
      <button type="submit" aria-label="Send"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg></button>
    </form>
  </section>
</div>
<style>
#nxChat{--c:#0f1d3a;--a:#c99b32;font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#1d2433}
#nxChat *{box-sizing:border-box}
#nxChat .nxc-m,#nxChat .nxc-m p,#nxChat .nxc-m li{text-align:left;font-size:14px;line-height:1.5;letter-spacing:0;color:inherit}
#nxChat .nxc-m li{list-style:disc;margin:2px 0;padding:0}
#nxChat .nxc-m li::before{display:none}
#nxChat .nxc-head small{display:block;line-height:1.3;white-space:nowrap}
#nxChat .nxc-fab{position:fixed;right:24px;bottom:92px;z-index:10001;width:58px;height:58px;border-radius:50%;border:0;background:var(--c);color:#fff;cursor:pointer;box-shadow:0 6px 20px rgba(15,29,58,.35);display:grid;place-items:center;padding:0}
#nxChat .nxc-fab svg,#nxChat .nxc-form svg{width:26px;height:26px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
#nxChat .nxc-fab:hover{background:#1b2d57}
#nxChat .nxc-panel{position:fixed;right:24px;bottom:160px;z-index:10002;width:370px;max-width:calc(100vw - 24px);height:540px;max-height:calc(100vh - 180px);background:#fff;border-radius:14px;box-shadow:0 12px 40px rgba(15,29,58,.28);display:flex;flex-direction:column;overflow:hidden}
#nxChat .nxc-panel[hidden]{display:none}
#nxChat .nxc-head{display:flex;align-items:center;justify-content:space-between;padding:14px 16px;background:var(--c);color:#fff}
#nxChat .nxc-head b{display:block;font-size:15px}
#nxChat .nxc-head small{color:#c9d3e6;font-size:12px}
#nxChat .nxc-x{background:none;border:0;color:#fff;font-size:26px;line-height:1;cursor:pointer;padding:0 4px}
#nxChat .nxc-log{flex:1;overflow-y:auto;padding:14px;background:#f4f6fa;display:flex;flex-direction:column;gap:10px}
#nxChat .nxc-m{max-width:86%;padding:9px 12px;border-radius:12px;word-wrap:break-word;white-space:normal}
#nxChat .nxc-m.u{align-self:flex-end;background:var(--c);color:#fff;border-bottom-right-radius:4px}
#nxChat .nxc-m.b{align-self:flex-start;background:#fff;border:1px solid #e1e6ef;border-bottom-left-radius:4px}
#nxChat .nxc-m.b a{color:#2756d0;text-decoration:underline}
#nxChat .nxc-m ul{margin:4px 0;padding-left:18px}
#nxChat .nxc-m p{margin:0 0 6px}
#nxChat .nxc-m p:last-child{margin:0}
#nxChat .nxc-typing{display:inline-flex;gap:4px}
#nxChat .nxc-typing i{width:6px;height:6px;border-radius:50%;background:#9aa6bd;animation:nxcb 1s infinite}
#nxChat .nxc-typing i:nth-child(2){animation-delay:.15s}#nxChat .nxc-typing i:nth-child(3){animation-delay:.3s}
@keyframes nxcb{0%,80%,100%{opacity:.3}40%{opacity:1}}
#nxChat .nxc-chips{display:flex;flex-wrap:wrap;gap:6px;padding:8px 12px 0;background:#fff}
#nxChat .nxc-chips button{border:1px solid #d6dcea;background:#fff;border-radius:999px;padding:5px 11px;font-size:12.5px;cursor:pointer;color:var(--c)}
#nxChat .nxc-chips button:hover{border-color:var(--a)}
#nxChat .nxc-form{display:flex;gap:8px;padding:10px 12px 12px;background:#fff}
#nxChat .nxc-form input{flex:1;min-width:0;height:42px;border:1px solid #d6dcea;border-radius:10px;padding:0 12px;font:inherit;color:inherit;background:#fff}
#nxChat .nxc-form input:focus{outline:2px solid var(--a);outline-offset:0}
#nxChat .nxc-form button{width:44px;height:42px;border:0;border-radius:10px;background:var(--c);color:#fff;cursor:pointer;display:grid;place-items:center;padding:0}
#nxChat .nxc-form button svg{width:20px;height:20px}
@media(max-width:480px){#nxChat .nxc-panel{right:12px;bottom:84px;height:calc(100vh - 110px)}#nxChat .nxc-fab{right:16px;bottom:20px}}
</style>
<script>
(function(){
  var root=document.getElementById('nxChat'); if(!root) return;
  var api=root.getAttribute('data-api'), fab=root.querySelector('.nxc-fab'), panel=root.querySelector('.nxc-panel');
  var log=root.querySelector('.nxc-log'), chips=root.querySelector('.nxc-chips'), form=root.querySelector('.nxc-form'), input=form.querySelector('input');
  var KEY='nxChatHistory', hist=[], busy=false;
  try{hist=JSON.parse(sessionStorage.getItem(KEY)||'[]')||[]}catch(e){hist=[]}
  var CHIPS=['Scholarship details','How do I apply?','Entrance exam rules','Book or change exam slot','Tuition fees','Student login help'];

  function esc(s){return String(s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
  /* tiny safe markdown: **bold**, [text](link), lists, paragraphs */
  function md(t){
    var lines=esc(t).split(/\n/), out='', list=false;
    lines.forEach(function(l){
      l=l.replace(/\*\*([^*]+)\*\*/g,'<b>$1</b>').replace(/\[([^\]]+)\]\(([^)\s]+)\)/g,function(m,txt,url){
        url=url.replace(/&amp;/g,'&');
        if(!/^(https?:\/\/|[a-z0-9\-_.\/]+\.php|mailto:)/i.test(url)||/^javascript:/i.test(url)) return txt;
        return '<a href="'+esc(url)+'"'+(/^https?:/i.test(url)?' target="_blank" rel="noopener"':'')+'>'+txt+'</a>';
      });
      var li=l.match(/^\s*(?:[-*]|\d+\.)\s+(.*)$/);
      if(li){if(!list){out+='<ul>';list=true}out+='<li>'+li[1]+'</li>';return}
      if(list){out+='</ul>';list=false}
      if(l.trim()) out+='<p>'+l+'</p>';
    });
    if(list) out+='</ul>';
    return out;
  }
  function add(role,text){
    var d=document.createElement('div'); d.className='nxc-m '+(role==='user'?'u':'b');
    if(role==='user') d.textContent=text; else d.innerHTML=md(text);
    log.appendChild(d); log.scrollTop=log.scrollHeight; return d;
  }
  function save(){try{sessionStorage.setItem(KEY,JSON.stringify(hist.slice(-20)))}catch(e){}}
  function draw(){
    log.innerHTML='';
    add('assistant','Hello! I am the Nexora assistant. Ask me about **admission**, the **online entrance exam**, **scholarships**, **tuition fees**, programs or the student portal.');
    hist.forEach(function(h){add(h.role,h.text)});
    chips.innerHTML=''; if(hist.length) return;
    CHIPS.forEach(function(c){var b=document.createElement('button');b.type='button';b.textContent=c;b.onclick=function(){send(c)};chips.appendChild(b)});
  }
  function send(text){
    text=String(text||'').trim(); if(!text||busy) return;
    busy=true; chips.innerHTML=''; add('user',text); input.value='';
    var wait=add('assistant',''); wait.innerHTML='<span class="nxc-typing"><i></i><i></i><i></i></span>';
    fetch(api,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({message:text,history:hist.slice(-8)})})
      .then(function(r){return r.json().catch(function(){return{}}).then(function(j){if(!r.ok)throw new Error(j.message||'Sorry, something went wrong.');return j})})
      .then(function(j){wait.innerHTML=md(j.answer);hist.push({role:'user',text:text},{role:'assistant',text:j.answer});save()})
      .catch(function(e){wait.innerHTML=md(e.message||'Sorry, the assistant is not available right now.')})
      .then(function(){busy=false;log.scrollTop=log.scrollHeight;input.focus()});
  }
  function toggle(open){
    panel.hidden=!open; fab.setAttribute('aria-expanded',open?'true':'false');
    if(open){if(!log.children.length)draw();input.focus()}
  }
  fab.addEventListener('click',function(){toggle(panel.hidden)});
  root.querySelector('.nxc-x').addEventListener('click',function(){toggle(false);fab.focus()});
  document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!panel.hidden)toggle(false)});
  form.addEventListener('submit',function(e){e.preventDefault();send(input.value)});
})();
</script>
