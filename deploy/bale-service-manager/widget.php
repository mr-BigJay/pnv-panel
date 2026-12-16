<section id="bsm" dir="rtl" data-ui-version="1.3">
<style>
body .box.bsm-shell{max-width:1180px;padding:24px;background:#111b2d;border:1px solid #29384e;border-radius:20px;box-shadow:0 12px 40px #02061740;min-width:0}
.bsm-shell>h2,.bsm-shell>.sub{display:none}
#bsm{color:#e2e8f0;margin:0;min-width:0;line-height:1.75;font-size:14px}
#bsm *{box-sizing:border-box;min-width:0}
#bsm [hidden]{display:none!important}
#bsm h3,#bsm h4{margin:0;color:#f1f5f9;font-weight:700}
#bsm h3{font-size:23px}#bsm h4{font-size:16px}
#bsm small,#bsm .bs-note{display:block;color:#a8b8ce;font-size:13px;line-height:1.9}
#bsm .bs-head{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:4px 0 20px}
#bsm .bs-eyebrow{font-size:11px;letter-spacing:.04em;color:#93c5fd}
#bsm .bs-live{border:1px solid #334155;border-radius:999px;padding:5px 12px;font-size:12px;white-space:nowrap;color:#cbd5e1}
#bsm .bs-live::before{content:"";display:inline-block;width:7px;height:7px;border-radius:50%;background:#94a3b8;margin-left:7px}
#bsm .bs-live.good::before{background:#34d399}#bsm .bs-live.bad::before{background:#f87171}
#bsm .bs-tabs{display:flex;gap:5px;overflow-x:auto;overscroll-behavior-inline:contain;scrollbar-width:thin;padding:5px;background:#0b1424;border:1px solid #29384e;border-radius:12px;margin:0 0 18px}
#bsm button{display:inline-flex;align-items:center;justify-content:center;gap:7px;width:auto;min-height:44px;background:#24344b;border:1px solid #394b65;color:#e2e8f0;font:inherit;font-size:13px;font-weight:600;padding:10px 15px;margin:0;border-radius:9px;cursor:pointer;line-height:1.5}
#bsm button:hover:not(:disabled){filter:brightness(1.16)}
#bsm button:focus-visible,#bsm input:focus-visible,#bsm summary:focus-visible{outline:2px solid #93c5fd;outline-offset:3px}
#bsm button:disabled{opacity:.45;cursor:default}
#bsm .bs-tabs button{flex:1 0 auto;white-space:nowrap;border-color:transparent;background:transparent;color:#a8b8ce;min-height:46px;padding:10px 14px}
#bsm .bs-tabs button[aria-selected="true"]{background:#1e3a65;border-color:#416aa1;color:#eff6ff;box-shadow:inset 0 -2px #60a5fa}
#bsm .bs-tabicon{font-size:16px;line-height:1;color:#93c5fd}
#bsm .bs-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
#bsm .bs-cell,#bsm .bs-card{background:#182539;border:1px solid #304057;border-radius:13px;padding:16px;overflow-wrap:anywhere}
#bsm .bs-cell b{font-size:13px;font-weight:600;color:#dbe5f2}
#bsm .bs-cell small{font-size:12px;margin-top:8px;line-height:1.65}
#bsm .bs-status{font-size:13px;line-height:1.5;margin-top:9px;display:inline-flex;align-items:center;gap:7px;padding:3px 9px;border-radius:7px;background:#0e1929}
#bsm .bs-status::before{content:"";width:7px;height:7px;flex-shrink:0;border-radius:50%;background:currentColor}
#bsm .good{color:#86efac}#bsm .bad{color:#fca5a5}#bsm .unknown{color:#fcd34d}
#bsm .bs-heading{margin-bottom:14px}
#bsm .bs-stack{display:grid;gap:14px}
#bsm .bs-split{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:14px}
#bsm .bs-actions{display:flex;flex-wrap:wrap;gap:9px;margin:14px 0 0}
#bsm .bs-actions button{flex:1 1 135px}
#bsm button.primary,#bsm button[name="save"]{background:#1d4ed8;border-color:#3979ee;color:#fff}
#bsm button.danger{background:#40252f;border-color:#714050;color:#fecaca}
#bsm .bs-alert{padding:10px 14px;background:#0d192a;border:1px solid #334155;border-radius:10px;margin-bottom:14px;overflow-wrap:anywhere}
#bsm .bs-alert:empty{display:none}
#bsm label{display:block;font-size:13px;margin:14px 0 6px;color:#dbe5f2}
#bsm input:not([type="checkbox"]){width:100%;min-height:46px;padding:11px 13px;font:inherit;font-size:16px;border:1px solid #3b4e68;border-radius:9px;background:#0d182a;color:#f1f5f9}
#bsm input[type="checkbox"]{width:20px;height:20px;margin:0 0 0 8px;accent-color:#3b82f6;flex:none}
#bsm label.bs-toggle,#bsm .toggle{display:flex;align-items:center;gap:8px;margin:0;min-height:44px}
#bsm .bs-result{margin-top:14px;padding:14px;border:1px solid #34465d;border-radius:10px;background:#0c1728;overflow-wrap:anywhere}
#bsm pre{direction:ltr;unicode-bidi:plaintext;text-align:left;white-space:pre-wrap;overflow-wrap:anywhere;font-size:12px;max-height:360px;overflow:auto;background:#0b1220;padding:16px;border-radius:10px;border:1px solid #2b3a51;margin:12px 0 0}
#bsm .bs-step-row{display:flex;gap:8px;margin:14px 0}
#bsm .bs-step{flex:1;padding:8px;border-top:3px solid #35445a;color:#a8b8ce;font-size:12px}
#bsm .bs-step.current{border-color:#60a5fa;color:#dbeafe}
#bsm .bs-settings form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:0}
#bsm .bs-field{padding:13px;background:#101d30;border:1px solid #2d4058;border-radius:10px}
#bsm .bs-field label{margin:0 0 7px}
#bsm .bs-field .hint,#bsm .bs-settings .hint{background:transparent;color:#a8b8ce;padding:0;margin:8px 0 0;font-size:12px;line-height:1.8}
#bsm .bs-settings .bs-wide{grid-column:1/-1}
#bsm .bs-settings details{padding:12px;border:1px solid #304057;border-radius:10px;margin-top:12px}
#bsm .bs-settings summary{cursor:pointer;color:#bfdbfe;min-height:30px}
#bsm .bs-settings .steps{background:transparent;border:0;padding:8px 0 0;margin:0;color:#a8b8ce;font-size:13px}
#bsm .bs-settings .hint code{display:block;direction:ltr;text-align:left;overflow-wrap:anywhere}
#bsm .bs-settings .bs-actions{margin-top:0}
#bsm .bs-settings button[name="set_webhook"]{background:#392969;border-color:#6654a0}
@media(max-width:850px){#bsm .bs-grid{grid-template-columns:repeat(2,minmax(0,1fr))}#bsm .bs-split{grid-template-columns:minmax(0,1fr)}}
@media(max-width:600px){body .box.bsm-shell{padding:13px;border-radius:14px;width:100%;max-width:100%}#bsm .bs-head{align-items:flex-start;gap:8px;padding-bottom:13px}#bsm h3{font-size:20px}#bsm .bs-live{font-size:11px;padding:5px 8px}#bsm .bs-tabs{margin-inline:0;margin-bottom:14px}#bsm .bs-tabs button{font-size:13px;flex:0 0 auto}#bsm .bs-grid,#bsm .bs-settings form{grid-template-columns:minmax(0,1fr);gap:9px}#bsm .bs-cell,#bsm .bs-card{padding:13px}#bsm .bs-actions{display:grid;grid-template-columns:minmax(0,1fr)}#bsm .bs-actions button{width:100%;min-height:46px}#bsm pre{max-height:280px}#bsm .bs-head small{font-size:12px}}
@media(prefers-reduced-motion:no-preference){#bsm .bs-panel:not([hidden]){animation:bsm-in .14s ease-out}@keyframes bsm-in{from{opacity:.6;transform:translateY(3px)}to{opacity:1;transform:none}}}
</style>
<header class="bs-head"><div><div class="bs-eyebrow">مرکز مدیریت پرداخت</div><h3>بله — پرداخت آنی</h3><small>پایش سرویس‌ها، مدیریت اتصال و تنظیمات پرداخت</small></div><span class="bs-live" id="bsLive" role="status">در حال بررسی</span></header>
<nav class="bs-tabs" role="tablist" aria-label="بخش‌های مدیریت بله">
<button type="button" role="tab" id="bsTab-overview" aria-controls="bsPanel-overview" aria-selected="true" data-tab="overview"><span class="bs-tabicon" aria-hidden="true">▦</span> نمای کلی</button>
<button type="button" role="tab" id="bsTab-service" aria-controls="bsPanel-service" aria-selected="false" tabindex="-1" data-tab="service"><span class="bs-tabicon" aria-hidden="true">⚙</span> مدیریت سرویس</button>
<button type="button" role="tab" id="bsTab-session" aria-controls="bsPanel-session" aria-selected="false" tabindex="-1" data-tab="session"><span class="bs-tabicon" aria-hidden="true">♙</span> نشست و ورود</button>
<button type="button" role="tab" id="bsTab-tests" aria-controls="bsPanel-tests" aria-selected="false" tabindex="-1" data-tab="tests"><span class="bs-tabicon" aria-hidden="true">◎</span> عیب‌یابی</button>
<button type="button" role="tab" id="bsTab-events" aria-controls="bsPanel-events" aria-selected="false" tabindex="-1" data-tab="events"><span class="bs-tabicon" aria-hidden="true">≡</span> رویدادها</button>
<button type="button" role="tab" id="bsTab-settings" aria-controls="bsPanel-settings" aria-selected="false" tabindex="-1" data-tab="settings"><span class="bs-tabicon" aria-hidden="true">⚒</span> تنظیمات</button>
</nav>
<div id="bsNotice" class="bs-alert" role="status" aria-live="polite"></div>
<section class="bs-panel bs-stack" id="bsPanel-overview" role="tabpanel" aria-labelledby="bsTab-overview">
<div class="bs-card"><div class="bs-heading"><h4>سلامت سرویس‌ها</h4><small>وضعیت اتصال واقعی؛ بررسی هر ۱۰ ثانیه</small></div><div class="bs-grid" id="bsCards"></div></div>
<div class="bs-card"><h4>دسترسی سریع</h4><div class="bs-actions"><button type="button" class="primary" data-a="diagnose">عیب‌یابی کامل</button><button type="button" data-a="repair">تعمیر اتصال</button><button type="button" data-a="restart">راه‌اندازی مجدد</button></div></div>
</section>
<section class="bs-panel bs-stack" id="bsPanel-service" role="tabpanel" aria-labelledby="bsTab-service" hidden>
<div class="bs-card"><div class="bs-heading"><h4>وضعیت و کنترل Listener</h4><small>کنترل سرویس واسط دریافت پیام پست‌بانک</small></div><div class="bs-grid" id="bsServiceCards"></div><div class="bs-actions"><button type="button" class="primary" data-a="start">شروع</button><button type="button" class="danger" data-a="stop">توقف</button><button type="button" data-a="restart">راه‌اندازی مجدد</button><button type="button" data-a="repair">تعمیر اتصال</button></div></div>
<div class="bs-card"><h4>بازیابی اتصال</h4><label class="bs-toggle"><input class="bs-switch" type="checkbox" id="bsAuto"> بازیابی خودکار محدود (اختیاری)</label><div class="bs-note">حداکثر دو تلاش در ساعت؛ هنگام پردازش پرداخت یا ورود مجدد اجرا نمی‌شود. سرویس متوقف‌شده به‌صورت دستی را روشن نمی‌کند.</div></div>
</section>
<section class="bs-panel bs-stack" id="bsPanel-session" role="tabpanel" aria-labelledby="bsTab-session" hidden>
<div class="bs-card"><h4>ورود مجدد به حساب بله</h4><small>نشست فعلی تا تأیید و نصب نشست جدید حفظ می‌شود.</small>
<div class="bs-step-row" aria-hidden="true"><div class="bs-step current" id="bsStep1">۱. شماره موبایل</div><div class="bs-step" id="bsStep2">۲. کد ورود</div><div class="bs-step" id="bsStep3">۳. نصب نشست</div></div>
<div id="bsLoginState" class="bs-result bs-note" role="status"></div>
<div id="bsPhoneWrap"><label for="bsPhone">شماره موبایل حساب صاحب کارت</label><input id="bsPhone" type="tel" inputmode="tel" autocomplete="off" dir="ltr" placeholder="09XXXXXXXXX"><div class="bs-actions"><button type="button" class="primary" data-a="login_begin">ارسال کد ورود</button></div></div>
<div id="bsCodeWrap" hidden><label for="bsCode">کد تأیید بله</label><input id="bsCode" type="password" inputmode="numeric" autocomplete="one-time-code" dir="ltr" maxlength="8"><div class="bs-actions"><button type="button" class="primary" data-a="login_code">تأیید کد</button><button type="button" data-a="login_resend">ارسال مجدد کد</button></div></div>
<div class="bs-actions"><button type="button" id="bsApply" class="primary" data-a="login_apply" hidden>نصب نشست و شروع سرویس</button><button type="button" id="bsCancel" data-a="login_cancel" hidden>لغو ورود</button></div></div>
<div class="bs-card"><h4>بازیابی نشست قبلی</h4><small>نصب نشست یا ری‌استارت ممکن است واریزهای زمان قطعی را کنار بگذارد. کد ورود در لاگ ذخیره نمی‌شود.</small><div class="bs-actions"><button type="button" id="bsRestore" data-a="restore" disabled>بازیابی نشست قبلی</button></div></div>
</section>
<section class="bs-panel bs-stack" id="bsPanel-tests" role="tabpanel" aria-labelledby="bsTab-tests" hidden>
<div class="bs-card"><h4>تست‌های غیرمالی</h4><small>بررسی مسیرهای ارتباطی بدون ایجاد تراکنش مالی</small><div class="bs-actions"><button type="button" class="primary" data-a="diagnose">عیب‌یابی کامل</button><button type="button" data-a="test_forward">تست حساب واسط ← بازو</button><button type="button" data-a="test_ingest">تست Ingest با کلید Listener</button><button type="button" data-a="admin_test">تست ارسال بازو به مدیر</button></div><div class="bs-grid" id="bsDiagnosticCards" style="margin-top:14px"></div><div id="bsTest" class="bs-result bs-note">هنوز تست جدیدی اجرا نشده است.</div></div>
<div class="bs-card"><h4>BankRelay روی گوشی</h4><div class="bs-note">نشست موبایل و Inbox از سرور قابل مشاهده یا تعمیر مستقیم نیستند. در اپلیکیشن Diagnose و Test Send را اجرا کنید. پیام تست غیرمالی PNV HEALTHCHECK است. دریافت واریز واقعی تنها با رویداد جدید تأیید می‌شود.</div></div>
</section>
<section class="bs-panel bs-stack" id="bsPanel-events" role="tabpanel" aria-labelledby="bsTab-events" hidden>
<div class="bs-card"><h4>رویدادهای سلامت</h4><small>آخرین عملیات مدیریتی و وضعیت دریافت؛ بدون متن بانکی یا رمز</small><pre id="bsEvents" tabindex="0" aria-label="رویدادهای سرویس">—</pre></div>
</section>
<section class="bs-panel bs-stack bs-settings" id="bsPanel-settings" role="tabpanel" aria-labelledby="bsTab-settings" hidden>
<div class="bs-card"><h4>تنظیمات اتصال و پرداخت</h4><small>تنظیمات حساس بازو، Webhook و زمان‌بندی پرداخت</small><div id="bsLegacy"></div><p class="bs-note" id="bsSettingsFallback" hidden>فرم اصلی تنظیمات در پایین صفحه در دسترس است.</p></div>
</section>
</section>
<script>
document.addEventListener('DOMContentLoaded',()=>{'use strict';const csrf=<?php echo json_encode($_SESSION['bsm_csrf'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>; const $=id=>document.getElementById(id); const root=$('bsm'); let busy=false, state={},api={}, activeTab='overview', healthChecking=false, nextHealthCheck=0, forceInitialCheck=false;const fmt=t=>t?new Date(t*1000).toLocaleString('fa-IR',{timeZone:'Asia/Tehran'}):'—';
const errors={health_cache_unavailable:'ذخیره نتیجه سلامت در سرور ناموفق بود.',health_check_running:'بررسی ارتباط در حال اجراست؛ نتیجه پس از تکمیل نمایش داده می‌شود.',health_config_changed:'تنظیمات تغییر کرده است؛ بررسی مجدد لازم است.',payment_processing:'در حال پردازش پرداخت؛ پس از اتمام دوباره تلاش کنید.',manager_unavailable:'سرویس مدیریت در دسترس نیست.',manager_timeout:'پاسخ سرویس مدیریت به پایان مهلت رسید.',service_action_failed:'عملیات Systemd ناموفق بود.',login_rate_limited:'برای درخواست مجدد کمی صبر کنید.',invalid_phone:'شماره موبایل معتبر وارد کنید.',login_in_progress:'ورود دیگری در جریان است.',invalid_stage_or_code:'مرحله یا کد ورود نامعتبر است.',resend_cooldown:'حداقل ۶۰ ثانیه پس از ارسال کد صبر کنید.',login_owner_mismatch:'این ورود متعلق به نشست مدیریتی دیگری است.',listener_not_healthy:'ابتدا اتصال Listener را برقرار کنید.',candidate_not_ready:'نشست جدید هنوز آماده نیست.',backup_missing:'بکاپ نشست موجود نیست.',test_in_progress:'تست قبلی هنوز در جریان است.',login_failed_or_timeout:'ورود ناموفق بود یا مهلت آن پایان یافت.',invalid_code:'کد ورود نادرست است.'};
const stages={idle:'ورود جدید در جریان نیست.',starting:'در حال اتصال برای ورود…',phone_sent:'درخواست کد ارسال شد؛ منتظر پاسخ بله…',code:'کد تأیید را وارد کنید.',verifying:'در حال اعتبارسنجی کد…',resending:'درخواست کد جدید…',saving:'در حال ذخیره نشست موقت…',ready:'نشست جدید ایجاد شده؛ برای جایگزینی تأیید کنید.',failed:'ورود ناموفق؛ مجدداً تلاش کنید.'};
const tabs=[...root.querySelectorAll('[role="tab"]')];
function showTab(name,focus=false,remember=true){
 if(!tabs.some(t=>t.dataset.tab===name))name='overview';
 activeTab=name;
 for(const t of tabs){const on=t.dataset.tab===name;t.setAttribute('aria-selected',String(on));t.tabIndex=on?0:-1;$(t.getAttribute('aria-controls')).hidden=!on;if(on&&focus){t.focus({preventScroll:true});t.scrollIntoView({block:'nearest',inline:'nearest'});}}
 if(remember){try{history.replaceState(null,'','#bsm-'+name);}catch(e){}}
}
function moveSettings(){
 const shell=root.parentElement;
 const steps=[...shell.children].find(el=>el.classList.contains('steps'));
 const form=steps?.nextElementSibling;
 if(!shell?.classList.contains('box')||!steps?.classList.contains('steps')||form?.tagName!=='FORM'||!form.querySelector('[name="bsm_csrf"]')||!form.querySelector('[name="save"]')){$('bsSettingsFallback').hidden=false;return;}
 const dest=$('bsLegacy');
 const fields=['bot_username','bot_token','admin_chat_ids','pay_window_seconds','match_grace_seconds'];
 const groups=fields.map(id=>{const el=form.querySelector('#'+id);const label=el?.previousElementSibling;const hint=el?.nextElementSibling;return {el,label,hint};});
 if(groups.some(g=>!g.el||g.label?.tagName!=='LABEL')){$('bsSettingsFallback').hidden=false;return;}
 shell.classList.add('bsm-shell');
 const toggle=form.querySelector('.toggle');if(toggle){const wrap=document.createElement('div');wrap.className='bs-field bs-wide';toggle.before(wrap);wrap.append(toggle);}
 for(const {el,label,hint} of groups){const wrap=document.createElement('div');wrap.className='bs-field';label.before(wrap);wrap.append(label,el);if(hint?.classList.contains('hint'))wrap.append(hint);}
 const remaining=[...form.children].filter(e=>e.classList.contains('hint'));for(const h of remaining){h.classList.add('bs-field','bs-wide');}
 const actions=document.createElement('div');actions.className='bs-actions bs-wide';const buttons=[...form.querySelectorAll('button[type="submit"]')];for(const b of buttons)actions.append(b);form.append(actions);
 form.addEventListener('submit',()=>{try{history.replaceState(null,'','#bsm-settings');}catch(e){}});
 const guide=document.createElement('details');const summary=document.createElement('summary');summary.textContent='راهنمای راه‌اندازی و استفاده';guide.append(summary,steps);
 dest.append(form,guide);
}
moveSettings();
const initial=location.hash.match(/^#bsm-([a-z]+)$/)?.[1];
const hasPostMessage=[...root.parentElement.children].some(el=>el.classList.contains('msg')||el.classList.contains('err'));forceInitialCheck=hasPostMessage;
showTab(hasPostMessage?'settings':initial||'overview',false,false);
const selected=tabs.find(t=>t.dataset.tab===activeTab);if(selected)selected.scrollIntoView({block:'nearest',inline:'nearest'});
root.querySelector('.bs-tabs').addEventListener('keydown',e=>{const i=tabs.indexOf(e.target);if(i<0)return;let n;if(e.key==='ArrowLeft')n=(i+1)%tabs.length;else if(e.key==='ArrowRight')n=(i+tabs.length-1)%tabs.length;else if(e.key==='Home')n=0;else if(e.key==='End')n=tabs.length-1;else return;e.preventDefault();showTab(tabs[n].dataset.tab,true);});
window.addEventListener('hashchange',()=>showTab(location.hash.match(/^#bsm-([a-z]+)$/)?.[1]||'overview',false,false));
function notice(t,bad=false){$('bsNotice').textContent=t;$('bsNotice').className='bs-alert '+(bad?'bad':'good');}
async function call(action,extra={}){const u=new URL(location.href);u.searchParams.set('bsm','1');const r=await fetch(u,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-BSM-CSRF':csrf},body:JSON.stringify({action,...extra}),cache:'no-store'});const d=await r.json();if(!d.ok)throw Error(errors[d.error]||d.error||'عملیات ناموفق');return d.data;}
function cell(title,value,kind,detail){const e=document.createElement('div');e.className='bs-cell';let b=document.createElement('b');b.textContent=title;e.append(b);let v=document.createElement('div');v.className='bs-status '+kind;v.textContent=value;e.append(v);let s=document.createElement('small');s.textContent=detail||'';e.append(s);return e;}
function apiCard(title,ok,good,bad,detail=''){
 const checked=api.checked_at?('آخرین بررسی: '+fmt(api.checked_at)):'';
 const extra=[detail,checked].filter(Boolean).join(' | ');
 if(ok===undefined)return cell(title,healthChecking?'در حال بررسی':'تست نشده','unknown',extra);
 if(api.stale||Date.now()/1000-api.checked_at>=300)return cell(title,healthChecking?'در حال بررسی مجدد':'نتیجه قدیمی؛ نیازمند بررسی','unknown',extra+' | آخرین نتیجه: '+(ok?good:bad));
 return cell(title,ok?good:bad,ok?'good':'bad',extra);
}
function ingestCard(){
 const key=state.ingest_key_configured;
 const t=state.test||{}, hasTest=typeof t.ingest==='string', fresh=hasTest&&!!t.at&&Date.now()/1000-t.at<300;
 if(key===false)return cell('Ingest','کلید تنظیم نشده','bad');
 if(key===undefined)return cell('Ingest','در انتظار بررسی','unknown');
 if(fresh)return cell('Ingest',t.ingest==='safe_ignored'&&t.ingest_http===200?'تست ارتباط موفق':'تست ارتباط ناموفق',t.ingest==='safe_ignored'&&t.ingest_http===200?'good':'bad','آخرین تست: '+fmt(t.at));
 return cell('Ingest','کلید تنظیم شده؛ '+(hasTest?'تست قدیمی':'تست مسیر لازم است'),'unknown',hasTest?'آخرین تست: '+fmt(t.at):'تست واقعی از Listener جداگانه است.');
}
function render(){api=state.api_health||{};const u=state.unit||{},h=state.health||{},active=u.ActiveState==='active',p=!!state.poll_healthy; const cards=$('bsCards');cards.replaceChildren(cell('سرویس Listener',u.ActiveState||'نامشخص',active?'good':'bad',u.SubState||''),cell('نشست و WebSocket',p?'اتصال عملیاتی':state.session_file?'فایل موجود؛ اتصال تأیید نشده':'نشست موجود نیست',p?'good':'unknown',h.poll_error||''),cell('خواندن پیام پست‌بانک',p?'موفق':'نیازمند بررسی',p?'good':'unknown','آخرین خواندن: '+fmt(h.last_poll)),apiCard('Bot API',api.api===undefined?undefined:api.api&&api.username_match,'متصل','ناموفق / مقصد متفاوت'),apiCard('Webhook',api.webhook,'ثبت صحیح','نیازمند بررسی','صف: '+(api.pending??'—')),ingestCard(),cell('آخرین ارسال واریز',h.last_forward_at?(h.last_forward_ok?'ارسال پذیرفته شد':'ناموفق'):'ثبت نشده',h.last_forward_at?(h.last_forward_ok?'good':'bad'):'unknown',fmt(h.last_forward_at)),cell('آخرین Ingest واقعی',h.last_ingest_at?'HTTP '+(h.last_ingest_http??'—'):'ثبت نشده',h.last_ingest_paid?'good':'unknown','تأیید پرداخت: '+fmt(h.last_payment_confirmed)),cell('نوع زمان پیام',h.date_type||'نامشخص',['int','float','datetime'].includes(h.date_type)?'good':'unknown','رد آخر: '+fmt(h.last_skipped)),cell('BankRelay','نیازمند تست گوشی','unknown','تأیید نشست از موبایل'));
$('bsDiagnosticCards').replaceChildren(apiCard('Bot API',api.api===undefined?undefined:api.api&&api.username_match,'متصل','ناموفق / مقصد متفاوت'),apiCard('Webhook',api.webhook,'ثبت صحیح','نیازمند بررسی','صف: '+(api.pending??'—')),ingestCard());$('bsLive').textContent=p?'اتصال برقرار':active?'نیازمند بررسی':'سرویس غیرفعال';$('bsLive').className='bs-live '+(p?'good':active?'unknown':'bad');$('bsServiceCards').replaceChildren(cell('وضعیت سرویس',u.ActiveState||'نامشخص',active?'good':'unknown',u.SubState||''),cell('آخرین خواندن پست‌بانک',fmt(h.last_poll),p?'good':'unknown',h.poll_error||''),cell('پردازش پرداخت',h.busy?'در حال پردازش':p?'در انتظار':'نامشخص',h.busy?'unknown':p?'good':'unknown','PID: '+(u.MainPID||'—')));let stage=state.login||'idle';const step=['ready','saving'].includes(stage)?3:['code','verifying','resending','phone_sent'].includes(stage)?2:1;for(let i=1;i<=3;i++)$('bsStep'+i).classList.toggle('current',i<=step);$('bsLoginState').textContent=(stages[stage]||stage)+(state.login_error?' — '+(errors[state.login_error]||state.login_error):'');$('bsPhoneWrap').hidden=!['idle','failed'].includes(stage);$('bsCodeWrap').hidden=stage!=='code';$('bsApply').hidden=stage!=='ready';$('bsCancel').hidden=stage==='idle';$('bsRestore').disabled=!state.backup_exists;$('bsAuto').checked=!!state.auto_repair;
const t=state.test||{};$('bsTest').textContent=t.id?fmt(t.at)+' | '+(t.forward?'Forward: '+t.forward+' | ':'')+(t.ingest?'Ingest: '+t.ingest+' HTTP '+(t.ingest_http??'—'):'')+' — پذیرش ارسال با تحویل نهایی یکسان نیست.':'هنوز نتیجه تست ثبت نشده است.';
$('bsEvents').textContent=[...(state.events||[]).map(x=>fmt(x.at)+' '+x.event),h.last_poll?'POLL '+fmt(h.last_poll):'',h.poll_error?'ERROR '+h.poll_error:''].filter(Boolean).join('\n')||'—';}
async function backgroundHealth(){
 if(busy||healthChecking||Date.now()<nextHealthCheck)return;
 if(!forceInitialCheck&&state.api_health&&!state.api_health.stale&&Date.now()/1000-state.api_health.checked_at<300)return;
 healthChecking=true;nextHealthCheck=Date.now()+60000;const force=forceInitialCheck;forceInitialCheck=false;render();
 try{await call('api_check',{force});if(!busy){const latest=await call('status');if(!busy)state=latest;}}
 catch(e){/* Existing timestamped cache is retained; no success is fabricated. */}
 finally{healthChecking=false;if(!busy)render();}
}
async function refresh(){if(busy)return;busy=true;let ok=false;try{state=await call('status');render();ok=true;}catch(e){$('bsLive').textContent='وضعیت تأیید نشده';$('bsLive').className='bs-live unknown';notice(e.message,true);}finally{busy=false;}if(ok)void backgroundHealth();}
root.addEventListener('click',async e=>{const tab=e.target.closest('button[data-tab]');if(tab){showTab(tab.dataset.tab,true);return;}const b=e.target.closest('button[data-a]');if(!b||busy)return;let a=b.dataset.a;if(['stop','restart','repair','restore','login_apply'].includes(a)&&!confirm('این اقدام ممکن است دریافت پیام را موقتاً قطع کند. ادامه می‌دهید؟'))return;busy=true;b.disabled=true;let extra={};try{if(a==='diagnose'){showTab('tests');state=await call('status');const result=await call('api_check',{force:true});state=await call('status');const apiOk=result.enabled&&result.api&&result.username_match&&result.webhook&&result.secret;if(state.poll_healthy){state=await call('test_all');notice(apiOk?'بررسی ارتباط انجام شد؛ نتیجه تست غیرمالی پس از چرخه بعدی نمایش داده می‌شود.':'برخی بررسی‌های ارتباط ناموفق بود؛ نتیجه کارت‌ها و تست غیرمالی را بررسی کنید.',!apiOk);}else{notice('بررسی Bot API انجام شد؛ اتصال Listener هنوز تأیید نشده است.',true);}}else if(a==='admin_test'){const d=await call(a);notice('پیام آزمایشی برای '+d.sent+' مدیر پذیرفته شد.');}else{if(['test_forward','test_ingest'].includes(a))showTab('tests');if(a==='login_begin'){extra.phone=$('bsPhone').value.trim();$('bsPhone').value='';}if(a==='login_code'){extra.code=$('bsCode').value.trim();$('bsCode').value='';}state=await call(a,extra);notice('درخواست انجام شد؛ نتیجه عملیاتی از وضعیت سلامت مشخص می‌شود.');}render();}catch(e){notice(e.message,true);}finally{busy=false;b.disabled=false;render();}});
$('bsAuto').addEventListener('change',async e=>{if(busy){render();return;}busy=true;try{state=await call('auto',{enabled:e.target.checked});render();}catch(e){notice(e.message,true);render();}finally{busy=false;}});refresh();setInterval(refresh,10000);});
</script>
