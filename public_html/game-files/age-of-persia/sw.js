
const prefix = 'age-of-persia:'+self.registration.scope+':'
const name = prefix+"32b5d04f402a9a01"
const urls = new Set(["assets/index-BTj4PJ0n.css","assets/index-BRPFDpQR.js","index.html","terrain.webp","manifest.webmanifest","icons/persia-192.png","icons/persia-512.png"].map(file=>new URL(file,self.registration.scope).href))
const index = new URL('index.html',self.registration.scope).href
self.addEventListener('install',event=>event.waitUntil(caches.open(name).then(cache=>cache.addAll([...urls]))))
self.addEventListener('activate',event=>event.waitUntil(caches.keys().then(keys=>Promise.all(
  keys.filter(key=>key.startsWith(prefix) && key!==name).map(key=>caches.delete(key))
)).then(()=>self.clients.claim())))
self.addEventListener('fetch',event=>{
  const {request} = event
  if (request.method!=='GET') return
  if (request.mode==='navigate' && (request.url===self.registration.scope || request.url===index)) {
    event.respondWith(fetch(request).catch(()=>caches.open(name).then(cache=>cache.match(index))))
  } else if (urls.has(request.url)) {
    event.respondWith(caches.open(name).then(async cache=>await cache.match(request) ?? fetch(request)))
  }
})
