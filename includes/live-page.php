<?php
/** Giao diện trang trả lời khách. Biến có sẵn: $ok, $cfg, $id. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!doctype html>
<html lang="vi"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,interactive-widget=resizes-content">
<meta name="robots" content="noindex,nofollow"><title>Trả lời khách #<?php echo (int) $id; ?></title>
<style>
*{box-sizing:border-box}html,body{height:100%;margin:0}
body{font:16px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#0f172a;background:#eef1f6}
main{height:100dvh;max-width:680px;margin:auto;display:flex;flex-direction:column;background:#fff}
header{padding:12px 14px;border-bottom:1px solid #dde3ec}
.top{display:flex;justify-content:space-between;align-items:center;gap:10px}
h1{font-size:17px;margin:0}.meta{font-size:13px;color:#526074;margin-top:2px;overflow-wrap:anywhere}
#pres{font-size:14px;font-weight:600;color:#526074;margin-top:4px}#pres:not(:empty)::before{content:"";display:inline-block;width:9px;height:9px;border-radius:50%;background:#98a4b5;margin-right:6px}
#pres.on{color:#0b7a3b}#pres.on::before{background:#17a855}
a.tel{font-weight:600;color:#1257d6}
.bar{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:10px;padding:8px 10px;border-radius:8px;background:#eef4ff;font-size:14px}
.bar.me{background:#e8f7ee}
button{font:inherit;border:0;border-radius:8px;padding:9px 14px;min-height:42px;background:#1257d6;color:#fff;font-weight:600;cursor:pointer}
button.alt{background:#fff;color:#1257d6;border:1px solid #1257d6;white-space:nowrap}
button:disabled{opacity:.5}button:focus-visible,textarea:focus-visible{outline:3px solid #8db4ff;outline-offset:1px}
#log{flex:1;overflow-y:auto;padding:14px;background:#f5f7fb}
.m{max-width:85%;width:fit-content;margin:0 0 10px;padding:8px 12px;border-radius:12px;background:#fff;border:1px solid #dde3ec;white-space:pre-wrap;overflow-wrap:anywhere}
.m small{display:block;font-size:12px;color:#526074}
.m.model,.m.owner{margin-left:auto}.m.owner{background:#1257d6;border-color:#1257d6;color:#fff}.m.owner small{color:#dbe7ff}
form{display:flex;gap:8px;align-items:flex-end;padding:10px 12px calc(10px + env(safe-area-inset-bottom));border-top:1px solid #dde3ec}
textarea{flex:1;font:inherit;resize:none;height:46px;max-height:140px;padding:10px 12px;border:1px solid #b9c4d4;border-radius:8px}
#err{color:#b42318;font-size:14px;padding:0 14px}#err:not(:empty){padding:8px 14px}
.no{margin:auto;padding:24px;text-align:center}
</style></head><body><main>
<?php if ( ! $ok ) : ?>
	<p class="no">Link này hết hạn hoặc không đúng.<br>Mở lại từ thông báo mới nhất, hoặc vào WP Admin → AI Chat → Hội thoại &amp; Lead.</p>
<?php else : ?>
<header>
	<div class="top"><h1>Khách #<?php echo (int) $id; ?></h1><span id="tel"></span></div>
	<div id="pres"></div>
	<div class="meta" id="meta">Đang tải…</div>
	<div class="bar" id="bar"><span id="who"></span><button type="button" class="alt" id="mode" hidden></button></div>
</header>
<div id="log" aria-live="polite"></div>
<div id="err" role="alert"></div>
<form id="f"><textarea id="t" maxlength="2000" placeholder="Nhập câu trả lời cho khách" aria-label="Câu trả lời"></textarea><button id="b">Gửi</button></form>
<script>
(function(){
var C=<?php echo wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ); ?>,$=function(i){return document.getElementById(i)},shown=0,human=false,busy=false,seq=0;
function p2(n){return('0'+n).slice(-2)}
function render(d,mine){
	if(mine<seq)return;
	human=d.human;
	$('bar').className='bar'+(human?' me':'');
	$('who').textContent=human?'Bạn đang trả lời, AI tạm dừng. Khách chờ quá '+C.wait+' phút thì AI trả lời thay.':'AI đang trả lời. Bạn gửi tin là AI tự dừng.';
	$('mode').hidden=false;$('mode').textContent=human?'Trả lại cho AI':'Dừng AI';
	$('pres').className=d.online?'on':'';$('pres').textContent=d.presence;
	$('meta').textContent=['Nguồn: '+d.source,d.page].filter(Boolean).join(' · ');
	$('tel').textContent='';
	if(d.phone){var a=document.createElement('a');a.className='tel';a.href='tel:'+d.phone;a.textContent=d.phone;$('tel').appendChild(a)}
	var L=$('log'),end=L.scrollHeight-L.scrollTop-L.clientHeight<80||!shown;
	for(;shown<d.msgs.length;shown++){
		var m=d.msgs[shown],e=document.createElement('div'),s=document.createElement('small'),t=new Date(m.at*1000);
		e.className='m '+(m.r==='user'?'user':m.r==='owner'?'owner':'model');
		s.textContent=(m.r==='user'?'Khách':m.r==='owner'?C.agent:C.bot)+' · '+p2(t.getHours())+':'+p2(t.getMinutes());
		e.appendChild(s);e.appendChild(document.createTextNode(m.t.replace(/\*\*/g,'')));L.appendChild(e);
	}
	if(end)L.scrollTop=L.scrollHeight;
}
function call(x,text){
	var mine=x?++seq:seq;
	return fetch(C.api,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'omit',body:JSON.stringify({id:C.id,k:C.k,do:x||'get',text:text||''})})
	.then(function(r){return r.json().then(function(d){if(!r.ok)throw new Error(d.error||'Lỗi máy chủ');return d})})
	.then(function(d){render(d,mine);$('err').textContent=''});
}
function fail(e){$('err').textContent=e&&e.message&&!/fetch|JSON|load/i.test(e.message)?e.message:'Mất kết nối, đang thử lại. Tin chưa gửi vẫn còn trong ô nhập.'}
function act(x,text){busy=true;$('b').disabled=$('mode').disabled=true;return call(x,text).then(function(){return true},function(e){fail(e);return false}).then(function(ok){busy=false;$('b').disabled=$('mode').disabled=false;return ok})}
$('f').addEventListener('submit',function(e){e.preventDefault();var v=$('t').value.trim();if(!v||busy)return;act('send',v).then(function(ok){if(ok){$('t').value='';size();$('log').scrollTop=1e9}$('t').focus()})});
$('t').addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing&&matchMedia('(pointer:fine)').matches){e.preventDefault();$('f').requestSubmit()}});
function size(){$('t').style.height='46px';$('t').style.height=Math.min($('t').scrollHeight+2,140)+'px'}
$('t').addEventListener('input',size);
$('mode').addEventListener('click',function(){if(!busy)act(human?'release':'take')});
(function loop(){(busy||document.hidden?Promise.resolve():call().catch(fail)).then(function(){setTimeout(loop,4000)})})();
})();
</script>
<?php endif; ?>
</main></body></html>
