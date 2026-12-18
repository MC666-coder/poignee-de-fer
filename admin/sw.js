// Poignée de Fer — service worker de l'espace admin : application installable + notifications
const VERSION = "pf-admin-2";
const HORS_LIGNE = "hors-ligne.html";

self.addEventListener("install", e => {
  e.waitUntil(caches.open(VERSION).then(c => c.addAll([HORS_LIGNE, "icons/icon-192.png", "icons/badge-96.png"])).then(() => self.skipWaiting()));
});
self.addEventListener("activate", e => {
  e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== VERSION).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});

// Pages : toujours le réseau (données en direct). Sans réseau : petite page « pas de connexion ».
self.addEventListener("fetch", e => {
  if (e.request.mode === "navigate") e.respondWith(fetch(e.request).catch(() => caches.match(HORS_LIGNE)));
});

// Une notification arrive
self.addEventListener("push", e => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (_) { d = {title: "Poignée de Fer", body: e.data ? e.data.text() : ""}; }
  e.waitUntil(self.registration.showNotification(d.title || "Poignée de Fer", {
    body: d.body || "",
    tag: d.tag || undefined,
    renotify: !!(d.tag && d.renotify),
    silent: !!d.silent,
    icon: "icons/icon-192.png",
    badge: "icons/badge-96.png",
    timestamp: Date.now(),
    data: {url: d.url || "index.php"}
  }));
});

// On touche la notification : on ouvre (ou on réveille) l'appli sur l'élément concerné
self.addEventListener("notificationclick", e => {
  e.notification.close();
  const cible = new URL(e.notification.data?.url || "index.php", self.registration.scope).href;
  e.waitUntil((async () => {
    const fen = await clients.matchAll({type: "window", includeUncontrolled: true});
    const ici = fen.find(c => c.url.startsWith(self.registration.scope));
    if (ici) {
      await ici.focus();
      // même page ET notification qui montre un élément (commande, montre, fil) : la page l'allume sans se recharger.
      // Sinon (ex. Fournisseurs → onglet Stock) on va à l'adresse exacte de la notification.
      const u = new URL(cible);
      const memePage = new URL(ici.url).pathname === u.pathname && (u.searchParams.has("voir") || u.searchParams.has("fil"));
      if (memePage) ici.postMessage({type: "voir", url: cible});
      else if (ici.navigate) await ici.navigate(cible);
      else ici.postMessage({type: "aller", url: cible});
      return;
    }
    await clients.openWindow(cible);
  })());
});
