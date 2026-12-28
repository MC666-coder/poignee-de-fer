// Comptage des visites (voir inc/visites.php) : aucun cookie, rien n'est gardé dans le navigateur.
// On envoie : l'arrivée sur le site, les montres restées au moins 1 seconde à l'écran, et celles choisies.
(() => {
  if (navigator.webdriver || navigator.globalPrivacyControl || navigator.doNotTrack === "1") return;   // robot, ou visiteur qui ne veut pas être compté
  const base = {src: new URLSearchParams(location.search).get("src") || "", de: ""};
  try { if (document.referrer) base.de = new URL(document.referrer).hostname; } catch (e) {}
  const faites = {v: new Set(), c: new Set()};
  let attente = {v: [], c: [], k: ""};

  const envoyer = arrivee => {
    if (!arrivee && !attente.v.length && !attente.c.length && !attente.k) return;
    const corps = new URLSearchParams({...base, v: attente.v.join(","), c: attente.c.join(","), k: attente.k});
    attente = {v: [], c: [], k: ""};
    try { if (navigator.sendBeacon("api.php?action=visite", corps)) return; } catch (e) {}
    fetch("api.php?action=visite", {method: "POST", body: corps, credentials: "same-origin", keepalive: true}).catch(() => {});
  };
  const noter = (quoi, ref) => { if (ref && !faites[quoi].has(ref)) { faites[quoi].add(ref); attente[quoi].push(ref); } };

  // page ouverte dans un onglet caché : on attend qu'elle soit vraiment regardée
  let compte = false;
  const arrivee = () => { if (!compte && !document.hidden) { compte = true; envoyer(true); } };
  arrivee();
  document.addEventListener("visibilitychange", () => document.hidden ? compte && envoyer() : arrivee());
  addEventListener("pagehide", () => { if (compte) envoyer(); });

  const grille = document.getElementById("grid");
  if (!grille) return;
  const refDe = carte => (carte.querySelector(".ref")?.textContent || "").replace(/^Réf\.\s*/, "").trim();   // vide pour un coffret
  const minuteries = new Map();
  const oeil = new IntersectionObserver(l => l.forEach(({target: carte, isIntersecting}) => {
    clearTimeout(minuteries.get(carte));
    minuteries.delete(carte);
    if (isIntersecting) minuteries.set(carte, setTimeout(() => {
      minuteries.delete(carte);
      if (!document.hidden) { noter("v", refDe(carte)); oeil.unobserve(carte); }
    }, 1000));
  }), {threshold: .6});
  const suivre = () => {
    for (const [carte, t] of minuteries) if (!carte.isConnected) { clearTimeout(t); minuteries.delete(carte); }
    grille.querySelectorAll(".card:not(.coffret)").forEach(carte => { if (!faites.v.has(refDe(carte))) oeil.observe(carte); });
  };
  new MutationObserver(suivre).observe(grille, {childList: true});   // filtre, recherche, « Voir plus »
  suivre();
  setInterval(() => { if (compte) envoyer(); }, 15000);

  // « Choisir » ou « + Mettre dans mon coffret »
  grille.addEventListener("click", ev => {
    const b = ev.target.closest("a.choose, [data-add]"), carte = b && b.closest(".card");
    if (!carte) return;
    if (carte.classList.contains("coffret")) attente.k = "1";
    else noter("c", refDe(carte));
    if (b.matches("a")) envoyer();
  }, true);
})();
