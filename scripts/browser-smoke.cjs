/* Run with: node scripts/browser-smoke.cjs <path-to-playwright-module>
   Uses an existing Chrome/Edge install. No browser or account data is uploaded. */
const { chromium } = require(process.argv[2] || 'playwright');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
(async () => {
  fs.mkdirSync('test-results', {recursive:true});
  const browser = await chromium.launch({headless:true,executablePath:process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'});
  const context = await browser.newContext({viewport:{width:1440,height:1100},reducedMotion:'reduce'});
  const page = await context.newPage();
  const errors=[];
  page.on('pageerror',e=>errors.push(e.message));
  const base=process.env.TEST_BASE_URL || 'http://localhost:8000';
  try {
    await page.goto(base,{waitUntil:'networkidle'});
    await page.locator('#tour .secondary').click();
    await page.evaluate(()=>document.fonts.ready);
    assert(await page.evaluate(()=>document.fonts.check('16px Vazirmatn')),'Persian font failed to load');
    assert.equal(await page.locator('.grade-card').count(),12);
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'desktop horizontal overflow');
    await page.screenshot({path:'test-results/home-desktop.png',fullPage:true});
    await page.locator('#theme-toggle').click();
    assert.equal(await page.locator('html').getAttribute('data-theme'),'light');
    await page.screenshot({path:'test-results/home-dark.png',fullPage:true});
    await page.locator('#theme-toggle').click();
    await page.setViewportSize({width:390,height:844});
    await page.screenshot({path:'test-results/home-mobile.png',fullPage:true});
    const mobileFits=await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth);
    if(!mobileFits)console.log(await page.evaluate(()=>({width:innerWidth,root:document.documentElement.scrollWidth,bad:[...document.querySelectorAll('body *')].map(e=>({tag:e.tagName,c:e.className,left:e.getBoundingClientRect().left,right:e.getBoundingClientRect().right})).filter(e=>e.right>innerWidth+1||e.left< -1).slice(0,15)})));
    assert(mobileFits,'mobile horizontal overflow');
    assert(await page.locator('.mobile-nav').isVisible());
    await page.goto(base+'/library/');
    await page.screenshot({path:'test-results/library-mobile.png',fullPage:true});
    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'catalog horizontal overflow');
    await page.goto(base+'/content/sample-symmetry/');
    await page.locator('#start-player').click();
    const game=page.frameLocator('#learning-frame');
    await game.locator('#check').waitFor();
    await game.locator('#check').click();
    assert((await game.locator('#feedback').textContent()).includes('نگاه کن'));
    const frame=page.frames().find(f=>f.url().includes('/run/'));
    const isolation=await frame.evaluate(()=>{
      let parentBlocked=false,cookiesBlocked=false;
      try { void parent.document.body; } catch {parentBlocked=true;}
      try { void document.cookie; } catch {cookiesBlocked=true;}
      return {parentBlocked,cookiesBlocked};
    });
    assert(isolation.parentBlocked && isolation.cookiesBlocked,'sandbox parent/cookie isolation failed');
    assert.equal(await page.locator('#learning-frame').getAttribute('sandbox'),'allow-scripts');
    await page.screenshot({path:'test-results/game-mobile.png',fullPage:true});
    await page.setViewportSize({width:1440,height:1100});
    await page.goto(base+'/register/');
    const username='browser-check-'+Date.now();
    await page.locator('#id_username').fill(username);
    await page.locator('#id_first_name').fill('Sara');
    await page.locator('#id_last_name').fill('Test');
    await page.locator('#id_email').fill(username+'@example.org');
    await page.locator('#id_role').selectOption('teacher');
    assert(await page.locator('#id_grade').isHidden());
    await page.locator('#id_role').selectOption('student');
    await page.locator('#id_grade').selectOption('2');
    await page.locator('#id_password1').fill('Browser-Test-Strong-947!');
    await page.locator('#id_password2').fill('Browser-Test-Strong-947!');
    await page.getByRole('button',{name:'ساخت حساب رایگان'}).click();
    await page.waitForURL('**/dashboard/');
    assert.equal(await page.locator('.calendar-day').count(),35);
    assert((await page.locator('.date-orb').textContent()).includes('۱۴'));
    assert.equal(await page.locator('.coverage label').count(),12);
    await page.locator('.award summary').click();
    assert(await page.locator('.award-faces>div+div').isVisible());
    await page.screenshot({path:'test-results/dashboard-desktop.png',fullPage:true});
    await page.goto(base+'/content/sample-symmetry/');
    const activityStarted=page.waitForResponse(r=>r.url().includes('/activity/start/')&&r.status()===200);
    await page.locator('#start-player').click();
    await page.frameLocator('#learning-frame').locator('#check').waitFor();
    await activityStarted;
    await page.goto(base+'/profile/');
    await page.getByText('حذف حساب و داده‌های فعالیت').click();
    await page.locator('input[name=password]').fill('Browser-Test-Strong-947!');
    await page.getByRole('button',{name:'حذف دائمی حساب'}).click();
    await page.waitForURL(base+'/');
    assert.equal(errors.length,0,'Browser JavaScript errors: '+errors.join('; '));
    const result={passed:true,checks:['desktop/mobile layout','12 grades','local Persian font','dark mode','game execution','opaque sandbox parent/cookie isolation','student signup','dashboard calendar','activity start','account and activity deletion'],screenshots:fs.readdirSync('test-results').filter(f=>f.endsWith('.png'))};
    fs.writeFileSync('test-results/browser-result.json',JSON.stringify(result,null,2));
    console.log(JSON.stringify(result));
  } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
