import os, time, json, tempfile, pathlib, asyncio, functools
R=pathlib.Path('/run/pnv-bale-manager'); H={'pid':os.getpid(),'started':int(time.time()),'busy':0}; LAST_TEST=''
def write(name,data):
    try:
        fd,p=tempfile.mkstemp(dir=R,prefix='.health-')
        try:
            with os.fdopen(fd,'w') as f: json.dump(data,f)
            os.replace(p,R/name)
        finally:
            if os.path.exists(p): os.unlink(p)
    except OSError: pass
def update(**kw):
    H.update(kw); write('listener.json',H)
def busy(fn):
    @functools.wraps(fn)
    async def wrapped(*a,**kw):
        update(busy=H['busy']+1)
        try: return await fn(*a,**kw)
        finally: update(busy=max(0,H['busy']-1))
    return wrapped
async def test(client,cache,bot,ingest,secret,resolve,post):
    global LAST_TEST
    try: q=json.loads((R/'request.json').read_text())
    except (OSError,ValueError): return
    ident=q.get('id'); action=q.get('action')
    if not ident or ident==LAST_TEST or time.time()-q.get('at',0)>90: return
    try:
        if json.loads((R/'result.json').read_text()).get('id')==ident: return
    except (OSError,ValueError): pass
    LAST_TEST=ident; result={'id':ident,'at':int(time.time()),'action':action}
    if action in ('test_forward','test_all'):
        try:
            chat,typ=await asyncio.wait_for(resolve(client,cache,bot),12)
            await asyncio.wait_for(client.send_message(chat_id=chat,text='PNV HEALTHCHECK',chat_type=typ),15)
            result['forward']='accepted_by_client'
        except Exception as e: result['forward']='failed_'+type(e).__name__
    if action in ('test_ingest','test_all'):
        try:
            r=await asyncio.wait_for(post(ingest,secret,'PNV HEALTHCHECK',source='diagnostic'),20)
            result['ingest_http']=r.get('_http'); result['ingest']='safe_ignored' if r.get('_http')==200 and r.get('ignored') is True and not r.get('paid') else 'unexpected_response'
        except Exception as e: result['ingest']='failed_'+type(e).__name__
    write('result.json',result)
