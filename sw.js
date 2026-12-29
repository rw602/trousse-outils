// Trousse à outils : fonctionnement hors connexion
const V='trousse-v35';
const SHELL=['./','./index.html','./manifest.webmanifest','./jsQR.js','./qrcode.js','./fonts/plus-jakarta-sans-latin-400-normal.woff2','./fonts/plus-jakarta-sans-latin-600-normal.woff2','./fonts/plus-jakarta-sans-latin-700-normal.woff2','./fonts/eb-garamond-latin-400-normal.woff2','./fonts/eb-garamond-latin-600-normal.woff2','./fonts/eb-garamond-latin-400-italic.woff2','./icon-180.png','./icon-192.png','./icon-512.png','./icon-maskable-512.png'];
self.addEventListener('install',e=>{e.waitUntil(caches.open(V).then(c=>c.addAll(SHELL)).then(()=>self.skipWaiting()))});
self.addEventListener('activate',e=>{e.waitUntil(caches.keys().then(ks=>Promise.all(ks.filter(k=>k!==V).map(k=>caches.delete(k)))).then(()=>self.clients.claim()))});
self.addEventListener('fetch',e=>{
  const r=e.request;if(r.method!=='GET')return;
  const u=new URL(r.url);
  if(u.pathname.endsWith('sync.php')||u.search)return; // synchronisation : toujours le réseau, jamais le cache
  if(r.mode==='navigate'){ // page : la version en ligne d'abord (mises à jour), sinon la copie
    const root=new URL('./',self.registration.scope).pathname;if(u.pathname!==root&&u.pathname!==root+'index.html')return; // autres apps du site (ex. points/)
    e.respondWith(fetch(r).then(res=>{const c=res.clone();caches.open(V).then(x=>x.put('./index.html',c));return res}).catch(()=>caches.match('./index.html')));return}
  if(u.origin===location.origin||/fonts\.(googleapis|gstatic)\.com$/.test(u.hostname)){
    e.respondWith(caches.match(r).then(hit=>{const net=fetch(r).then(res=>{if(res.ok||res.type==='opaque'){const c=res.clone();caches.open(V).then(x=>x.put(r,c))}return res}).catch(()=>hit);return hit||net}))}
});
