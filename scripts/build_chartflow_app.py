"""Siapkan salinan screener untuk chartflow.my.id/app/<pasar>/ (dipakai langkah kirim FTP).

Pemakaian: python scripts/build_chartflow_app.py <id|us> <folder keluaran>
"""
import shutil
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
market, out = sys.argv[1], Path(sys.argv[2])
GH = "https://sultanamra3-arch.github.io"
if out.exists():
    shutil.rmtree(out)
if Path(str(out) + "_pub").exists():
    shutil.rmtree(Path(str(out) + "_pub"))
(out / "data").mkdir(parents=True)

KR = market == "kripto"  # screener kripto: halaman & data di folder kripto/
SRC = ROOT / "kripto" if KR else ROOT
s = (SRC / "index.html").read_text(encoding="utf-8")
rep = [
    ('<link rel="manifest" href="/screener-saham/manifest.webmanifest">', '<link rel="manifest" href="/app.webmanifest">'),
    (f"{GH}/screener-saham-indonesia/", "/app/id/"),
    (f"{GH}/screener-saham/", "/app/us/"),
    ('location.replace("/screener-saham-indonesia/"+location.hash)', 'location.replace("/app/id/"+location.hash)'),
    # nama ChartFlow sudah langsung di index.html sejak rebranding 21 Nov 2026
    ('<button type="button" class="iconbtn" id="theme"',
     '<button type="button" class="cfuser" id="cfUser" title="Akun">👤</button>\n      <button type="button" class="iconbtn" id="theme"'),
    ("Portofolio tersimpan di browser ini saja. Unduh cadangan secara berkala, lalu pulihkan di HP atau laptop lain bila perlu.",
     "Portofolio tersimpan di akun ChartFlow Anda dan ikut muncul di perangkat lain. Cadangan file tetap bisa diunduh untuk arsip pribadi."),
    ('  set(k,v){try{localStorage.setItem(k,v)}catch(e){}}',
     '  set(k,v){try{localStorage.setItem(k,v)}catch(e){} if(window.CF_SYNC) window.CF_SYNC(k,v);}'),
]
s = s.replace(f"{GH}/screener-saham/kripto/", "/app/kripto/")
for a, b in rep:
    if a not in s:
        if KR:
            continue
        sys.exit(f"Pola tidak ditemukan di index.html: {a[:60]}")
    s = s.replace(a, b)
if KR:
    s = (s.replace("<b>Screener Kripto</b>", "<b>ChartFlow</b>").replace('href="../icons/', 'href="icons/')
         .replace('src="../icons/', 'src="icons/').replace('register("../sw.js")', 'register("sw.js")'))
LINK_HEAD = r"""<script>
(function(){ var m=(location.hash||"").match(/^#t=([A-Za-z0-9.\-]{1,12})$/); if(!m) return;
  window.CF_DEEP=decodeURIComponent(m[1]).toUpperCase();
  try{ history.replaceState(null,"",location.pathname+location.search+"#summary"); }catch(e){} })();
</script>
"""
HEAD_JS = r'''<script>
/* ChartFlow: muat data akun dari server sebelum aplikasi berjalan */
(function(){
  var KEYS=["si.porto","ss.porto","si.star","ss.star","si.calc","ss.calc","si.flt","ss.flt","si.cmp","ss.cmp","kr.porto","kr.star","kr.calc","kr.fee"];
  window.CF_KEYS=KEYS;
  try{
    var x=new XMLHttpRequest(); x.open("GET","/api/store.php",false); x.send();
    if(x.status===401){ location.replace((/ChartFlowApp/.test(navigator.userAgent)?"/masuk.html?next=":"/?masuk=1&next=")+encodeURIComponent(location.pathname)); return; }
    if(x.status===200){
      var j=JSON.parse(x.responseText);
      if(j.ok){
        window.CF_USER=j.user;
        window.CF_SAFE=!j.user.owner; /* akun pemilik: saran bergaya santai; pengguna lain: bahasa aman */
        var d=j.data||{}, pend={};
        try{ pend=JSON.parse(localStorage.getItem("cf.pending")||"{}"); if(localStorage.getItem("cf.owner")!==j.user.code) pend={}; }catch(e){}
        /* waktu data akun dimuat: perubahan dari bot Telegram sesudahnya digabung server, bukan ditimpa */
        try{ if(!Object.keys(pend).length||!localStorage.getItem("cf.since")) localStorage.setItem("cf.since",String(j.now||0)); }catch(e){}
        KEYS.forEach(function(k){ try{
          if(k in pend) return; /* perubahan offline yang belum terkirim menang */
          if(d[k]==null) localStorage.removeItem(k); else localStorage.setItem(k,d[k]);
        }catch(e){} });
        try{ localStorage.setItem("cf.owner",j.user.code); }catch(e){}
      }
    }
  }catch(e){ window.CF_OFFLINE=true; }
})();
</script>
'''
CSS = '''
.cfuser{display:inline-flex;align-items:center;gap:6px;max-width:170px;border-radius:999px;padding:6px 12px;font-weight:700;font-size:13px;background:var(--surface);border:1px solid var(--line);color:var(--fg);cursor:pointer;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cfwarn{background:var(--warn-soft);color:var(--warn);border-radius:12px;padding:10px 14px;font-size:13.5px;font-weight:600}
#cfDlg,#cfApk{border:none;border-radius:20px;padding:0;width:min(380px,calc(100% - 32px));background:var(--surface);color:var(--fg);box-shadow:0 30px 80px rgba(0,0,0,.3)}
#cfDlg::backdrop,#cfApk::backdrop{background:rgba(10,15,30,.45)}
#cfDlg .b,#cfApk .b{padding:22px;display:flex;flex-direction:column;gap:10px}
#cfDlg .r{display:flex;justify-content:space-between;gap:10px;font-size:14px}#cfDlg .r span:first-child{color:var(--muted)}
#cfSync{font-size:12px;color:var(--muted)}
@media (max-width:760px){.cfuser{max-width:92px;padding:6px 9px;font-size:12px}}
'''
BODY_JS = r'''<dialog id="cfDlg"><div class="b"><b style="font-size:18px" id="cfName"></b>
  <div class="r"><span>Kode akses</span><b class="num" id="cfCode"></b></div>
  <div class="r"><span>Berlaku sampai</span><b id="cfExp"></b></div>
  <div class="r"><span>Perangkat</span><b id="cfDev"></b></div>
  <div class="r"><span>Portofolio &amp; ★</span><span id="cfSync">tersimpan di akun</span></div>
  <p class="note" style="margin:0">Portofolio, saham yang ditandai, dan pengaturan Kalkulator tersimpan di akun Anda dan ikut muncul di perangkat lain.</p>
  <div style="display:flex;gap:8px;margin-top:6px"><button type="button" onclick="this.closest('dialog').close()" style="flex:1">Tutup</button><a id="cfOut" href="/api/logout.php" style="flex:1;text-align:center;text-decoration:none;border-radius:10px;padding:8px 12px;background:var(--bad-soft);color:var(--bad);font-weight:700">Keluar</a></div>
</div></dialog>
<script>
/* ChartFlow: nama akun, pengingat masa berlaku, dan sinkron data ke server */
(function(){
  var U=window.CF_USER, $=function(i){return document.getElementById(i)};
  var btn=$("cfUser");
  if(U&&btn){
    var first=(U.name||"Akun").split(" ")[0];
    btn.textContent="👤 "+first; btn.title=U.name;
    $("cfName").textContent="👤 "+(U.name||"Akun"); $("cfCode").textContent=U.code; $("cfExp").textContent=U.expText+(U.days>=0?" ("+U.days+" hari lagi)":"");
    $("cfDev").textContent=U.devices+" dari "+U.maxDevices;
    // 22 Nov 2026: akun digabung ke ⚙️ Pengaturan (satu tempat); tombol 👤 di kepala halaman disembunyikan
    btn.style.display="none"; btn.setAttribute("aria-hidden","true");
    var acct=null, out=null;
    function mkAcct(){ if(acct) return acct; var dl=$("cfDlg");
      var ini=((U.name||"A").trim().split(/\s+/).map(function(w){return w[0]}).join("").slice(0,2)||"A").toUpperCase();
      var warn=U.days<=7;
      acct=document.createElement("div"); acct.id="cfAcct"; acct.style.display="contents";
      acct.innerHTML='<div class="prof"><div class="av" aria-hidden="true"></div><div><b></b><span></span></div></div>'+
        '<div class="gh">Akun</div><div class="grp"><div class="kv"><span>Kode akses</span><b class="num"></b></div>'+
        '<div class="kv"><span>Perangkat</span><b></b></div><div class="kv"><span>Portofolio &amp; ★</span></div></div>';
      acct.querySelector(".av").textContent=ini; acct.querySelector(".prof b").textContent=U.name||"Akun";
      var sub=acct.querySelector(".prof span"); sub.textContent=U.days<0?"Kode akses sudah berakhir":"Berlaku sampai "+U.expText+" · "+U.days+" hari lagi"; if(warn) sub.className="warn";
      var kv=acct.querySelectorAll(".kv"); kv[0].lastChild.textContent=U.code; kv[1].lastChild.textContent=U.devices+" dari "+U.maxDevices;
      var sy=$("cfSync"); if(sy) kv[2].appendChild(sy);
      var grp=acct.querySelector(".grp");
      dl.querySelectorAll("button").forEach(function(x){ if(/Alarm harga/.test(x.textContent)){ x.className="li"; x.removeAttribute("style");
        x.innerHTML="<span>🔔 Alarm harga saya</span><i>›</i>"; grp.appendChild(x); } });
      var pr=document.createElement("div"); pr.className="row"; pr.id="cfPasRow"; grp.appendChild(pr);
      var a=$("cfOut"); out=document.createElement("div"); out.className="grp"; out.id="cfAcctOut"; out.style.marginTop="16px";
      if(a){ a.removeAttribute("style"); a.className="li bad"; a.textContent="Keluar dari akun"; out.appendChild(a); }
      return acct; }
    function place(d){ if(!d||!acct) return; var box=d.firstElementChild||d;
      if(acct.parentNode!==box){ var h=box.querySelector(".sh"); if(h) h.after(acct); else box.prepend(acct); }
      if(out&&out.parentNode!==box){ var f=box.querySelector(".ft"); if(f) f.before(out); else box.appendChild(out); } }
    function hook(){ var S=window.CFSET; if(!S||S.__acct) return; S.__acct=1; var o=S.open;
      S.open=function(){ o.apply(this,arguments); var d=$("cfSet"); mkAcct(); place(d); if(window.CF_PASN_ROW) window.CF_PASN_ROW($("cfPasRow"));
        if(d&&!d.__acctObs){ d.__acctObs=1; new MutationObserver(function(){ place(d); }).observe(d,{childList:true,subtree:false}); } }; }
    hook(); if(!window.CFSET||!window.CFSET.__acct) document.addEventListener("DOMContentLoaded",hook);
    var tb=$("theme"); if(tb){ tb.title="Pengaturan & akun"; tb.setAttribute("aria-label","Pengaturan & akun"); }
    if(U.days<=7){ var w=document.createElement("div"); w.className="cfwarn"; w.textContent=U.days<0?"Kode akses Anda sudah berakhir. Hubungi pengelola untuk perpanjang.":"⏳ Kode akses Anda berakhir "+(U.days===0?"hari ini":U.days+" hari lagi")+" ("+U.expText+"). Hubungi pengelola untuk perpanjang.";
      var st=$("status"); if(st) st.parentNode.insertBefore(w,st); }
  }
  $("cfOut").addEventListener("click",function(){ try{ (window.CF_KEYS||[]).forEach(function(k){ localStorage.removeItem(k); }); localStorage.removeItem("cf.pending"); localStorage.removeItem("cf.owner"); }catch(e){} });
  // ---- notifikasi "Waktunya pas" (api/pasnotif.php; dikirim api/pas_check.php setelah data harian masuk)
  var PN=null, PN_P=null, PLBL=window.CF_SAFE?"Di area beli":"Waktunya pas", MKN={id:"BEI",us:"AS",kripto:"Kripto"};
  function pnLoad(){ if(!PN_P) PN_P=fetch("/api/pasnotif.php",{credentials:"same-origin"}).then(function(r){ return r.json(); }).then(function(j){ if(j.ok) PN=j; return PN; }).catch(function(){ PN_P=null; return null; }); return PN_P; }
  function pnSet(m,on){ var o={}; o[m]=!!on; return fetch("/api/pasnotif.php",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify({set:o})})
    .then(function(r){ return r.json(); }).then(function(j){ if(j.ok){ PN=j; PN_P=Promise.resolve(j); } return j; }).catch(function(){ return {ok:false,msg:"Offline."}; }); }
  function hpSt(){ try{ return window.ChartFlowApp&&ChartFlowApp.notif?ChartFlowApp.notif():""; }catch(e){ return ""; } }
  function chanTxt(){ if(!PN) return ""; var hp=hpSt(); if(hp==="on"||PN.linked||PN.app) return "";
    return hp?' <a href="#" data-pnhp style="color:inherit;font-weight:700">Nyalakan notifikasi HP</a> supaya pesannya sampai.':" Supaya pesannya sampai, hubungkan Telegram lewat 🔔 Alarm harga (tab saham) atau pakai aplikasi Android ChartFlow."; }
  function pnWire(el,after){ el.onclick=function(e){ var b=e.target.closest("[data-pn]"), h=e.target.closest("[data-pnhp]");
    if(h){ e.preventDefault(); try{ ChartFlowApp.notifNyala(); }catch(x){} return; }
    if(!b) return; e.preventDefault(); e.stopPropagation(); b.disabled=true; pnSet(b.dataset.pn,b.dataset.on==="1").then(function(j){ if(!j.ok) alert(j.msg||"Gagal menyimpan."); after(); }); }; }
  window.CF_PASN=function(el,m){ if(!el||!U) return;
    function paint(){ if(!PN){ el.innerHTML='<span class="note">🔔 Notifikasi belum bisa dimuat.</span>'; return; }
      var on=PN.on&&PN.on[m];
      el.innerHTML=on?'<span class="note" style="color:var(--good)">🔔 <b>Notifikasi '+PLBL+' menyala</b> ('+MKN[m]+'): dikabari saat ada yang baru masuk daftar.'+chanTxt()+'</span><button type="button" data-pn="'+m+'" data-on="0">Matikan</button>'
        :'<button type="button" data-pn="'+m+'" data-on="1">🔔 Kabari saya bila ada yang baru</button><span class="note">dikirim setelah data harian masuk</span>';
      pnWire(el,paint); }
    if(PN) paint(); else { el.innerHTML='<span class="note">🔔 …</span>'; pnLoad().then(paint); } };
  window.CF_PASN_ROW=function(el){ if(!el||!U) return;
    function paint(){ var on=(PN&&PN.on)||{};
      el.innerHTML='<span>🟢 Notifikasi '+PLBL+'</span><small>Dikirim ke HP dan/atau Telegram setelah data harian masuk, hanya untuk yang baru masuk daftar.'+(PN?chanTxt():"")+'</small><div class="pas-srt" style="margin:0">'+
        ["id","us","kripto"].map(function(m){ return '<button type="button" data-pn="'+m+'" data-on="'+(on[m]?"0":"1")+'" aria-pressed="'+(!!on[m])+'">'+(on[m]?"✓ ":"")+MKN[m]+'</button>'; }).join("")+'</div>';
      pnWire(el,paint); }
    paint(); pnLoad().then(paint); };
  var timer=null, busy=false;
  function pending(){ try{ return JSON.parse(localStorage.getItem("cf.pending")||"{}"); }catch(e){ return {}; } }
  function flush(){
    if(busy) return; var p=pending(); if(!Object.keys(p).length) return; busy=true;
    var s=$("cfSync"); if(s) s.textContent="menyimpan…";
    fetch("/api/store.php",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify({set:p,since:+(localStorage.getItem("cf.since")||0)})})
      .then(function(r){ return r.json().then(function(j){ return [r.status,j]; }); })
      .then(function(a){ busy=false;
        if(a[1].ok){ var now=pending(); Object.keys(p).forEach(function(k){ if(now[k]===p[k]) delete now[k]; }); try{ localStorage.setItem("cf.pending",JSON.stringify(now)); }catch(e){} if(s) s.textContent="tersimpan di akun ✓"; if(Object.keys(now).length) flush(); }
        else { if(s) s.textContent=a[1].msg||"gagal menyimpan"; if(a[0]===401) location.replace(/ChartFlowApp/.test(navigator.userAgent)?"/masuk.html":"/?masuk=1"); } })
      .catch(function(){ busy=false; if(s) s.textContent="offline: akan dikirim saat online"; });
  }
  window.CF_SYNC=function(k,v){
    if((window.CF_KEYS||[]).indexOf(k)<0||!U) return;
    var p=pending(); p[k]=v==null?null:String(v); try{ localStorage.setItem("cf.pending",JSON.stringify(p)); }catch(e){}
    clearTimeout(timer); timer=setTimeout(flush,1200);
  };
  window.addEventListener("online",flush); setTimeout(flush,2000);
})();
</script>
'''
# ---- 🔔 alarm harga (hanya ChartFlow; tombol di index.html muncul bila window.CF_ALARM ada)
ALARM_HEAD = r"""<script>if(window.CF_SAFE===undefined) window.CF_SAFE=true; window.CF_ALARM=function(){ if(window.CF_ALARM_OPEN) window.CF_ALARM_OPEN.apply(null,arguments); };</script>
"""
ALARM_CSS = """
#cfAl{border:none;border-radius:20px;padding:0;width:min(420px,calc(100% - 24px));max-height:90vh;background:var(--surface);color:var(--fg);box-shadow:0 30px 80px rgba(0,0,0,.3)}
#cfAl::backdrop{background:rgba(10,15,30,.45)}#cfAl .b{padding:20px;display:flex;flex-direction:column;gap:10px}
#cfAl{overflow:auto}#cfAl .g{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:8px}#cfAl .g label{display:flex;flex-direction:column;gap:4px;font-size:12.5px;color:var(--muted);min-width:0}#cfAl .g input,#cfAl .g select{width:100%;box-sizing:border-box;min-width:0}
#cfAl input,#cfAl select{font:inherit;padding:9px 10px;border-radius:10px;border:1px solid var(--line);background:var(--bg);color:var(--fg)}
#cfAl .al{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:7px 0;border-top:1px solid var(--line);font-size:14px}
#cfAl .al.me{font-weight:700}#cfAl .tgbox{border-radius:12px;padding:10px 12px;font-size:13.5px}
.alarmbtn{padding:3px 7px}
"""
ALARM_JS = r"""<dialog id="cfAl"><div class="b">
  <div style="display:flex;justify-content:space-between;align-items:center"><b style="font-size:17px" id="alT">🔔 Alarm harga</b><button type="button" onclick="this.closest('dialog').close()" aria-label="Tutup">✕</button></div>
  <div id="alHp"></div>
  <div id="alTg"></div>
  <div id="alForm"><div class="g">
    <label>Kode saham<input id="alCode" autocomplete="off" style="text-transform:uppercase"></label>
    <label>Kirim bila harga<select id="alOp"><option value="le">turun ke ≤</option><option value="ge">naik ke ≥</option></select></label>
    <label>Harga<input id="alP" inputmode="decimal"></label>
    <label>Catatan (opsional)<input id="alNote" maxlength="60" placeholder="mis. antrean S2"></label></div>
    <p class="note" id="alNow" style="margin:6px 0 0"></p>
    <button type="button" class="primary" id="alAdd" style="width:100%;margin-top:8px">Pasang alarm</button>
    <p class="note" id="alMsg" style="margin:6px 0 0"></p></div>
  <div><b style="font-size:14px">Alarm aktif</b> <span class="note" id="alCnt"></span><div id="alList"></div></div>
  <div id="alFired"></div>
  <p class="note" style="margin:0">Dicek setiap kali data diperbarui (BEI dan AS tiap 30 menit saat bursa buka) memakai harga tertinggi/terendah hari itu. Bukan real-time. Alarm mati sendiri setelah terkirim.</p>
</div></dialog>
<script>
(function(){
  var $=function(i){return document.getElementById(i)}, D=$("cfAl"), ST=null, cur=null;
  var M=/\/app\/us\//.test(location.pathname)?"us":"id";
  var fmt=function(v,m){ m=m||M; return v==null?"–":(m==="id"?"Rp"+Number(v).toLocaleString("id-ID",{maximumFractionDigits:0}):"$"+Number(v).toLocaleString("id-ID",{minimumFractionDigits:2,maximumFractionDigits:2})); };
  var num=function(s){ s=String(s||"").trim(); if(M==="id") s=s.replace(/\./g,"").replace(",","."); else s=s.replace(/\./g,"").replace(",","."); var v=parseFloat(s); return isFinite(v)?v:null; };
  var esc=function(s){ return String(s).replace(/[&<>"]/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c];}); };
  function api(body){ return fetch("/api/alarm.php",body?{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify(body)}:{credentials:"same-origin"}).then(function(r){ return r.json(); }); }
  function paint(){
    if(!ST) return; var t=$("alCode").value.trim().toUpperCase();
    paintHp(); var hpOn=HP()==="on";
    $("alTg").innerHTML=ST.linked?'<div class="tgbox" style="background:var(--good-soft);color:var(--good)">✅ Telegram terhubung. Alarm harga dan peringatan portofolio (stop, target, sinyal jual) dikirim ke Telegram Anda. <a href="#" id="alUn" style="color:inherit">Putuskan</a></div>'
      :'<div class="tgbox" style="background:var(--'+(hpOn?'sunk);color:var(--fg)':'warn-soft);color:var(--warn)')+'">'+(hpOn?'<b>Telegram (opsional)</b>: hubungkan bila ingin pesan juga masuk ke Telegram.<br>':'<b>Hubungkan Telegram dulu</b> supaya alarm bisa dikirim'+(window.ChartFlowApp?', atau nyalakan notifikasi HP di atas.':'. Di Android, aplikasi ChartFlow juga bisa mengirim notifikasi langsung ke HP.')+'<br>')+(ST.link?'<a class="primary" href="'+ST.link+'" target="_blank" rel="noopener" style="display:inline-block;margin-top:8px;padding:7px 12px;border-radius:10px;text-decoration:none;background:var(--accent);color:var(--accent-ink);font-weight:700">📲 Hubungkan Telegram</a> <a href="#" id="alRe" style="color:inherit;margin-left:6px">Sudah, cek lagi</a><br><span style="font-weight:400">Telegram terbuka → tekan <b>Mulai/Start</b>.</span>':"Bot belum siap; coba lagi nanti.")+'</div>';
    var L=ST.alarms||[];
    $("alCnt").textContent="("+L.length+" dari "+ST.max+")";
    $("alList").innerHTML=L.length?L.map(function(a){ return '<div class="al'+(a.t===t?" me":"")+'"><span>'+esc(a.t)+' '+(a.op==="le"?"≤":"≥")+' '+fmt(a.p,a.m)+' <span class="note">'+(a.m==="us"?"AS":"BEI")+(a.note?" · "+esc(a.note):"")+'</span></span><button type="button" data-del="'+a.id+'" aria-label="Hapus">✕</button></div>'; }).join(""):'<p class="note" style="margin:4px 0">Belum ada alarm.</p>';
    var F=ST.fired||[];
    $("alFired").innerHTML=F.length?'<details><summary class="note" style="cursor:pointer">Alarm yang sudah berbunyi ('+F.length+')</summary>'+F.slice().reverse().map(function(a){ return '<div class="al"><span>'+esc(a.t)+' '+(a.op==="le"?"≤":"≥")+' '+fmt(a.p,a.m)+'</span><span class="note">'+new Date(a.at*1000).toLocaleDateString("id-ID",{day:"numeric",month:"short"})+'</span></div>'; }).join("")+'</details>':"";
    var u=$("alUn"); if(u) u.onclick=function(e){ e.preventDefault(); api({unlink:1}).then(function(j){ if(j.ok){ ST=j; paint(); } }); };
    var r=$("alRe"); if(r) r.onclick=function(e){ e.preventDefault(); load(); };
  }
  // ---- notifikasi HP (APK ChartFlow 2.4+): jembatan ChartFlowApp.notif*
  function VER(){ try{ return parseFloat(window.ChartFlowApp&&ChartFlowApp.versi?ChartFlowApp.versi():"0")||0; }catch(e){ return 0; } }
  function HP(){ try{ return window.ChartFlowApp&&ChartFlowApp.notif?ChartFlowApp.notif():""; }catch(e){ return ""; } }
  function paintHp(){
    var st=HP(), el=$("alHp"); if(!st){ el.innerHTML=""; return; }
    var a='style="color:inherit;font-weight:700"';
    el.innerHTML=st==="on"?'<div class="tgbox" style="background:var(--good-soft);color:var(--good)">📱 <b>Notifikasi HP menyala.</b> Alarm harga dan peringatan portofolio muncul di notifikasi HP ini '+(VER()>=2.6?'seketika setelah harga diperiksa.':'(dicek tiap ±15 menit; perbarui aplikasi ke versi 2.6 agar langsung muncul).')+' <a href="#" id="hpOff" '+a+'>Matikan</a></div>'
      :st==="blocked"?'<div class="tgbox" style="background:var(--warn-soft);color:var(--warn)">📱 Notifikasi ChartFlow diblokir di Setelan Android. <a href="#" id="hpSet" '+a+'>Buka Setelan</a></div>'
      :'<div class="tgbox" style="background:var(--sunk);color:var(--fg)">📱 <a href="#" id="hpOn" '+a+'>Nyalakan notifikasi HP</a> supaya alarm harga dan peringatan portofolio muncul di HP ini.</div>';
    var x;
    if((x=$("hpOn"))) x.onclick=function(e){ e.preventDefault(); ChartFlowApp.notifNyala(); };
    if((x=$("hpOff"))) x.onclick=function(e){ e.preventDefault(); ChartFlowApp.notifMati(); };
    if((x=$("hpSet"))) x.onclick=function(e){ e.preventDefault(); ChartFlowApp.notifSetelan(); };
  }
  window.CF_NOTIF_UBAH=function(){ if(D.open){ if(ST) paint(); else paintHp(); } };
  function load(){ return api().then(function(j){ if(j.ok){ ST=j; paint(); } else $("alMsg").textContent=j.msg||"Gagal memuat."; }).catch(function(){ $("alMsg").textContent="Offline."; }); }
  $("alList").addEventListener("click",function(e){ var b=e.target.closest("[data-del]"); if(!b) return; api({del:b.dataset.del}).then(function(j){ if(j.ok){ ST=j; paint(); } }); });
  $("alCode").addEventListener("input",paint);
  $("alAdd").addEventListener("click",function(){
    var t=$("alCode").value.trim().toUpperCase(), p=num($("alP").value), m=$("alMsg");
    if(!t||!(p>0)){ m.textContent="Isi kode saham dan harga."; return; }
    var op=$("alOp").value;
    if(cur&&t===cur.t&&cur.price){ if(op==="le"&&p>=cur.price){ m.textContent="Harga sekarang "+fmt(cur.price)+" sudah di bawah/sama dengan itu. Pilih harga lebih rendah atau ganti ke “naik ke ≥”."; return; }
      if(op==="ge"&&p<=cur.price){ m.textContent="Harga sekarang "+fmt(cur.price)+" sudah di atas/sama dengan itu."; return; } }
    m.textContent="Menyimpan…";
    api({add:{m:M,t:t,op:op,p:p,note:$("alNote").value}}).then(function(j){ if(j.ok){ ST=j; paint(); m.textContent="✅ Alarm terpasang."+(j.linked||HP()==="on"?"":" Hubungkan Telegram atau nyalakan notifikasi HP supaya terkirim."); $("alNote").value=""; } else m.textContent=j.msg||"Gagal."; });
  });
  window.CF_ALARM_OPEN=function(t,p,price){
    cur=t?{t:t,price:price?+price:null}:null;
    $("alT").textContent="🔔 Alarm harga"+(t?" "+t:"");
    $("alCode").value=t||""; $("alMsg").textContent="";
    var op="le"; if(p&&price&&+p>+price) op="ge";
    $("alOp").value=op;
    $("alP").value=p?(M==="id"?Number(p).toLocaleString("id-ID",{maximumFractionDigits:0}):String(p).replace(".",",")):"";
    $("alNow").textContent=t&&price?"Harga terakhir "+fmt(+price)+".":"";
    D.showModal(); load();
  };
  var dl=$("cfDlg"); if(dl){ var b=document.createElement("button"); b.type="button"; b.textContent="🔔 Alarm harga saya"; b.style.width="100%";
    b.addEventListener("click",function(){ dl.close(); window.CF_ALARM_OPEN(null); }); var last=dl.querySelector(".b > div:last-child"); last.parentNode.insertBefore(b,last); }
})();
</script>
"""
if KR:  # alarm harga belum untuk kripto
    s = s.replace("<style>", LINK_HEAD + HEAD_JS + "<script>if(window.CF_SAFE===undefined) window.CF_SAFE=true;</script>\n<style>", 1).replace("</style>", CSS + "</style>", 1)
else:
    s = s.replace("<style>", LINK_HEAD + HEAD_JS + ALARM_HEAD + "<style>", 1).replace("</style>", CSS + ALARM_CSS + "</style>", 1)
# ---- tombol "Pasang aplikasi": di Android langsung unduh APK
APK_JS = r"""<dialog id="cfApk"><div class="b"><b style="font-size:17px">📲 Mengunduh ChartFlow.apk…</b>
<ol style="margin:10px 0 0;padding-left:20px;line-height:1.6;font-size:14px"><li>Tunggu unduhan selesai, lalu ketuk <b>ChartFlow.apk</b> di notifikasi atau folder <b>Download</b>.</li>
<li>Bila diminta, izinkan <b>“Instal dari sumber tidak dikenal”</b> untuk browser ini.</li><li>Ketuk <b>Instal</b>, lalu buka ChartFlow dan masuk dengan kode Anda.</li></ol>
<p style="font-size:13px;opacity:.75;margin:10px 0 0">Unduhan tidak mulai? <a href="/download/ChartFlow.apk" download>Ketuk di sini</a>.</p>
<div style="text-align:right;margin-top:12px"><button type="button" class="btn" onclick="this.closest('dialog').close()">Tutup</button></div></div></dialog>
<script>(function(){
  var btn=document.getElementById("install"); if(!btn) return;
  var inApp=matchMedia("(display-mode: standalone)").matches||(document.referrer||"").indexOf("android-app://")===0||/ChartFlowApp/.test(navigator.userAgent);
  try{ if(inApp) sessionStorage.setItem("cf.inapp","1"); if(sessionStorage.getItem("cf.inapp")) inApp=true; }catch(e){}
  if(inApp){ btn.hidden=true; new MutationObserver(function(){ if(!btn.hidden) btn.hidden=true; }).observe(btn,{attributes:true}); return; }
  if(!/android/i.test(navigator.userAgent)) return;
  btn.hidden=false;
  btn.addEventListener("click",function(e){ e.stopImmediatePropagation(); e.preventDefault();
    var a=document.createElement("a"); a.href="/download/ChartFlow.apk"; a.download="ChartFlow.apk"; document.body.appendChild(a); a.click(); a.remove();
    var d=document.getElementById("cfApk"); if(d&&d.showModal) d.showModal(); },true);
})();</script>
"""
# Tautan langsung ke satu saham/koin: /app/<pasar>/#t=BBRI (dipakai tombol "Buka di ChartFlow" di bot Telegram)
LINK_JS = r"""<script>
(function(){
  var T=window.CF_DEEP; if(!T) return;
  var n=0, step=0;
  function $(i){ return document.getElementById(i); }
  function fire(el,ev){ if(el) el.dispatchEvent(new Event(ev,{bubbles:true})); }
  var iv=setInterval(function(){ try{
    if(++n>300){ clearInterval(iv); return; }
    if(!document.querySelector("[data-t]")) return;   // data belum tampil
    if(step===0){
      step=1;
      var all=document.querySelector('[data-ix="ALL"]'); if(all&&all.getAttribute("aria-pressed")!=="true") all.click();
      ["syr","nohsc"].forEach(function(id){ var b=$(id); if(b&&b.getAttribute("aria-pressed")==="true") b.click(); });
      var se=$("sector"); if(se&&se.value){ se.value=""; fire(se,"change"); }
      var q=$("q"); if(q){ q.value=T; fire(q,"input"); }
      return;
    }
    var r=document.querySelector('[data-t="'+T+'"]'); if(!r) return;
    clearInterval(iv);
    r.scrollIntoView({block:"center"});
    if(r.getAttribute("aria-expanded")!=="true") r.click();
  }catch(e){ clearInterval(iv); } },200);
})();
</script>
"""
# Aplikasi Android 2.5+: tombol kunci sidik jari/PIN di Pengaturan (⚙️), memakai ChartFlowApp.kunci*()
LOCK_JS = r"""<script>
(function(){
  var A=window.ChartFlowApp; if(!A||typeof A.kunci!=="function"||!window.CFSET) return;
  var o=window.CFSET.open;
  function label(b){ var s=A.kunci(); b.textContent=s==="on"?"🔒 Kunci sidik jari/PIN: NYALA":s==="na"?"🔒 Kunci sidik jari: pasang kunci layar HP dulu":"🔓 Kunci sidik jari/PIN: mati"; b.disabled=s==="na"; }
  function add(d){ if(!d||d.querySelector("#setKunci")) return;
    var b=document.createElement("button"); b.type="button"; b.id="setKunci";
    b.style.cssText="display:block;width:calc(100% - 44px);margin:0 22px 18px;padding:12px;border:1px solid var(--line);border-radius:12px;background:var(--surface);color:var(--fg);font:inherit;font-weight:700;cursor:pointer";
    label(b);
    b.addEventListener("click",function(){ var s=A.kunci(); if(s==="on") A.kunciMati(); else if(s==="off") A.kunciNyala(); });
    (d.firstElementChild||d).appendChild(b);
    // APK 2.8: isi widget layar utama
    if(typeof A.widgetIsi==="function"&&!d.querySelector("#setWidget")){
      var w=document.createElement("label"); w.id="setWidget";
      w.style.cssText="display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 22px 18px;font-weight:700";
      w.innerHTML='<span>🧩 Isi widget</span><select style="padding:8px 10px;border:1px solid var(--line);border-radius:10px;background:var(--surface);color:var(--fg);font:inherit">'
        +'<option value="auto">Otomatis (portofolio dulu)</option><option value="porto">Portofolio saja</option><option value="watch">Watchlist saja</option><option value="both">Portofolio + watchlist</option></select>';
      var sel=w.querySelector("select"); try{ sel.value=A.widgetIsi()||"auto"; }catch(e){}
      sel.addEventListener("change",function(){ try{ A.widgetIsiAtur(sel.value); }catch(e){} });
      (d.firstElementChild||d).appendChild(w);
    } }
  window.CF_KUNCI_UBAH=function(){ var b=document.getElementById("setKunci"); if(b) label(b); };
  window.CFSET.open=function(){ o.apply(this,arguments); var d=document.getElementById("cfSet"); add(d);
    if(d&&!d.__cfk){ d.__cfk=1; new MutationObserver(function(){ add(d); }).observe(d,{childList:true}); } };
})();
</script>
"""
# Aplikasi Android: tawarkan APK baru bila /download/versi.json lebih baru dari versi aplikasi (dari user agent "ChartFlowApp/x.y")
UPD_JS = r"""<dialog id="cfUpd" style="border:none;border-radius:20px;padding:0;width:min(380px,calc(100% - 32px));background:var(--surface);color:var(--fg);box-shadow:0 30px 80px rgba(0,0,0,.3)"><div style="padding:22px;display:flex;flex-direction:column;gap:10px">
<b style="font-size:17px" id="cfUpdT">🔄 Versi baru ChartFlow</b><div id="cfUpdN" style="font-size:14px;line-height:1.55"></div>
<p style="font-size:13px;opacity:.75;margin:0">Unduh lalu pasang di atas aplikasi lama. Login, portofolio, dan watchlist Anda tetap aman.</p>
<p style="display:flex;gap:8px;justify-content:flex-end;margin:6px 0 0"><button type="button" id="cfUpdL">Nanti</button><button type="button" id="cfUpdY" class="primary">⬇ Perbarui sekarang</button></p></div></dialog>
<script>
(function(){
  var m=navigator.userAgent.match(/ChartFlowApp\/([0-9.]+)/); if(!m) return;
  var cur=m[1], K="cf.updSkip";
  function cmp(a,b){ a=String(a).split(".").map(Number); b=String(b).split(".").map(Number);
    for(var i=0;i<Math.max(a.length,b.length);i++){ var x=a[i]||0,y=b[i]||0; if(x!==y) return x>y?1:-1; } return 0; }
  function e(t){ return String(t).replace(/[&<>"]/g,function(c){ return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]; }); }
  setTimeout(function(){
    fetch("/download/versi.json",{cache:"no-store"}).then(function(r){ return r.ok?r.json():null; }).then(function(j){
      if(!j||!j.v||cmp(j.v,cur)<=0) return;
      try{ var s=JSON.parse(localStorage.getItem(K)||"{}"); if(s.v===j.v&&Date.now()-s.t<3*864e5) return; }catch(x){}
      var d=document.getElementById("cfUpd"); if(!d||!d.showModal) return;
      document.getElementById("cfUpdT").textContent="🔄 ChartFlow "+j.v+" tersedia";
      document.getElementById("cfUpdN").innerHTML="Anda memakai versi "+e(cur)+"."+((j.notes&&j.notes.length)?"<br><b>Yang baru:</b><br>"+j.notes.slice(0,6).map(function(x){ return "• "+e(x); }).join("<br>"):"");
      document.getElementById("cfUpdL").onclick=function(){ try{ localStorage.setItem(K,JSON.stringify({v:j.v,t:Date.now()})); }catch(x){} d.close(); };
      document.getElementById("cfUpdY").onclick=function(){ d.close(); location.href="/download/ChartFlow.apk?v="+encodeURIComponent(j.v); };
      d.showModal();
    }).catch(function(){});
  },2500);
})();
</script>
"""
i = s.rindex("</body>")
s = s[:i] + BODY_JS + APK_JS + LINK_JS + UPD_JS + LOCK_JS + ("" if KR else ALARM_JS) + s[i:]
(out / "index.html").write_text(s, encoding="utf-8")
shutil.copy(ROOT / "sw.js", out / "sw.js")
shutil.copytree(ROOT / "icons", out / "icons")
for f in ("stocks.json", "detail.json", "cycles.json", "series.json", "plan_track.json", "ver.json", "trend_stats.json", "trend_track.json", "trend_path.json", "longtest.json", "pbt.json", "pas.json", "pas_live.json", "signals.json"):
    if (SRC / "data" / f).exists():
        shutil.copy(SRC / "data" / f, out / "data" / f)
if (SRC / "data" / "ohlc").is_dir():
    shutil.copytree(SRC / "data" / "ohlc", out / "data" / "ohlc")
if KR:
    print(f"Salinan kripto siap di {out}: {sum(1 for _ in out.rglob('*') if _.is_file())} file")
    sys.exit(0)
# ---- ringkasan publik untuk pita berjalan di beranda (tanpa sinyal per saham)
import json as _json
_d = _json.loads((ROOT / "data" / "stocks.json").read_text())
_rows = [o for o in _d.get("stocks", []) if o.get("liq", "L") == "L"]
_ORDER = ["canslim", "value", "growth", "quality", "qvalue", "dividend", "momentum", "swing"]


def _layak(o, mid):
    st = (o.get("m") or {}).get(mid) or {}
    s, lv, p = st.get("s"), st.get("lv") or {}, o.get("price")
    if s == "buy":
        return True
    if s != "hold" or not p:
        return False
    if mid == "canslim":
        piv = st.get("bp") or lv.get("buy")
        return bool(piv) and p <= piv * 1.05
    if mid == "momentum":
        return (o.get("momRank") or 0) >= 90
    if mid == "swing":
        return bool(st.get("p"))
    return bool(st.get("p")) and (lv.get("buy") is None or p <= lv["buy"])


_sma = [o for o in _rows if isinstance(o.get("sma200"), (int, float))]
_above = round(sum(1 for o in _sma if o["sma200"] > 0) / len(_sma) * 100) if _sma else 0
_ok = (_d.get("market") or {}).get("ok")
_reg = "naik" if _above >= 60 and _ok is not False else "tertekan" if _above < 40 or (_ok is False and _above < 50) else "campuran"
_b = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"]
_pd = _d.get("priceDate", "")
# ringkasan Rekam jejak Area beli untuk beranda (tanpa nama saham yang sedang berjalan)
_trk = None
try:
    _t = _json.loads((ROOT / "data" / "plan_track.json").read_text())
    _D = [r for r in _t.get("done", []) if r.get("res") != "nofill"]
    _run = [r for r in _t.get("open", []) if r.get("in")]
    _trk = {"start": _t.get("start"), "n": len(_D), "tg": sum(r["res"] == "target" for r in _D), "sl": sum(r["res"] == "stop" for r in _D),
            "tm": sum(r["res"] == "time" for r in _D), "avg": round(sum(r["ret"] for r in _D) / len(_D), 2) if _D else None,
            "win": sum(r["ret"] > 0 for r in _D), "run": len(_run), "wait": sum(1 for r in _t.get("open", []) if not r.get("in")),
            "last": [{"t": r["t"], "res": r["res"], "ret": r.get("ret"), "d": r.get("xd")} for r in _D[-5:][::-1]]}
except Exception:
    pass
pub = Path(str(out) + "_pub")
pub.mkdir(parents=True, exist_ok=True)
(pub / f"{market}.json").write_text(_json.dumps({
    "m": market, "regime": _reg, "above200": _above,
    "layak": sum(1 for o in _rows if any(_layak(o, m) for m in _ORDER)),
    "date": f"{int(_pd[8:10])} {_b[int(_pd[5:7]) - 1]}" if len(_pd) >= 10 else "",
    "trk": _trk,
}))

print(f"Salinan {market} siap di {out}: {sum(1 for _ in out.rglob('*') if _.is_file())} file")
