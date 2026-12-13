// Badge de connexion : minuteur avant la déconnexion automatique (30 min sans activité).
// Un clic, une touche ou un défilement prévient le serveur (au plus une fois toutes les 30 s) : la session repart à 30 min.
(() => {
  // Menu du téléphone : fondu à droite tant qu'il reste des liens cachés, et le lien de la page ouverte reste visible
  const nav = document.querySelector(".adm .side nav");
  if (nav) {
    const majNav = () => nav.classList.toggle("fin", nav.scrollLeft + nav.clientWidth >= nav.scrollWidth - 4);
    nav.addEventListener("scroll", majNav, {passive: true}); addEventListener("resize", majNav);
    const on = nav.querySelector("a.on");
    if (on && nav.scrollWidth > nav.clientWidth) nav.scrollLeft = on.offsetLeft - 14;
    majNav();
  }
  const who = document.getElementById("who");
  if (!who) return;
  const bar = document.getElementById("who-bar"), txt = document.getElementById("who-t");
  const MAX = +who.dataset.max || 1800;
  const CSRF = document.querySelector('meta[name="csrf"]')?.content || "";
  let fin = Date.now() + (+who.dataset.reste || MAX) * 1000;
  let dernierPing = Date.now(), verif = 0, enCours = false;

  function afficher() {
    const s = Math.max(0, Math.round((fin - Date.now()) / 1000));
    const bas = s <= 300;
    bar.style.width = Math.min(100, s / MAX * 100) + "%";
    who.classList.toggle("bas", bas);
    const duree = s >= 60 ? Math.ceil(s / 60) + " min" : s + " s";
    txt.textContent = bas ? `Déconnexion auto dans ${duree} : bougez pour rester connecté` : `Déconnexion auto dans ${duree} sans activité`;
    return s;
  }

  async function session(agir) {
    if (enCours) return; enCours = true;
    try {
      const opt = {credentials: "same-origin", headers: {"X-Requested-With": "fetch"}};
      let url = "api.php?action=session";
      if (agir) { const fd = new FormData(); fd.append("action", "session"); fd.append("csrf", CSRF); opt.method = "POST"; opt.body = fd; url = "api.php"; }
      else opt.headers["X-Poll"] = "1";   // simple lecture : ne compte pas comme une activité
      const r = await fetch(url, opt);
      if (r.status === 401) { location.href = "connexion.php"; return; }
      const d = await r.json();
      if (typeof d.reste === "number") fin = Date.now() + d.reste * 1000;
      if (d.reste === 0) location.href = "connexion.php";
    } catch (e) { /* réseau coupé : on réessaiera */ }
    finally { enCours = false; afficher(); }
  }

  const activite = () => {
    if (Date.now() - dernierPing < 30000) return;
    dernierPing = Date.now();
    session(true);
  };
  ["pointerdown", "keydown", "wheel", "touchstart"].forEach(ev => addEventListener(ev, activite, {passive: true}));

  setInterval(() => {
    const s = afficher();
    // Dans les 5 dernières minutes (ou à zéro), on relit le temps restant : un autre onglet a peut-être prolongé la session
    if ((s <= 300 && Date.now() - verif > 30000) || s === 0) { verif = Date.now(); session(false); }
  }, 1000);
  afficher();
})();
