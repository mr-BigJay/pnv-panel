// Enhance the existing server-rendered pages. Keep forms, actions and URLs intact.
(() => {
    'use strict';
    const body = document.body;
    const one = (selector, root = document) => root.querySelector(selector);
    const all = (selector, root = document) => [...root.querySelectorAll(selector)];
    function node(tag, cls, label) {
        const el = document.createElement(tag);
        el.className = cls;
        if (label) el.textContent = label;
        return el;
    }
    const paths = {
        home:'M3 10 12 3l9 7v11h-6v-7H9v7H3z',
        users:'M15 21v-2a6 6 0 0 0-12 0v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M17 4q6 4 0 7 M18 14q4 1 4 7',
        renews:'M20 5v6h-6 M20 11a8 8 0 0 0-15-3 M4 19v-6h6 M4 13a8 8 0 0 0 15 3',
        support:'M5 4h14q2 0 2 2v10q0 2-2 2H9l-6 4V6q0-2 2-2 M8 10h8',
        more:'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        payments:'M3 7h18v14H3z M8 10V6a4 4 0 0 1 8 0v4',
        pulse:'M2 12h5l3-9 4 18 3-9h5',
        search:'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0 M15 15l6 6',
        back:'M15 6l-6 6 6 6', close:'M6 6l12 12M6 18 18 6',
        quota:'M4 5h16M12 9v12m-5-5 5 5 5-5',
        plans:'M3 7l9-4 9 4-9 4z M3 12l9 4 9-4M3 17l9 4 9-4',
        cards:'M3 5h18v14H3zM3 10h18M6 15h4',
        'xui-servers':'M3 3h18v7H3zM3 14h18v7H3zM7 6v1M7 17v1',
        'sms-inbox-device':'M6 2h12v20H6zM11 18h2',
        banks:'M2 9l10-6 10 6zM5 10v8M12 10v8M19 10v8M3 21h18',
        downloads:'M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5',
        upload:'M12 16V3m-5 5 5-5 5 5M4 16v5h16v-5',
        backup:'M3 10a9 9 0 1 1 1 7M3 4v6h6M12 7v5l4 2',
        telegram:'M2 11l20-8-4 18-7-6 6-7-9 6z',
        campaigns:'M3 9h6l11-5v16L9 15H3zM6 15l2 6h3l-2-6',
        logout:'M10 3H4v18h6M9 12h12m-5-5 5 5-5 5',
        settings:'M3 7h6m4 0h8M3 17h10m4 0h4M9 4h4v6H9zM13 14h4v6h-4z'
    };
    function icon(key) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
        svg.setAttribute('viewBox','0 0 24 24');
        svg.setAttribute('aria-hidden','true');
        const path = document.createElementNS(svg.namespaceURI,'path');
        path.setAttribute('d',paths[key] || paths.settings);
        svg.append(path);
        return svg;
    }
    body.classList.add('pnvUI');
    body.dir = 'rtl';
    if (document.currentScript.hasAttribute('data-login')) {
        body.classList.add('pnvLogin');
        return;
    }
    const sidebar = one('#adminSidebar');
    const page = new URL(location.href);
    const base = new URL('.',page);
    const keyOf = url => url.searchParams.has('logout') ? 'logout' :
        (url.searchParams.get('page') || url.pathname.split('/').pop().replace(/\.php$/,'') || 'dashboard')
        + (url.searchParams.get('tab')==='device' ? '-device' : '');
    const active = keyOf(page).replace(/^index$/,'dashboard').replace(/^campaign-.+$/,'campaigns');
    const links = new Map();
    function add(href,label) {
        const url = new URL(href,base);
        if (url.origin !== location.origin) return;
        const key = keyOf(url).replace(/^index$/,'dashboard');
        if (!links.has(key)) links.set(key,{url,label});
    }
    all('#adminSidebar a,.adminQuickNav a,.adminMoreSheetGrid a,.adminBottomNavItem').forEach(a=>{
        const copy=a.cloneNode(true);
        all('svg,.notifDot,.adminBottomNavBadge',copy).forEach(n=>n.remove());
        add(a.href, copy.textContent.trim());
    });
    if (!links.size && !sidebar && !one('.campaignShell')) return;
    if (!window.HTMLDialogElement || !HTMLDialogElement.prototype.showModal) return;
    for (const [file,label] of [['./','خانه'],['users.php','کاربران'],['index.php?page=renews','تمدیدها'],
        ['index.php?page=payments','خریدها'],['index.php?page=support','پیام‌ها'],['index.php?page=banks','اتصال بانک'],
        ['plans.php','پلن‌ها'],['index.php?page=quota','مدیریت فریز حجم'],['campaigns.php','کمپین‌ها'],['index.php?page=cards','کارت‌ها'],
        ['downloads.php','دانلودها'],['index.php?page=upload','آپلود CSV'],['telegram.php','تلگرام'],
        ['xui-servers.php','سرورها'],['bale.php','بله'],['backup.php','پشتیبان‌گیری'],['sms.php','پیامک'],['index.php?logout=1','خروج']]) add(file,label);
    const labels={dashboard:'خانه',users:'کاربران',payments:'خریدها',renews:'تمدیدها',support:'پیام‌ها'};
    const route = key => ({dashboard:'home',sms:'support',bale:'support','sms-inbox':'payments'})[key] || key;
    function link(key) {
        const data = links.get(key);
        const a=node('a','pnvLink');
        a.href=data.url.href;
        a.dataset.section=key;
        if (active===key) a.setAttribute('aria-current','page');
        a.append(icon(route(key)),node('span','',labels[key] || data.label));
        return a;
    }
    const rail=node('nav','pnvRail');
    rail.setAttribute('aria-label','مدیریت');
    const brand=node('div','pnvBrand','پنل مدیریت');
    brand.prepend(icon('more'));
    rail.append(brand);
    const groups=[['دسترسی سریع',Object.keys(labels)],['مدیریت خدمات',['plans','quota','campaigns','cards','downloads','xui-servers']],
        ['پرداخت و ارتباطات',['banks','sms-inbox','sms-inbox-device','bale','telegram','sms']]];
    const rest=new Set(links.keys());
    for (const [name,keys] of groups) {
        if (!keys.some(k=>rest.has(k))) continue;
        rail.append(node('small','',name));
        for (const key of keys) if(rest.delete(key)) rail.append(link(key));
    }
    rail.append(node('small','','سایر'));
    rest.forEach(k=>{ if(k!=='logout') rail.append(link(k)); });
    rail.append(link('logout'));
    const dock=node('nav','pnvDock');
    dock.setAttribute('aria-label','دسترسی سریع');
    for (const k of ['dashboard','renews','payments','support']) dock.append(link(k));
    const more=node('button','pnvLink');
    more.type='button';
    more.append(icon('more'),node('span','','بیشتر'));
    more.setAttribute('aria-haspopup','dialog');
    if(!one('[aria-current]',dock)) more.classList.add('selected');
    dock.append(more);
    const sheet=node('dialog','pnvSheet');
    sheet.setAttribute('aria-label','منوی مدیریت');
    const close=node('button','pnvClose');
    close.type='button';
    close.setAttribute('aria-label','بستن');
    close.append(icon('close'));
    const mobileRail=rail.cloneNode(true);
    one('.pnvBrand',mobileRail).append(close);
    sheet.append(mobileRail);
    more.onclick=()=>sheet.showModal();
    close.onclick=()=>sheet.close();
    sheet.onclick=e=>{if(e.target===sheet)sheet.close()};
    matchMedia('(min-width:769px)').addEventListener('change',()=>sheet.close());
    body.append(rail,dock,sheet);
    body.classList.add('pnvReady');
    const oldNav=one('.adminBottomNav');
    function badges() {
        for(const k of ['payments','renews','support']){
            const value=one('a[href*="page='+k+'"] .adminBottomNavBadge',oldNav)?.textContent;
            all('.pnvLink[data-section="'+k+'"]').forEach(a=>{
                one('b',a)?.remove();
                if(value)a.append(node('b','',value));
            });
        }
    }
    if(oldNav){
        badges();
        new MutationObserver(badges).observe(oldNav,{subtree:true,childList:true,characterData:true});
    }
    const stats=one('.statsSplitGrid');
    if(stats){
        const top=node('header','pnvTop');
        top.append(node('h1','','داشبورد مدیریت'),link('payments'));
        (one('.pnvOverview') || stats).before(top);
        const bars = all('.pnvBars button');
        const output = one('.pnvDay');
        function showPeriod(period) {
            const subset=bars.slice(-Number(period.dataset.days));
            const peak=Math.max(1,...subset.map(el=>Number(el.dataset.value)));
            bars.forEach(el=>{
                el.hidden=!subset.includes(el);
                el.style.setProperty('--level',(100*Number(el.dataset.value)/peak)+'%');
            });
            all('.pnvPeriod button').forEach(el=>el.setAttribute('aria-pressed',String(el===period)));
            output.textContent='جمع دوره · '+subset.reduce((n,el)=>n+Number(el.dataset.value),0).toLocaleString('fa-IR')+' ریال';
        }
        if(bars.length && output){
            bars.forEach(el=>{el.onclick=el.onfocus=()=>{output.textContent=el.getAttribute('aria-label')}});
            all('.pnvPeriod button').forEach(el=>{el.onclick=()=>showPeriod(el)});
            showPeriod(one('.pnvPeriod button'));
        }
        all('.statSplitCard',stats).forEach((el,i)=>{
            const k=['users','payments','renews'][i];
            if(!k)return;
            const a=link(k);
            a.classList.add('pnvStatLink');
            a.replaceChildren(icon(route(k)),node('span','',one('.statSplitTitle',el)?.textContent),icon('back'));
            one('.statSplitHead',el)?.replaceWith(a);
        });
    }
    const health=one('.renewsPage > .renewCard[dir="rtl"]');
    if(health && one('strong',health)){
        const details=node('details','pnvHealth');
        const title=one('strong',health);
        const summary=node('summary','');
        if(title.textContent.includes('در حال اجراست')) details.classList.add('online');
        const time=health.textContent.match(/\b\d\d:\d\d:\d\d\b/);
        summary.append(icon('pulse'),title,node('time','',time?.[0]),icon('back'));
        health.replaceWith(details);
        details.append(summary,health);
    }
    for(const list of all('.renewList,.payList')){
        const rows=all('.renewCard:not(.renewCardEmpty),.payCard:not(.payCardEmpty)',list);
        const box=list.closest('.box');
        const heading=box && one('h2',box);
        if(heading && !heading.querySelector('button,a,input'))heading.textContent=list.matches('.renewList')?'مدیریت تمدیدها':'مدیریت خریدها';
        if(!rows.length)continue;
        const search=node('label','pnvSearch');
        const input=node('input','');
        input.type='search';
        input.placeholder='جستجوی نام، موبایل یا اشتراک در این صفحه';
        input.setAttribute('aria-label',input.placeholder);
        search.append(icon('search'),input);
        const empty=node('div','pnvEmpty','نتیجه‌ای در این صفحه پیدا نشد');
        empty.setAttribute('role','status');
        list.before(search,empty);
        const norm=s=>s.toLowerCase().replace(/[۰-۹]/g,c=>'۰۱۲۳۴۵۶۷۸۹'.indexOf(c)).replace(/\s/g,'');
        for(const row of rows){
            const name=one('.renewUserName,.payUserName',row);
            if(name)name.parentElement.dataset.initial=Array.from(name.textContent.trim())[0] || '•';
            const badge=one('.statusIcon',row);
            if(badge && (row.dataset.reserve==='yes' || /رزرو: reserved\b/.test(row.textContent)) && badge.classList.contains('is-ok')){
                badge.title='رزرو شده';
                badge.setAttribute('aria-label','پرداخت تأیید شده، پلن رزرو شده');
                badge.classList.add('pnvReserved');
            }
            if(badge && badge.title)badge.append(node('span','pnvState',badge.title));
            const menu=one('.menuBtn',row);
            if(menu && badge?.classList.contains('is-pending')){
                const review=node('button','pnvReview','بررسی درخواست');
                review.type='button';
                review.onclick=e=>{e.stopPropagation();menu.click()};
                row.append(review);
            }
        }
        let status='';
        const filter=()=>{
            let count=0;
            for(const row of rows){
                const found=(!status||one('.statusIcon.'+status,row)) && norm(row.textContent).includes(norm(input.value));
                row.classList.toggle('pnvFiltered',!found);
                if(found)count++;
            }
            empty.hidden=count>0;
        };
        if(!one('.payViewTabs',box)){
            const tabs=node('div','pnvTabs');
            for(const [key,title] of [['','همه'],['is-pending','در انتظار'],['is-ok','تأیید شده'],['pnvReserved','رزرو شده'],['is-no','رد یا خطا'],['is-progress','در پردازش']]){
                const n=key?rows.filter(r=>one('.statusIcon.'+key,r)).length:rows.length;
                if(!n)continue;
                const btn=node('button','',title+' '+n.toLocaleString('fa-IR'));
                btn.type='button';
                btn.setAttribute('aria-pressed',String(!key));
                btn.onclick=()=>{status=key;all('button',tabs).forEach(b=>b.setAttribute('aria-pressed',String(b===btn)));filter()};
                tabs.append(btn);
            }
            search.after(tabs);
        }
        input.oninput=filter;
        filter();
    }
})();
