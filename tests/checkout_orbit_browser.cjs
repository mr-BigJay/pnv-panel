// Run from the repository root with PHP, Playwright and Chromium installed.
const {chromium} = require('playwright');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const assert = require('node:assert/strict');

async function checkout(browser, mode, resume) {
    const page = await browser.newPage({viewport:{width:resume ? 320 : 390,height:844}});
    const errors = [];
    let offline = resume;
    const receipts = [];
    page.on('pageerror', e => errors.push(e.message));
    const item = {id:'a', status:'waiting', remaining:1350, amount:2498450, plan:'تست', link:'https://demo.test/sub/a'};
    let html = execFileSync('php', ['-r',
        'session_start(); $_SESSION["user"]="orbit_demo";session_write_close();require $argv[1];',
        mode+'.php'], {encoding:'utf8'});
    if (resume) {
        html = html.replace("</body>",'<script src="assets/js/checkout-pending.js"></script></body>');
        html = html.replace('id="step2">', 'id="step2"><div id="pendingCheckoutPanel" data-order="a"><div role="status"></div></div>');
    }
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.hostname !== 'localhost') return route.abort();
        const path = url.pathname.slice(1);
        if (path === 'dashboard.php') return route.fulfill({body:'dashboard'});
        if (path === 'checkout-receipt.php') {
            assert.equal(route.request().headers()['x-checkout-receipt'],'1');
            receipts.push(Object.fromEntries(new URLSearchParams(route.request().postData())));
            return route.fulfill({status:204});
        }
        if (path === mode+'.php') return route.fulfill({body:html, contentType:'text/html; charset=utf-8'});
        if (path === 'instant-pay-api.php' && offline) {
            offline=false;
            return route.abort();
        }
        if (path === 'instant-pay-api.php') return route.fulfill({json:{ok:true,item:{...item,status:'paid'}}});
        return fs.existsSync(path) && fs.statSync(path).isFile() ? route.fulfill({path}) : route.abort();
    });
    await page.goto('https://localhost/'+mode+'.php');
    if (resume) {
        const retry=page.locator('.payRecovery button');
        await retry.waitFor({timeout:2000});
        await retry.click();
    }
    if (!resume) {
        await page.evaluate(order => {
            showStep(2);
            renderPay(order);
            Object.defineProperty(navigator,'clipboard',{value:{writeText:async t=>window.copied=t}});
        }, item);
        await page.evaluate(()=>document.fonts.ready);
        const price = await page.locator('#instantAmount').boundingBox();
        const ring = await page.locator('.payOrbit').boundingBox();
        for (const [pos,size] of [['x','width'],['y','height']]) {
            assert(Math.abs(price[pos]+price[size]/2-ring[pos]-ring[size]/2)<1);
        }
        await page.click('#copyAmountBtn',{timeout:1500});
        assert.equal(await page.evaluate(()=>window.copied),'2498450');
        const label = page.locator('#copyAmountBtn span');
        assert.equal(await label.innerText(),'کپی شد');
        await page.waitForTimeout(1250);
        assert.equal(await label.innerText(),'کپی مبلغ');
        await page.evaluate(order=>renderPay({...order,status:'processing'}),item);
    }
    await page.locator('.orbitBusy').waitFor({timeout:2000});
    await page.waitForTimeout(1850);
    assert(!await page.locator('#step3').isVisible());
    if (!resume) {
        await page.waitForTimeout(1350);
        assert(!await page.locator('#step3').isVisible());
        await page.evaluate(order=>renderPay({...order,status:'paid',renew_outcome:'reserved'}),item);
    }
    await page.locator('#step3').waitFor({timeout:2500});
    assert(await page.locator('#step3 .resultSuccessBanner').isVisible());
    if (!resume && mode==='renew') assert.match(await page.locator('#resultSuccessTitle').innerText(),/رزرو/);
    assert.equal(receipts.length,0);
    const kind = mode==='buy'?'purchase':resume?'renewal':'reserved';
    await page.evaluate(()=>document.querySelector('.resultSuccessText').style.opacity='0');
    await page.waitForTimeout(1400);
    assert.deepEqual(receipts,[]);
    await page.evaluate(()=>document.querySelector('.resultSuccessText').style.opacity='1');
    await page.waitForTimeout(1800);
    assert.deepEqual(receipts,[{id:'a',kind,event:'displayed'}]);
    assert.equal(await page.locator('#step3 .resultSuccessBanner button').count(),0);
    await page.locator('#step3 a.orbitLink').evaluate(el=>el.addEventListener('click', e=>e.preventDefault()));
    await page.locator('#step3 a.orbitLink').click({timeout:2000});
    assert.equal(receipts.length,1);
    const returned=page.waitForRequest(req=>req.url().endsWith('/checkout-receipt.php'),{timeout:3000});
    await page.locator('.topBar .userBack').click({timeout:2000});
    assert.deepEqual(Object.fromEntries(new URLSearchParams((await returned).postData())),{id:'a',kind,event:'returned'});
    await page.waitForURL('**/dashboard.php',{timeout:3000});
    assert.deepEqual(errors,[]);
    console.log('PASS',mode,resume?'resume':'new');
}

(async()=>{
    const browser = await chromium.launch({executablePath:process.env.CHROMIUM_PATH});
    try {
        await Promise.all(['buy','renew'].flatMap(mode=>[true,false].map(resume=>checkout(browser,mode,resume))));
    } finally { await browser.close(); }
})();
