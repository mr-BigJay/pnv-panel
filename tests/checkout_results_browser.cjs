const {chromium} = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');

(async()=>{
    const browser = await chromium.launch({executablePath:process.env.CHROMIUM_PATH});
    try {
        const page = await browser.newPage({viewport:{width:320,height:560}});
        const fragment = fs.readFileSync('dashboard.php','utf8').split('<style>\n#checkoutResult').pop()
            .split('</body>')[0].replace(/<\?=.*?\?>/g,'demo');
        let offline = true;
        const events = [];
        await page.route('**/*',route=>{
            const path = new URL(route.request().url()).pathname.slice(1);
            if (path.endsWith('.js')) return route.fulfill({path});
            if (path==='checkout-results.php') return route.fulfill({json:['reserved','purchase'].map(kind=>({
                kind,id:kind,plan:'50GB',code:1001,date:'1405/10/05'
            }))});
            if (path==='checkout-receipt.php'){
                if (offline) return route.abort();
                const data = Object.fromEntries(new URLSearchParams(route.request().postData()));
                events.push(data.id+' '+data.event);
                return route.fulfill({status:204});
            }
            return route.fulfill({contentType:'text/html; charset=utf-8',body:'<style>\n#checkoutResult'+fragment});
        });
        await page.goto('https://demo.test/dashboard.php');
        await page.waitForSelector('dialog[open]',{timeout:3000});
        assert.match(await page.innerText('strong'),/رزرو/);
        await page.waitForFunction(()=>localStorage.length===1,null,{timeout:3500});
        offline=false;
        await page.evaluate(()=>window.dispatchEvent(new Event('online')));
        await page.waitForFunction(()=>localStorage.length===0,null,{timeout:2000});
        await page.click('[data-ack]');
        await page.waitForFunction(()=>document.querySelector('strong').innerText.includes('خرید'));
        await page.waitForTimeout(1700);
        await page.click('a');
        await page.waitForURL('**/subscriptions.php');
        assert.deepEqual(events,['reserved displayed','reserved returned','purchase displayed']);
        console.log('Dashboard offline retry, queue, acknowledgment and subscription navigation OK');
    } finally { await browser.close(); }
})();
