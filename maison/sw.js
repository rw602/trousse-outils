const V='maison-v1',SHELL=['./','./index.html','./manifest.webmanifest','./qrcode.js','./icon-192.png','./fonts/plus-jakarta-sans-latin-400-normal.woff2','./fonts/plus-jakarta-sans-latin-600-normal.woff2','./fonts/plus-jakarta-sans-latin-700-normal.woff2'];
const ROOT=new URL('./',self.location).pathname;
self.addEventListener('install',e=>e.waitUntil(caches.open(V).then(c=>c.addAll(SHELL.map(u=>new Request(u,{cache:'reload'})))).then(()=>self.skipWaiting())));
self.addEventListener('activate',e=>e.waitUntil(caches.keys().then(k=>Promise.all(k.filter(x=>x.startsWith('maison-')&&x!==V).map(x=>caches.delete(x)))).then(()=>self.clients.claim())));
self.addEventListener('fetch',e=>{const u=new URL(e.request.url);
  if(e.request.method!=='GET'||u.origin!==location.origin||!u.pathname.startsWith(ROOT)||u.search||u.pathname.endsWith('.php'))return;
  if(e.request.mode==='navigate'){e.respondWith(fetch(e.request).then(r=>{if(r.ok){const c=r.clone();caches.open(V).then(x=>x.put('./index.html',c))}return r}).catch(()=>caches.open(V).then(c=>c.match('./index.html'))));return}
  e.respondWith(caches.open(V).then(c=>c.match(e.request).then(m=>{const n=fetch(e.request).then(r=>{if(r.ok)c.put(e.request,r.clone());return r});if(m){n.catch(()=>{});return m}return n})))});
// notification : le signal reçu est vide, le détail est lu puis déchiffré ici
const idb=()=>new Promise((ok,ko)=>{const r=indexedDB.open('maison',1);r.onupgradeneeded=()=>r.result.createObjectStore('k');r.onsuccess=()=>ok(r.result);r.onerror=()=>ko(r.error)});
const get=k=>idb().then(d=>new Promise((ok,ko)=>{const q=d.transaction('k').objectStore('k').get(k);q.onsuccess=()=>{d.close();ok(q.result)};q.onerror=()=>{d.close();ko(q.error)}}));
const txt=t=>t.k==='lave'?['Lessive terminée : '+t.n.toLowerCase(),'Linge à mettre au séchage.']:['Sèche-linge terminé','Linge à récupérer.'];
async function due(){const h=await get('home');if(!h)return[];const r=await fetch('api.php?id='+h.id,{cache:'no-store'}),j=await r.json();if(!j.c)return[];
  const b=Uint8Array.from(atob(j.c),c=>c.charCodeAt(0)),p=await crypto.subtle.decrypt({name:'AES-GCM',iv:b.slice(0,12)},h.key,b.slice(12)),it=JSON.parse(new TextDecoder().decode(p)),n=Date.now();
  return Object.entries(it).filter(([,t])=>t.g==='m'&&t.e<=n+90000&&t.e>n-1200000).map(([id,t])=>[id,t]).sort((a,b)=>b[1].e-a[1].e).filter(([,t],i)=>!t.x||!i)}
self.addEventListener('push',e=>e.waitUntil((async()=>{let L=[];try{L=await due()}catch(_){}
  const o={icon:'icon-192.png',badge:'badge.png',lang:'fr',data:'#linge',vibrate:[200,100,200]};
  if(!L.length)return self.registration.showNotification('Maison',{...o,tag:'maison',body:'Notifications actives sur cet appareil.'});
  for(const[id,t]of L){const[a,b]=txt(t);await self.registration.showNotification(a,{...o,body:b,tag:id})}})()));
self.addEventListener('notificationclick',e=>{e.notification.close();const u=new URL('./'+(e.notification.data||''),self.location).href;
  e.waitUntil(self.clients.matchAll({type:'window'}).then(L=>{const c=L.find(x=>x.url.startsWith(new URL('./',self.location).href));if(c)return c.focus().then(()=>c.navigate(u)).catch(()=>{});return self.clients.openWindow(u)}))});
