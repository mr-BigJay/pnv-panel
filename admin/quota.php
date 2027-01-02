<?php
if(!defined('PNV_QUOTA_PAGE') || !pnvAdminIsLoggedIn()){http_response_code(403);exit;}
$_SESSION['quota_csrf']??=bin2hex(random_bytes(24));
if($_SERVER['REQUEST_METHOD']==='POST'){
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    if(!hash_equals($_SESSION['quota_csrf'],$_SERVER['HTTP_X_QUOTA_TOKEN']??'')){http_response_code(403);exit;}
    session_write_close();
    require_once dirname(__DIR__).'/quota_lib.php';
    try{
        $job=quotaAction((string)($_POST['op']??''),(string)($_POST['id']??''),(int)($_POST['pct']??0),'left');
        $rows=array_values($job['rows']??[]);
        $job['rows']=[];
        foreach($rows as $r)$job['rows'][]=array_intersect_key($r,array_flip(['host','users','direct','name','total','used','delta','state']));
        unset($job['hosts'],$job['pending']);
        echo json_encode($job,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
    }catch(Throwable $e){http_response_code(409);echo '{}';}
    exit;
}
?>
<section id="quotaBox" dir="rtl">
<style>
#quotaBox{max-width:900px;margin:auto;color:#e3efff}
#quotaBox article,#quotaBox .qrow{border:1px solid #304259;background:#142134;border-radius:16px;padding:16px;margin:10px 0}
#quotaBox p,#quotaBox small{color:#b4c6df;line-height:2;display:block}
#quotaBox button,#quotaBox input{background:#20334c;color:#fff;border:1px solid #405672;border-radius:12px;padding:10px;font:inherit;min-height:46px;width:auto;margin:4px}
#quotaBox button.primary{background:#175ebd}
#quotaBox button:disabled{opacity:.5}
#quotaBox .qrow{display:flex;justify-content:space-between;align-items:center;gap:8px;overflow-wrap:anywhere;flex-wrap:wrap}
#quotaBox strong{color:#76e2c2}
#quotaBox [hidden]{display:none!important}
#quotaBox progress{width:100%;accent-color:#51dcba}
#quotaBox #qList{max-height:55vh;overflow:auto}
#quotaBox #qServers{display:grid;gap:8px;grid-template-columns:repeat(auto-fit,minmax(min(100%,215px),1fr))}
#quotaBox #qServers button{text-align:right;overflow-wrap:anywhere}
#quotaBox button[aria-pressed=true]{background:#175ebd;border-color:#69a5ff}
#quotaBox #qTabs{display:flex;flex-wrap:wrap;margin:10px 0}
#quotaBox #qSearch{width:100%;box-sizing:border-box;margin:10px 0}
#quotaBox .qrow>div{flex:1 1 180px}
#quotaBox #qList[hidden]{display:none!important}
</style>
<h2>مدیریت فریز حجم</h2>
<article>
<p>اشتراک‌هایی که پیش از فریز کمتر از ۱۰ گیگ مانده دارند، معاف‌اند. این محدودیت روی آزادسازی اعمال نمی‌شود.</p>
<p>درصد از ماندهٔ هر اشتراک فعال و محدود، هنگام اجرا محاسبه می‌شود. هنگام آزادسازی، همان تعداد بایت به سقف فعلی همان اشتراک اضافه می‌شود. مصرف و تاریخ انقضا تغییر نمی‌کنند.</p>
<div id="qForm"><label>درصد فریز <input id="qPct" type="number" min="1" max="99" value="50" required></label>
<button data-op="preview" class="primary">پیش‌نمایش همه کاربران</button></div>
<strong id="qStatus" aria-live="polite">در حال دریافت وضعیت…</strong>
<progress id="qBar" hidden></progress>
<p id="qInfo"></p>
<div id="qBtns"></div>
<small>پیش‌نمایش تا ۳۰ دقیقه معتبر است. هنگام اجرا صفحه را باز نگه دارید. اگر ارتباط قطع شد، از همین صفحه ادامه دهید. موارد نامشخص را پیش از عملیات بعدی بررسی کنید.</small>
</article>
<div id="qReport" hidden>
<h3>گزارش سرورها</h3>
<div id="qServers"></div>
<input id="qSearch" type="search" aria-label="جستجو" placeholder="نام کاربر، نام اشتراک یا سرور">
<div id="qTabs"></div>
<small id="qCount"></small>
<small>فیلترها فقط نمایش را تغییر می‌دهند. فریز و آزادسازی روی همهٔ سرورها انجام می‌شود. «پیدا نشد» به‌تنهایی حذف یا انقضا را ثابت نمی‌کند.</small>
<div id="qList"></div></div>
</section>
<script>
(()=>{
const root=document.getElementById('quotaBox'), get=id=>root.querySelector('#q'+id);
const states={expired:'منقضی زمانی',disabled:'غیرفعال',exhausted:'اتمام حجم',unlimited:'نامحدود',conflict:'تداخل مالکیت',duplicate:'شناسه تکراری',missing:'پیدا نشد',unconfigured:'سرور تعریف نشده',api_error:'خطای دریافت از سرور',traffic_error:'مصرف تأیید نشد',checking:'بررسی مستقیم',mismatch:'مغایرت یا نقص اطلاعات',ready:'آماده',below_min:'معاف از فریز • مانده کمتر از ۱۰ گیگ',excluded:'غیرفعال، منقضی یا بدون ماندهٔ محدود',unknown:'اطلاعات ناکافی',applied:'فریز شد',restored:'آزاد شد',writing:'فریز نامشخص',returning:'آزادسازی نامشخص',blocked:'آزادسازی معلق',skipped:'رد شد، نیاز به بررسی'};
const phases={empty:'هنوز عملیاتی ثبت نشده',scanning:'بررسی سرورها',preview:'پیش‌نمایش',applying:'در حال فریز',active:'گزارش فریز حجم',restoring:'در حال آزادسازی',review:'نیاز به بررسی',closed:'عملیات بسته شد'};
const gb=n=>(n/1073741824).toLocaleString('fa-IR',{maximumFractionDigits:4})+' گیگ';
let job={},busy=false,stop=false;
function button(op,label){
 const b=document.createElement('button');b.textContent=label;b.dataset.op=op;
 if(op==='apply'||op==='restore')b.className='primary';
 get('Btns').append(b);
}
function draw(){
 const phase=job.phase||'empty', rows=job.rows||[], count={},run=['applying','restoring','scanning'].includes(phase);
 let sum=0;
 for(const r of rows){
   count[r.state]=(count[r.state]||0)+1;
   if([phase==='preview'?'ready':'applied','blocked'].includes(r.state))sum+=r.delta;
 }
 get('Form').hidden=busy||!['empty','preview','closed'].includes(phase);
 get('Status').textContent=phases[phase]+(job.pct?' • '+job.pct+'٪ • '+rows.length+' اشتراک':'');
 get('Info').textContent=Object.entries(count).map(([k,v])=>states[k]+' '+v).join('  |  ')+(rows.length?' • '+(phase==='preview'?'حجم قابل فریز ':'حجم فریزشدهٔ تأییدشده ')+gb(sum):'');
 get('Bar').hidden=!run;
 get('Bar').max=rows.length||1;
 if(phase==='scanning')get('Bar').removeAttribute('value');
 else get('Bar').value=rows.length-(count[phase==='applying'?'ready':'applied']||0);
 get('Btns').replaceChildren();
 get('Report').hidden=busy||!rows.length;
 if(busy){if(run)button('pause','توقف بعد از این مورد');return;}
 if(run)button('step','ادامه عملیات');
 if(phase==='preview'&&count.ready)button('apply','فریز همهٔ '+count.ready+' اشتراک آماده');
 if(['active','review','applying'].includes(phase))button('restore','آزادسازی حجم');
 if(['active','review'].includes(phase)&&(count.writing||count.returning))button('verify','بررسی مجدد بدون تغییر حجم');
 button('status','تازه‌سازی');
 report();
}
let host='',filter='',stamp='';
function choice(target,label,selected,fn){
 const b=document.createElement('button');b.type='button';b.textContent=label;
 b.setAttribute('aria-pressed',String(selected));b.onclick=()=>{fn();report();};target.append(b);
 return b;
}
function report(){
 const rows=job.rows||[],key=job.id+':'+job.phase;
 if(stamp!==key){
   stamp=key;host='';get('Search').value='';
   filter=job.phase==='preview'&&rows.some(r=>r.state==='ready')?'ready':'';
 }
 const servers=new Map(),byHost=r=>r.host||'گزارش قبلی';
 for(const r of rows){
   const h=byHost(r);
   if(!servers.has(h))servers.set(h,{total:0,ready:0,bytes:0,frozen:0});
   const m=servers.get(h);m.total++;
   if(r.state==='ready'){m.ready++;m.bytes+=r.delta;}
   if(['applied','blocked'].includes(r.state))m.frozen+=r.delta;
 }
 const cards=get('Servers');cards.replaceChildren();
 choice(cards,'همهٔ سرورها • '+rows.length,!host,()=>{host='';filter='';});
 for(const [h,m] of servers){
   const b=choice(cards,h,host===h,()=>{host=h;filter='';});
   const desc=document.createElement('small');
   desc.textContent=m.total+' اشتراک • '+m.ready+' آماده • '+(job.phase==='preview'?'قابل فریز '+gb(m.bytes):'فریزشده '+gb(m.frozen));
   b.append(desc);
 }
 const query=get('Search').value.trim().toLowerCase();
 const group=rows.filter(r=>(!host||host===byHost(r))&&[r.name,r.host,...(r.users||[])].join(' ').toLowerCase().includes(query));
 const tabs=get('Tabs');tabs.replaceChildren();
 for(const k of ['',...Object.keys(states)]){
   const n=k?group.filter(r=>r.state===k).length:group.length;
   if(n||!k||filter===k)choice(tabs,(states[k]||'همه')+' ('+n+')',filter===k,()=>filter=k);
 }
 const list=get('List');list.replaceChildren();list.scrollTop=0;
 const filtered=group.filter(r=>!filter||filter===r.state);
 get('Count').textContent=filtered.length?'نمایش '+filtered.length+' مورد از '+rows.length:'موردی پیدا نشد. فیلتر را تغییر دهید.';
 for(const r of filtered){
   const el=document.createElement('div');el.className='qrow';
   const name=document.createElement('bdi');name.textContent=r.name;
   const state=document.createElement('strong');state.textContent=states[r.state];
   const detail=document.createElement('small');
   if(r.delta)detail.textContent='مانده قبل از فریز '+gb(r.total-r.used)+' • '+(r.state==='restored'?'آزادشده ':r.state==='applied'||r.state==='blocked'?'فریزشده ':'مقدار محاسبه‌شده ')+gb(r.delta);
   const info=document.createElement('div'),meta=document.createElement('small');
   meta.textContent=[byHost(r),...(r.users||[]),r.direct?'بررسی مستقیم':''].filter(Boolean).join(' • ');
   info.append(name,meta);
   el.append(info,state,detail);list.append(el);
 }
}
get('Search').addEventListener('input',report);
async function run(op){
 if(op==='pause'){stop=true;return;}
 if(busy)return;
 if(op==='preview'&&!get('Pct').reportValidity())return;
 if(op==='apply'&&!confirm(job.pct+'٪ از ماندهٔ فعلی '+job.rows.filter(r=>r.state==='ready').length+' اشتراک در همهٔ سرورها، مستقل از فیلترها، فریز شود؟'))return;
 if(op==='restore'&&!confirm('فریز متوقف و حجم ثبت‌شده به اشتراک‌های همین عملیات برگردد؟'))return;
 busy=true;stop=false;draw();
 try{
  do{
   const res=await fetch('index.php?page=quota',{method:'POST',headers:{'X-Quota-Token':<?=json_encode($_SESSION['quota_csrf'])?>},body:new URLSearchParams({op,id:job.id||'',pct:get('Pct').value})});
   if(!res.ok)throw Error();
   job=await res.json();draw();
   if(op==='status'||stop||!['scanning','applying','restoring'].includes(job.phase))break;
   op='step';
  }while(true);
  busy=false;draw();
 }catch(e){busy=false;get('Status').textContent='عملیات متوقف شد. وضعیت را تازه‌سازی کنید و اعتبار پیش‌نمایش و اتصال را بررسی کنید.';get('Btns').replaceChildren();button('status','دریافت وضعیت');}
}
root.addEventListener('click',e=>{if(e.target.dataset.op)run(e.target.dataset.op);});
run('status');
})();
</script>
