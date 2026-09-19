import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright';

const base=process.env.PAGE_TOUR_BASE_URL, output=process.env.PAGE_TOUR_OUTPUT;
if(base!=='http://127.0.0.1:8368' || process.env.PAGE_TOUR_ISOLATED!=='true' || !output) throw new Error('Use the isolated fictional report fixture.');
await mkdir(output,{recursive:true});
const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
const errors=[], failures=[], external=[], results=[];
const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
const fixtureDay=process.env.REPORT_FIXTURE_DATE || today;
async function submit(page,button){await Promise.all([page.waitForNavigation({waitUntil:'networkidle'}),button.click()]);}
try {
    for(const role of ['faculty','dean','guidance','admin']) {
        const context=await browser.newContext({viewport:{width:1440,height:1000},reducedMotion:'reduce',acceptDownloads:true});
        await context.route('**/*',route=>{
            const url=new URL(route.request().url());
            if(['http:','https:'].includes(url.protocol)&&url.origin!==base){external.push(url.href);return route.abort();}
            return route.continue();
        });
        const page=await context.newPage();
        page.on('pageerror',error=>errors.push(error.message));
        page.on('response',response=>{if(response.status()>=400)failures.push([response.status(),response.url()]);});
        await page.goto(base+'/login');
        await page.locator('[name=email]').fill(role+'@consulta.ai');
        await page.locator('[name=password]').fill('password123');
        await Promise.all([page.waitForURL('**/dashboard'),page.getByRole('button',{name:'Sign in',exact:true}).click()]);
        const prefix=role==='guidance'?'guidance-sao':role;
        await page.goto(base+'/'+prefix+'/reports');
        assert.deepEqual(await page.locator('.metric-number').allTextContents(),role==='guidance'?['0','0','0','1']:['2','2','0',role==='faculty'||role==='admin'?'2':'1']);
        assert.ok(await page.locator('.report-chart-column').count()>0);
        await page.locator('[name=from]').fill(fixtureDay);
        await page.locator('[name=to]').fill(fixtureDay);
        await submit(page,page.getByRole('button',{name:'Apply dates',exact:true}));
        const counts=(await page.locator('.metric-number').allTextContents()).map(Number);
        assert.equal(counts[0],role==='guidance'?0:1);
        assert.equal(await page.locator('.report-chart-column').count(),1);
        assert.equal(await page.getByRole('heading',{name:'Recent cases in this period',exact:true}).count(),role==='admin'?0:1);
        if(role==='admin'||role==='guidance') {
            assert.ok(!(await page.locator('main').innerText()).includes('Project scope consultation'));
            assert.ok(!(await page.locator('main').innerText()).includes('Alex Sample'));
        }
        await page.locator('summary').filter({hasText:'Daily totals'}).click();
        const daily=(await page.locator('.report-daily-table tbody tr').first().locator('td').allTextContents());
        assert.deepEqual(daily,[fixtureDay,String(counts[0]),String(counts[3])]);
        const [download]=await Promise.all([page.waitForEvent('download'),page.getByRole('link',{name:'Download Excel',exact:true}).click()]);
        assert.ok(download.suggestedFilename().endsWith('.xlsx'));
        assert.ok(download.suggestedFilename().includes(fixtureDay));
        await download.saveAs(path.join(output,role+'-report.xlsx'));
        await page.screenshot({path:path.join(output,role+'-report-desktop.png'),fullPage:true,animations:'disabled'});
        await page.setViewportSize({width:390,height:844});
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
        await page.screenshot({path:path.join(output,role+'-report-mobile.png'),fullPage:true,animations:'disabled'});
        if(role==='admin') {
            await page.locator('[name=from]').fill('2000-01-01');
            await page.locator('[name=to]').fill('2000-01-02');
            await submit(page,page.getByRole('button',{name:'Apply dates',exact:true}));
            assert.deepEqual(await page.locator('.metric-number').allTextContents(),['0','0','0','0']);
            const [empty]=await Promise.all([page.waitForEvent('download'),page.getByRole('link',{name:'Download Excel',exact:true}).click()]);
            await empty.saveAs(path.join(output,'empty-report.xlsx'));
            await page.getByRole('link',{name:'This month',exact:true}).click();
            assert.equal(await page.locator('[name=to]').inputValue(),today);
            await page.goto(base+'/admin/audit-logs?action=report.exported');
            assert.equal(await page.locator('tbody tr').count(),5);
            assert.ok(!(await page.locator('tbody').innerText()).includes('Project scope consultation'));
        }
        results.push({role,from:fixtureDay,to:fixtureDay,counts,download:role+'-report.xlsx',dailyTotalsMatch:true,mobile:true});
        await context.close();
    }
    assert.deepEqual(errors,[]);assert.deepEqual(failures,[]);assert.deepEqual(external,[]);
    const result={roles:results,emptyReport:true,resetDates:true,exportsAudited:true,errors,failures,external};
    await writeFile(path.join(output,'report-results.json'),JSON.stringify(result,null,2));
    console.log(JSON.stringify(result));
}finally{await browser.close();}
