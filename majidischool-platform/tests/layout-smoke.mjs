import { spawn } from 'node:child_process';

const chrome = process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const port = 9333;
const profile = `${process.cwd()}\\storage\\cache\\layout-chrome-${process.pid}`;
const browser = spawn(chrome, [
  '--headless=new', '--no-first-run', '--disable-extensions', '--disable-gpu',
  `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, 'about:blank',
], { stdio: 'ignore' });

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
let targets;
for (let i = 0; i < 30; i++) {
  try {
    targets = await fetch(`http://127.0.0.1:${port}/json/list`).then((response) => response.json());
    if (targets?.[0]?.webSocketDebuggerUrl) break;
  } catch {}
  await sleep(100);
}
if (!targets?.[0]?.webSocketDebuggerUrl) throw new Error('Chrome DevTools endpoint did not start.');

const socket = new WebSocket(targets[0].webSocketDebuggerUrl);
await new Promise((resolve, reject) => {
  socket.addEventListener('open', resolve, { once: true });
  socket.addEventListener('error', reject, { once: true });
});
let id = 0;
const pending = new Map();
socket.addEventListener('message', (event) => {
  const message = JSON.parse(event.data);
  if (message.id && pending.has(message.id)) {
    const { resolve, reject } = pending.get(message.id);
    pending.delete(message.id);
    message.error ? reject(new Error(message.error.message)) : resolve(message.result);
  }
});
const command = (method, params = {}) => new Promise((resolve, reject) => {
  const commandId = ++id;
  pending.set(commandId, { resolve, reject });
  socket.send(JSON.stringify({ id: commandId, method, params }));
});

await command('Page.enable');
await command('Runtime.enable');
await command('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 1, mobile: false, screenWidth: 390, screenHeight: 844 });
await command('Page.navigate', { url: process.env.MAJIDI_TEST_URL || 'http://127.0.0.1:8787/' });
await sleep(900);
const metrics = await command('Runtime.evaluate', {
  returnByValue: true,
  expression: `(() => ({innerWidth, scrollWidth: document.documentElement.scrollWidth, offenders: [...document.querySelectorAll('*')].filter(e => { const r=e.getBoundingClientRect(); return r.left < -1 || r.right > innerWidth + 1 }).slice(0,20).map(e => ({tag:e.tagName, cls:e.className, left:Math.round(e.getBoundingClientRect().left), right:Math.round(e.getBoundingClientRect().right), width:Math.round(e.getBoundingClientRect().width)}))}))()`,
});
const data = metrics.result.value;
console.log(JSON.stringify(data, null, 2));
socket.close();
browser.kill();
await sleep(100);
process.exit(data.scrollWidth > data.innerWidth ? 1 : 0);

