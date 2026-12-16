// Check only the built-in editorial game, inside the normal sandbox.
const {chromium} = require(process.argv[2] || 'playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
(async () => {
  const browser = await chromium.launch({executablePath:process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe'});
  try {
    const page = await browser.newPage({viewport:{width:390,height:844},reducedMotion:'reduce'});
    const errors = [];
    page.on('pageerror',e=>errors.push(e.message));
    await page.goto('http://localhost:8000/content/sample-symmetry/');
    await page.click('#start-player');
    const iframe = page.locator('#learning-frame');
    assert.equal(await iframe.getAttribute('sandbox'),'allow-scripts');
    const game = page.frameLocator('#learning-frame');
    await game.locator('#next').waitFor({timeout:10000});
    const frameBox = await iframe.boundingBox();
    const nav = await page.locator('.mobile-nav').boundingBox();
    assert(frameBox.y + frameBox.height <= nav.y);
    fs.mkdirSync('test-results',{recursive:true});
    for (const width of [390,320,1280]) {
      await page.setViewportSize({width,height:900});
      for (const difficulty of [0,1,2]) {
        await game.locator('#level').selectOption(String(difficulty));
        const report = await game.locator('#board').evaluate((board,difficulty)=>{
          const click = id => document.getElementById(id).click();
          const patterns = new Set(), axes = new Set();
          const cols = 6 + difficulty*2, rows = cols - 2;
          const cells = () => Array.from(board.children);
          const signature = () => cells().map(c=>Number(c.classList.contains('fixed'))).join('');
          for (let n=0;n<12;n++) {
            click('next');
            const vertical = board.classList.contains('vertical');
            axes.add(vertical);
            const key = board.className + signature();
            patterns.add(key);
            click('check');
            if (!document.querySelector('#feedback').textContent.includes('نگاه کن')) throw Error('Empty answer accepted');
            click('hint');
            if (board.querySelectorAll('.hint').length!==2) throw Error('Hint pair missing');
            board.querySelector('.hint:enabled').click();
            click('clear');
            if (board.querySelector('.on') || key!==board.className+signature()) throw Error('Reset failed');
            const grid = cells();
            if (grid.length!==rows*cols) throw Error('Wrong dimensions');
            grid.forEach((cell,i)=>{
              if (!cell.classList.contains('fixed')) return;
              const target = vertical ? i+cols-1-2*(i%cols) : i+(rows-1-2*Math.floor(i/cols))*cols;
              grid[target].click();
            });
            click('check');
            if (!document.body.classList.contains('solved')) throw Error('Correct answer rejected');
            board.querySelector('.cell:enabled:not(.on)').click();
            click('hint');
            if (!board.querySelector('.hint.on')) throw Error('Extra mark missed');
          }
          click('next');
          return {patterns:patterns.size,axes:axes.size,overflow:document.documentElement.scrollWidth-innerWidth,
                  scroll:document.documentElement.scrollHeight-innerHeight};
        },difficulty);
        console.log({width,difficulty,...report});
        assert.equal(report.patterns,12);
        assert.equal(report.axes,difficulty?2:1);
        assert(report.overflow<=0);
        if(width===390 && difficulty===1 || width===1280 && difficulty===2)
          await iframe.screenshot({path:'test-results/symmetry-'+width+'.png'});
      }
    }
    assert.deepEqual(errors,[]);
  } finally { await browser.close(); }
})();
