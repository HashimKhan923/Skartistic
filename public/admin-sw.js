/* The push message is empty. The text comes from the dashboard, and only for the person this device belongs to. */
self.addEventListener('install',function(){self.skipWaiting()});
self.addEventListener('activate',function(e){e.waitUntil(self.clients.claim())});
function hex(s){return crypto.subtle.digest('SHA-256',new TextEncoder().encode(s)).then(function(b){return Array.from(new Uint8Array(b)).map(function(x){return x.toString(16).padStart(2,'0')}).join('')})}
self.addEventListener('push',function(e){
  e.waitUntil(self.registration.pushManager.getSubscription().then(function(s){return hex(s.endpoint)}).then(function(h){return fetch('/admin/notices/latest',{credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json','X-Device':h}})})
    .then(function(r){if(!r.ok)throw 0;return r.json()}).catch(function(){return{title:'SK Artistic dashboard',body:'Something needs your attention. Sign in to see it.',url:'/admin/notices'}})
    .then(function(d){return self.registration.showNotification(d.title,{body:d.body,icon:'/img/app-192.png',badge:'/img/app-badge.png',tag:'sk-admin',renotify:true,data:d.url})}));
});
self.addEventListener('notificationclick',function(e){
  e.notification.close();var url=new URL(e.notification.data||'/admin/notices',self.location.origin).href;
  e.waitUntil(self.clients.matchAll({type:'window'}).then(function(all){for(var i=0;i<all.length;i++)if('navigate' in all[i])return all[i].focus().then(function(c){return c.navigate(url)});return self.clients.openWindow(url)}).catch(function(){return self.clients.openWindow(url)}));
});
