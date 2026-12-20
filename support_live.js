'use strict';
function supportChat({admin,user,url,listUrl}){
    const $=s=>document.querySelector(s), form=$('.msgComposerInner'), chat=$('#supportMessages,#userChat');
    const role=admin?'admin':'user', endpoint=new URL(url,location.href);
    endpoint.searchParams.set('live',1);
    if(admin)endpoint.searchParams.set('user',user);
    document.body.classList.add('chatV2');
    function el(tag,cls='',text=''){
        const e=document.createElement(tag);e.className=cls;e.textContent=text;return e;
    }
    function btn(text,fn){
        const b=el('button','chBtn',text);b.type='button';b.onclick=fn;return b;
    }
    const root=admin?$('#supportPage'):$('.msgApp');
    const state=el('small','chState','در حال اتصال…');
    (root.querySelector('.msgHeaderInfo')||$('.msgSidebarHeadRow')).append(state);
    const dialog=el('dialog','chModal');document.body.append(dialog);
    function sheet(title,...content){
        dialog.classList.remove('viewer');
        dialog.replaceChildren(el('strong','',title),...content,btn('بستن',()=>dialog.close()));
        if(!dialog.open)dialog.showModal();
    }
    dialog.onclick=e=>{if(e.target===dialog)dialog.close()};
    const storage={
        get(k){try{return sessionStorage.getItem('chat:'+k)||''}catch{return ''}},
        set(k,v){try{sessionStorage.setItem('chat:'+k,v)}catch{}}
    };
    const draft=role+':'+user;
    let rev='',limit=40,query='',busy=false,again=false,timer,errors=0,mode='',tickets=[],filter='all';
    let pin=storage.get('pin'),messages=[],pending=new Map(),initial=true,atEnd=true,lastSeen='',lastType=0;
    const search=el('input','chSearch');search.placeholder='جستجو در پیام‌ها';search.hidden=true;
    const jump=btn('↓',bottom), bar=el('div','chMode'), ta=form?.querySelector('textarea');
    let target,prev='',jumpID='',more=false;
    const status=msg=>{state.textContent=msg};
    async function request(args,body){
        const u=new URL(endpoint);
        for(const [k,v] of Object.entries(args))u.searchParams.set(k,v);
        const ctrl=new AbortController(),timeout=setTimeout(()=>ctrl.abort(),16000);
        try{
            const r=await fetch(u,{method:body?'POST':'GET',body,signal:ctrl.signal,cache:'no-store'});
            const j=await r.json();
            if(!r.ok||j.error)throw Error(j.error||'ارتباط برقرار نشد');
            return j;
        }finally{clearTimeout(timeout)}
    }
    function post(op,data={}){
        const fd=new FormData();
        fd.set('op',op);fd.set('csrf',form.elements.csrf.value);
        for(const [k,v] of Object.entries(data))fd.set(k,v);
        return request({},fd);
    }
    function inbox(){
        const list=$('.msgList'),q=$('#supportSearch').value.trim().toLowerCase();
        const nodes=[];
        for(const t of [...tickets].sort((a,b)=>Number(b.user===pin)-Number(a.user===pin)||b.ts-a.ts)){
            if(filter==='new'&&!t.unread || filter==='open'&&t.status!=='open'||filter==='closed'&&t.status!=='closed')continue;
            if(q&&!([t.user,t.mobile,t.names].join(' ').toLowerCase().includes(q)))continue;
            const row=el('div','chRow'),a=el('a','msgConv'+(user===t.user?' active':''));
            const u=new URL(listUrl,location.href);u.searchParams.set('user',t.user);a.href=u;
            a.dataset.username=t.user;
            const body=el('div','msgConvBody'),top=el('div','msgConvTop');
            top.append(el('b','msgConvName',t.user),el('small','msgConvTime',t.ts?new Date(t.ts*1000).toLocaleString('fa-IR',{hour:'2-digit',minute:'2-digit',timeZone:'Asia/Tehran'}):''));
            body.append(top,el('small','chPhone',t.mobile||''),el('div','msgConvPreview',t.preview));
            a.append(el('div','msgAvatar',t.user.slice(0,1)),body);
            if(t.unread)a.append(el('span','msgBadge',t.unread));
            const star=btn(pin===t.user?'★':'☆',()=>{pin=pin===t.user?'':t.user;storage.set('pin',pin);inbox()});
            star.title='سنجاق گفتگو';row.append(a,star);nodes.push(row);
        }
        list.replaceChildren(...(nodes.length?nodes:[el('p','msgEmpty','گفتگویی پیدا نشد')]));
    }
    if(admin){
        const tabs=el('div','chTabs');
        for(const [k,v] of Object.entries({all:'همه',new:'نخوانده',open:'منتظر پاسخ',closed:'بسته'})){
            const b=btn(v,()=>{filter=k;for(const child of tabs.children)child.ariaPressed=String(child===b);inbox()});
            b.ariaPressed=String(k===filter);tabs.append(b);
        }
        $('.msgSidebarHead').append(tabs);
        $('#supportSearch').placeholder='نام، موبایل یا اشتراک';
        $('#supportSearch').addEventListener('input',inbox);
    }
    function bottom(){
        if(!chat)return;
        chat.scrollTop=chat.scrollHeight;atEnd=true;jump.hidden=true;jump.textContent='↓';
        seen();
    }
    function seen(){
        const m=messages.at(-1);
        if(!m||!atEnd||query||document.hidden||!chat.clientHeight||lastSeen===m.id||dialog.open)return;
        lastSeen=m.id;
        post('seen',{id:m.id}).catch(()=>{lastSeen=''});
    }
    let drawIcon;
    function switchMode(next='',m){
        if(mode==='edit')ta.value=prev;
        mode=next;target=m;bar.replaceChildren();bar.hidden=!m;
        if(m){
            if(mode==='edit'){prev=ta.value;ta.value=m.text}
            bar.append(el('span','',(next==='edit'?'ویرایش • ':'پاسخ • ')+(m.text||'تصویر')),btn('×',()=>switchMode()));
            ta.focus({preventScroll:true});
        }
        drawIcon(form.querySelector('button[type=submit]'),next==='edit'?'ok':'send',next==='edit'?'ثبت ویرایش':'ارسال');
        form.querySelector('input[type=file]').disabled=next==='edit';
        ta.dispatchEvent(new Event('input'));
    }
    function menu(m){
        const options=[btn('پاسخ',()=>{dialog.close();switchMode('reply',m)})];
        if(m.text)options.push(btn('کپی متن',async()=>{
            try{await navigator.clipboard.writeText(m.text);dialog.close();status('کپی شد')}catch{sheet('متن پیام',el('p','',m.text))}
        }));
        const own=m.sender===role,age=Date.now()/1000-m.timestamp;
        if(own&&(admin||age<=900))options.push(btn('ویرایش',()=>{dialog.close();switchMode('edit',m)}));
        if(admin||own&&age<=300)options.push(btn('حذف',()=>sheet('این پیام حذف شود؟',btn('حذف پیام',async()=>{
            try{await post('delete',{id:m.id});dialog.close();sync()}catch(e){sheet(e.message)}
        }))));
        sheet((m.text||'تصویر').slice(0,80),...options);
    }
    function showImage(src){
        const img=el('img'),save=el('a','chBtn','دانلود تصویر');
        img.src=save.href=src;save.download='image';sheet('',img,save);dialog.classList.add('viewer');
        let y=0;img.ontouchstart=e=>{y=e.touches.length===1?e.touches[0].clientY:null};
        img.ontouchend=e=>{if(y!==null&&e.changedTouches[0].clientY-y>110&&window.visualViewport?.scale===1)dialog.close()};
        img.ondblclick=()=>img.classList.toggle('zoom');
    }
    function go(id){
        const node=[...chat.children].find(n=>n.dataset.id===id);
        if(node){node.scrollIntoView({block:'center'});node.animate([{filter:'brightness(2)'},{filter:'none'}],850);jumpID=''}
        else if(query||more&&limit<2000){jumpID=id;search.value=query='';limit=Math.min(limit+80,2000);sync()}
        else{jumpID='';status('پیام اصلی در دسترس نیست')}
    }
    function bubble(m){
        const own=m.sender===role;
        const box=el('article','chBubble '+(own?'own':'other'));
        box.dataset.id=m.id;
        if(m.reply_to)box.append(btn('↩ '+m.reply_to.text,()=>go(m.reply_to.id)));
        if(m.image){
            const img=el('img');img.alt='تصویر';img.src=m.image;img.onclick=()=>showImage(m.image);
            img.onload=()=>{if(atEnd&&!query&&!jumpID)bottom()};box.append(img);
        }
        if(m.text){const text=el('div','chText',m.text);text.dir='auto';box.append(text)}
        const meta=el('small','chMeta',(m.edited?'ویرایش شد  ':'')+(m.time||'')+(own?(m.local?' ◷':m.seen?' ✓✓':' ✓'):''));
        box.append(meta);
        if(m.local){
            if(m.failed)box.append(btn('ارسال نشد • تلاش دوباره',()=>send(m)),btn('حذف',()=>{pending.delete(m.id);if(m.image)URL.revokeObjectURL(m.image);render()}));
            return box;
        }
        let start,hold,handled=false;
        box.oncontextmenu=e=>{e.preventDefault();menu(m)};
        box.onpointerdown=e=>{
            if(e.target.closest('button'))return;
            start=[e.clientX,e.clientY];handled=false;
            hold=setTimeout(()=>{handled=true;menu(m)},510);
        };
        box.onpointermove=e=>{
            if(!start)return;
            const x=e.clientX-start[0],y=Math.abs(e.clientY-start[1]);
            if(Math.abs(x)+y>9)clearTimeout(hold);
            if(y>26)start=null;
            else if(x>0)box.style.transform='translateX('+Math.min(56,x*.62)+'px)';
        };
        box.onpointerup=e=>{
            clearTimeout(hold);box.style.transform='';
            if(start&&!handled&&e.clientX-start[0]>64){switchMode('reply',m);handled=true}
            start=null;
        };
        box.onpointercancel=()=>{clearTimeout(hold);start=null;box.style.transform=''};
        box.addEventListener('click',e=>{
            if(handled){handled=false;e.preventDefault();e.stopPropagation();return}
            if(!e.target.closest('button,img')&&!window.getSelection().toString())menu(m);
        },true);
        return box;
    }
    function render(force=false){
        const near=atEnd,top=chat.getBoundingClientRect().top;
        const anchor=[...chat.children].find(n=>n.dataset.id&&n.getBoundingClientRect().bottom>=top);
        const y=anchor?.getBoundingClientRect().top;
        const old=new Map([...chat.children].map(n=>[n.dataset.id,n]));
        const nodes=[];let day='',sender='';
        if(more&&limit<2000)nodes.push(btn('پیام‌های قبلی',()=>{limit+=40;sync()}));
        for(const m of [...messages,...pending.values()]){
            if(day!==m.date){day=m.date;nodes.push(el('small','chDate',day));sender=''}
            const key=JSON.stringify(m),before=old.get(m.id);
            const n=before?.key===key?before:bubble(m);
            n.key=key;n.classList.toggle('group',sender===m.sender);sender=m.sender;
            nodes.push(n);
        }
        if(!nodes.length)nodes.push(el('p','msgEmpty',query?'پیامی پیدا نشد':'اولین پیام را بنویسید'));
        // Preserve existing images, text selection and scroll anchors on read receipts.
        let cursor=chat.firstChild;
        for(const n of nodes){
            if(cursor===n){cursor=cursor.nextSibling;continue}
            if(cursor && !cursor.dataset?.id && !n.dataset.id && cursor.outerHTML===n.outerHTML){
                cursor=cursor.nextSibling;continue;
            }
            chat.insertBefore(n,cursor);
        }
        while(cursor){const next=cursor.nextSibling;cursor.remove();cursor=next}
        if(jumpID)go(jumpID);
        else if(force||near||initial)bottom();
        else if(anchor){
            const next=nodes.find(n=>n.dataset.id===anchor.dataset.id) || nodes.find(n=>n.dataset.id);
            if(next)chat.scrollTop+=next.getBoundingClientRect().top-y;
        }
        initial=false;
    }
    function upload(m,data){
        return new Promise((resolve,reject)=>{
            const fd=new FormData();
            for(const [k,v] of Object.entries(data))fd.set(k,v);
            fd.set('op','send');fd.set('csrf',form.elements.csrf.value);
            const xhr=new XMLHttpRequest();
            xhr.open('POST',endpoint);xhr.responseType='json';xhr.timeout=90000;
            xhr.upload.onprogress=e=>{
                const n=chat.querySelector('[data-id="'+m.id+'"] .chMeta');
                if(n&&e.lengthComputable)n.textContent=Math.floor(100*e.loaded/e.total)+'%';
            };
            xhr.onerror=xhr.ontimeout=()=>reject(Error('ارسال ناموفق بود'));
            xhr.onload=()=>xhr.response?.ok?resolve():reject(Error(xhr.response?.error||'ارسال تصویر ناموفق بود'));
            xhr.send(fd);
        });
    }
    async function send(m){
        if(m.sending)return;
        m.failed=false;m.sending=true;pending.set(m.id,m);render(true);
        try{
            const data={id:m.id,text:m.text,reply_to:m.reply_to?.id||''};
            if(m.file)data.image=m.file;
            if(m.file)await upload(m,data);else await post('send',data);rev='';sync();
        }catch(e){m.failed=true;status(e.message)}
        finally{m.sending=false;render()}
    }
    async function submit(file,text){
        if(!text&&!file)return;
        if(mode==='edit'){
            const editing=target;
            try{await post('edit',{id:editing.id,text});if(target===editing&&ta.value.trim()===text)switchMode();sync()}catch(e){sheet(e.message)}
            return;
        }
        const id=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');
        const reply_to=target?{id:target.id,text:target.text||'تصویر'}:null;
        ta.value='';switchMode();query=search.value='';search.hidden=true;
        send({id,text,file,image:file?URL.createObjectURL(file):'',local:true,sender:role,date:'در حال ارسال',reply_to});
    }
    let stream=null,streamFailed=false;
    function openStream(){
        if(stream||streamFailed||!window.EventSource)return;
        stream=new EventSource(endpoint+'&events=1');
        stream.onmessage=()=>sync();
        stream.onerror=()=>{
            stream?.close();stream=null;streamFailed=true;sync();
        };
    }
    async function sync(){
        clearTimeout(timer);
        if(document.hidden){stream?.close();stream=null;return}
        if(busy){again=true;return}
        busy=true;
        const previous=query,oldRev=rev;
        try{
            const body=query?new URLSearchParams({op:'search',csrf:form.elements.csrf.value,q:query}):null;
            const r=await request({rev,limit},body);
            if(previous!==query||oldRev!==rev){again=true;return}
            errors=0;
            if(r.stream)openStream();
            if(r.rev){
                rev=r.rev;
                if(admin){tickets=r.list;inbox()}
                if(chat){
                    const last=messages.at(-1)?.id;
                    for(const m of r.messages){
                        const sent=pending.get(m.id);
                        if(sent?.image)URL.revokeObjectURL(sent.image);
                        pending.delete(m.id);
                    }
                    const changed=initial||more!==r.more||JSON.stringify(messages)!==JSON.stringify(r.messages);
                    messages=r.messages;more=r.more;
                    if(!atEnd&&last&&last!==messages.at(-1)?.id&&!query){
                        const unseen=messages.filter(m=>m.sender!==role&&!m.read);
                        jump.textContent=unseen.length?unseen.length.toLocaleString('fa-IR')+' پیام جدید ↓':'↓';jump.hidden=false;
                    }
                    if(changed)render();
                }
            }
            status(r.typing?'در حال نوشتن…':'متصل');
            seen();
        }catch(e){errors++;status('اتصال قطع شد • تلاش مجدد')}
        finally{
            busy=false;
            timer=setTimeout(sync,again?0:errors?Math.min(20000,2000*errors):stream?5500:chat?2000:4500);
            again=false;
        }
    }
    document.addEventListener('visibilitychange',sync);
    window.addEventListener('pageshow',e=>{if(e.persisted)sync()});
    window.addEventListener('online',sync);
    window.addEventListener('offline',()=>status('بدون اینترنت'));
    if(chat){
        const header=root.querySelector('.msgHeader'),footer=form.parentElement;
        const icons={send:'M21 3 3 10l7 3 3 8 8-18ZM10 13 21 3',attach:'M20 11 11 20a6 6 0 0 1-8-8l9-9a4 4 0 0 1 6 6l-9 9a2 2 0 0 1-3-3l9-9',search:'M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0ZM16 16l6 6',ok:'M4 13l5 5L21 5',bolt:'M14 2 4 14h7l-1 8 10-12h-7z'};
        function icon(button,id,label){
            button.setAttribute('aria-label',label);
            button.innerHTML='<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="'+icons[id]+'"/></svg>';
        }
        drawIcon=icon;
        icon(form.querySelector('[type=submit]'),'send','ارسال');
        icon(form.querySelector('.msgIconBtn--attach'),'attach','پیوست');
        jump.classList.add('chJump');jump.hidden=true;
        footer.prepend(jump);bar.hidden=true;form.prepend(bar);
        header.append(btn('جستجو',()=>{search.hidden=!search.hidden;if(search.hidden){search.value=query='';sync()}else search.focus()}));
        icon(header.lastElementChild,'search','جستجو');
        chat.before(search);
        let debounce;
        search.oninput=()=>{clearTimeout(debounce);debounce=setTimeout(()=>{query=search.value.trim();limit=40;atEnd=true;sync()},260)};
        chat.onscroll=()=>{
            atEnd=chat.scrollHeight-chat.scrollTop-chat.clientHeight<45;
            jump.hidden=atEnd;
            if(atEnd){jump.textContent='↓';seen()}
        };
        SupportUI.bindTextareaGrow(ta);
        SupportUI.bindImageAttach(form,admin?'supportImage':'userImage',admin?'attachBtnAdmin':'attachBtn');
        form.sendChatImage=(file,caption)=>submit(file,caption);
        form.onsubmit=e=>{e.preventDefault();if(!document.body.classList.contains('supportMediaOpen'))submit(null,ta.value.trim())};
        form.querySelector('[type=submit]').onpointerdown=e=>e.preventDefault();
        ta.onkeydown=e=>{
            if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing&&matchMedia('(pointer:fine)').matches){e.preventDefault();form.requestSubmit()}
        };
        ta.oninput=()=>{
            if(mode!=='edit')storage.set(draft,ta.value);
            if(ta.value&&document.activeElement===ta&&Date.now()-lastType>3000){
                lastType=Date.now();post('typing').catch(()=>{});
            }
            if(atEnd)requestAnimationFrame(bottom);
        };
        ta.value=storage.get(draft);ta.dispatchEvent(new Event('input'));
        if(admin){
            const quick=['لطفا تصویر رسید پرداخت را ارسال کنید.','لطفا نام اشتراک خود را ارسال کنید.','پرداخت شما بررسی و تایید شد.','تمدید شما در حالت رزرو قرار گرفته است.','لطفا از صفحه خطای اتصال تصویر ارسال کنید.','لطفا برنامه خود را به‌روزرسانی کنید.'];
            const shortcut=btn('⚡',()=>sheet('پاسخ آماده',...quick.map(t=>btn(t,()=>{
                dialog.close();ta.value+=t;ta.focus();ta.dispatchEvent(new Event('input'));
            })),btn('بستن گفتگو',async()=>{try{await post('close');dialog.close();sync()}catch(e){sheet(e.message)}})));
            icon(shortcut,'bolt','پاسخ آماده');shortcut.title='پاسخ‌های آماده و بستن گفتگو';ta.before(shortcut);
            const info=header.querySelector('.msgHeaderInfo');
            info.onclick=async()=>{
                sheet(user,el('p','','دریافت اطلاعات…'));
                try{
                    const {lines}=await request({context:1});
                    if(dialog.open)sheet(user,el('small','','اطلاعات اشتراک از آخرین بررسی ذخیره‌شده'),...lines.map(t=>el('p','chDetail',t)),
                        btn('مشاهده اشتراک‌ها',()=>{dialog.close();window.openUserSubscriptions()}));
                }catch(e){sheet('دریافت اطلاعات ناموفق بود')}
            };
        }
        let frame;
        function layout(){
            cancelAnimationFrame(frame);
            frame=requestAnimationFrame(()=>{
                const v=window.visualViewport;
                const container=root.closest('.content-support')||root;
                if(v&&innerWidth<=900&&v.scale===1){
                    container.style.setProperty('--chatHeight',v.height+'px');
                    container.style.setProperty('--chatTop',v.offsetTop+'px');
                    container.classList.add('chFixed');
                }else container.classList.remove('chFixed');
                if(atEnd)bottom();
            });
        }
        window.visualViewport?.addEventListener('resize',layout);
        window.visualViewport?.addEventListener('scroll',layout);
        window.addEventListener('resize',layout);layout();
    }
    sync();
}
