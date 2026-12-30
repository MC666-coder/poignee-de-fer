{
// ---------- en-tête qui se remplit au défilement (accueil) ----------
const hdr = document.getElementById("hdr");
if (document.body.classList.contains("home")) {
  const onScroll = () => hdr.classList.toggle("on", scrollY > 40);
  addEventListener("scroll", onScroll, {passive: true}); onScroll();
}

// ---------- bouton « Retour » des visiteurs : en haut de la page, revient à la page précédente du site ----------
const retour = document.querySelector("[data-retour]");
if (retour) {
  const main = document.querySelector("main");
  (main?.firstElementChild || main)?.prepend(retour);     // aligné avec le contenu de la page
  retour.addEventListener("click", ev => {
    let dejaSurLeSite = false;
    try { dejaSurLeSite = !!document.referrer && new URL(document.referrer).origin === location.origin; } catch (e) {}
    if (dejaSurLeSite && history.length > 1) { ev.preventDefault(); history.back(); }   // sinon : accueil
  });
}

// ---------- petites actions (remplacent le JavaScript dans le HTML, interdit par la sécurité) ----------
document.querySelectorAll("select.auto-submit").forEach(s => s.addEventListener("change", () => s.form.submit()));
document.querySelectorAll("[data-confirm]").forEach(b => b.addEventListener("click", ev => {
  if (b.dataset.ok === "1") return;
  ev.preventDefault(); b.dataset.ok = "1"; b.textContent = b.dataset.confirm;
}));

// ---------- étiquettes des tableaux sur mobile ----------
document.querySelectorAll("table.stack").forEach(t => {
  const heads = [...t.querySelectorAll("thead th")].map(th => th.textContent);
  t.querySelectorAll("tbody tr").forEach(tr => [...tr.children].forEach((td, i) => td.dataset.l = heads[i] || ""));
});

// ---------- cartes montres (aussi utilisées par l'aperçu de l'admin) ----------
  const fcfa = n => n.toLocaleString("fr-FR").replace(/ | /g, " ") + " FCFA";
  const waIcon = `<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/></svg>`;
  const esc = s => String(s).replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));

  function watch(p) {
    const r = p.small ? 50 : 60, dr = r - 9, id = p.id, sw = p.small ? 44 : 56;
    let marks = "";
    for (let i = 0; i < 12; i++) {
      const a = i * Math.PI / 6, l = i % 3 ? 5 : 10;
      marks += `<line x1="${100+Math.sin(a)*(dr-2)}" y1="${120-Math.cos(a)*(dr-2)}" x2="${100+Math.sin(a)*(dr-2-l)}" y2="${120-Math.cos(a)*(dr-2-l)}" stroke="${p.hand}" stroke-width="${i%3?1.4:2.6}" stroke-linecap="round"/>`;
    }
    const links = p.links ? Array.from({length: 9}, (_, i) => `<rect x="${100-sw/2}" y="${i<4?i*14+2:184+(i-4)*14}" width="${sw}" height="11" rx="2" fill="rgba(255,255,255,.22)"/>`).join("") : "";
    const chrono = p.chrono ? [[-22,0],[22,0],[0,24]].map(([x,y]) => `<circle cx="${100+x}" cy="${120+y}" r="10" fill="none" stroke="${p.hand}" stroke-width="1" opacity=".6"/>`).join("") : "";
    const body = p.square
      ? `<rect x="${100-r}" y="${120-r}" width="${r*2}" height="${r*2}" rx="16" fill="url(#c${id})"/><rect x="${100-dr}" y="${120-dr}" width="${dr*2}" height="${dr*2}" rx="10" fill="${p.dial}"/>`
      : `<circle cx="100" cy="120" r="${r}" fill="url(#c${id})"/><circle cx="100" cy="120" r="${dr}" fill="${p.dial}"/><circle cx="100" cy="120" r="${dr}" fill="url(#g${id})"/>`;
    return `<svg viewBox="0 0 200 240" role="img" aria-label="${esc(p.nom)}"><defs>
    <linearGradient id="c${id}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".6"/><stop offset=".35" stop-color="${p.caseC}"/><stop offset="1" stop-color="#000" stop-opacity=".4"/></linearGradient>
    <linearGradient id="s${id}" x1="0" x2="1"><stop offset="0" stop-color="#000" stop-opacity=".3"/><stop offset=".5" stop-color="#fff" stop-opacity=".12"/><stop offset="1" stop-color="#000" stop-opacity=".3"/></linearGradient>
    <radialGradient id="g${id}" cx=".35" cy=".3" r=".8"><stop offset="0" stop-color="#fff" stop-opacity=".2"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient></defs>
    <rect x="${100-sw/2}" y="0" width="${sw}" height="240" rx="10" fill="${p.strap}"/><rect x="${100-sw/2}" y="0" width="${sw}" height="240" rx="10" fill="url(#s${id})"/>${links}
    <rect x="${100+r-4}" y="112" width="12" height="16" rx="3" fill="${p.caseC}"/>${body}${marks}${chrono}
    <text x="100" y="${120-dr*.42}" text-anchor="middle" font-family="Cinzel,serif" font-size="${p.small?9:11}" fill="${p.hand}">PF</text>
    <line x1="100" y1="120" x2="${100+dr*.42}" y2="${120-dr*.28}" stroke="${p.hand}" stroke-width="3.4" stroke-linecap="round"/>
    <line x1="100" y1="120" x2="${100-dr*.25}" y2="${120-dr*.72}" stroke="${p.hand}" stroke-width="2.4" stroke-linecap="round"/>
    <line x1="100" y1="${120+dr*.18}" x2="100" y2="${120-dr*.85}" stroke="#e05a4a" stroke-width="1"/><circle cx="100" cy="120" r="3.2" fill="${p.hand}"/></svg>`;
  }
  const src = u => /^(data:|blob:|https?:|\/)/.test(u) ? u : (window.PF_BASE || "") + u;
  const pic = p => p.img ? `<img src="${esc(src(p.img))}" alt="${esc(p.nom)}" loading="lazy">`
    : p.duo ? `<div class="two"><img src="${src("img/hilfiger.jpg")}" alt="Montre homme"><img src="${src("img/festina.jpg")}" alt="Montre femme"></div>`
    : watch(p);
  const label = c => c === "homme" ? "Pour lui" : c === "femme" ? "Pour elle" : "Pour lui & elle";

  // « Fin dans 3 jours » / « Dernier jour » pour une promo datée
  const finPromo = iso => {
    if (!iso) return "";
    const ms = new Date(iso) - Date.now();
    if (ms <= 0) return "";
    const j = Math.floor(ms / 864e5), h = Math.floor(ms / 36e5);
    return j >= 2 ? `Fin dans ${j} jours` : j === 1 ? "Fin demain" : h >= 1 ? `Fin dans ${h} h` : "Derniers instants";
  };
  const badges = p => p.epuise ? `<span class="badge epuise">${p.montres ? "Indisponible" : "Épuisée"}</span>` : (p.promo ? `<span class="badge promo">${esc(p.promo.libelle)}</span>` : "")
    + (p.badge && p.badge !== p.promo?.libelle ? `<span class="badge${p.promo ? " second" : ""}">${esc(p.badge)}</span>` : "");
  const prixHtml = (prix, avant) => `<span class="price">${fcfa(prix)}${avant && avant > prix ? `<s>${fcfa(avant)}</s>` : ""}</span>`;

  // Bouton qui met une montre dans le coffret sur mesure du client
  const texteAjout = dedans => dedans ? `<span class="l">✓ Dans mon coffret</span><span class="s">✓ Coffret</span>` : `<span class="l">+ Mettre dans mon coffret</span><span class="s">+ Coffret</span>`;
  // opts.panier : affiche le bouton « + Mettre dans mon coffret » (collection publique uniquement)
  const carte = (p, i = 0, opts = {}) => `
      <article class="card${p.epuise ? " soldout" : ""}" style="transition-delay:${i*60}ms">
        <div class="pic${p.cat==="femme"?" f":""}">${badges(p)}${pic(p)}</div>
        <div class="info">
          <small>${label(p.cat)}</small>
          <h3>${esc(p.nom)}</h3>
          <span class="ref">Réf. ${esc(p.id)}</span>
          <p>${esc(p.desc)}</p>
          ${p.promo && finPromo(p.promo.fin) && !p.epuise ? `<em class="fin">${finPromo(p.promo.fin)}</em>` : ""}
          <div class="row">${prixHtml(p.prix, p.prix_avant)}
            ${p.epuise ? `<span class="choose off">Épuisée</span>` : `<a class="choose" href="commander.php?ref=${encodeURIComponent(p.id)}">${waIcon}Choisir</a>`}</div>
          ${opts.panier && !p.epuise ? `<button type="button" class="addbox${opts.dedans ? " on" : ""}" data-add="${esc(p.id)}" aria-pressed="${opts.dedans ? "true" : "false"}">${texteAjout(opts.dedans)}</button>` : ""}
        </div>
      </article>`;

  const mosaique = montres => `<div class="mosa n${Math.max(1, Math.min(4, montres.length))}">${montres.slice(0, 4).map(m => m.img ? `<img src="${esc(src(m.img))}" alt="${esc(m.court)}" loading="lazy">` : `<span></span>`).join("")}</div>`;
  const carteCoffret = (o, i = 0) => `
      <article class="card coffret${o.epuise ? " soldout" : ""}" style="transition-delay:${i*60}ms">
        <div class="pic">${badges(o)}${mosaique(o.montres)}<span class="nb">${o.montres.length} montres</span></div>
        <div class="info">
          <small>Coffret · ${esc(o.theme_label)}</small>
          <h3>${esc(o.nom)}</h3>
          <ul class="lst">${o.montres.map(m => `<li>${esc(m.court)}</li>`).join("")}</ul>
          ${o.desc ? `<p>${esc(o.desc)}</p>` : ""}
          ${o.promo && finPromo(o.promo.fin) ? `<em class="fin">${finPromo(o.promo.fin)}</em>` : ""}
          ${o.epuise ? `<span class="fin">Une montre de ce coffret est épuisée</span>` : `<span class="eco">Économie : ${fcfa(o.prix_separes - o.prix)}</span>`}
          <div class="row">${prixHtml(o.prix, o.prix_separes)}
            ${o.epuise ? `<span class="choose off">Indisponible</span>` : `<a class="choose" href="commander.php?ref=${encodeURIComponent(o.id)}">${waIcon}Choisir</a>`}</div>
        </div>
      </article>`;
  window.PF = {carte, carteCoffret, watch, pic};

// ---------- catalogue ----------
const grid = document.getElementById("grid");
if (grid && window.PRODUITS) {
  let P = window.PRODUITS, C = window.COFFRETS || [], REM = window.REMISE_SM ?? 10, PV = window.PRODUITS_V;
  let filtre = "tous", tri = "asc", marque = "";   // par défaut : du moins cher au plus cher, partout

  // ----- recherche : nom, marque, couleur, pour lui / pour elle, réf PF ; tolère les fautes de frappe -----
  // Les mots sont simplifiés (accents, majuscules, doubles lettres, c/k/q, ph/f, y/i, féminin et pluriel),
  // puis comparés : mot exact ou début de mot d'abord, sinon 1 faute (2 pour les mots de 8 lettres et plus).
  // Les mots de 3 lettres ou moins doivent être exacts. Seules les réfs Poignée de Fer sont reconnues.
  const VIDES = new Set(["montre", "montres", "et", "en", "a", "avec", "de", "d", "du", "la", "le", "les", "l", "pour", "un", "une", "des"]);
  const SYNO = {or: "dore", gold: "dore", golden: "dore", silver: "argent", argente: "argent", blanche: "blanc", black: "noir", white: "blanc",
    lui: "homme", hommes: "homme", elle: "femme", femmes: "femme", dame: "femme", fille: "femme", garcon: "homme", mixte: "homme femme",
    acier: "acier", inox: "acier", marron: "brun", chocolat: "brun", cuivre: "cuivre", digital: "digitale", numerique: "digitale"};
  const plat = t => String(t || "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
  const sonne = w => {                                       // forme simplifiée d'un mot (déjà sans accents)
    const pluriel = w.length > 4 && /[^s]s$/.test(w);          // « bleus » -> « bleu », mais « guess » reste « gues »
    let x = w.replace(/ph/g, "f").replace(/[ckq]+/g, "k").replace(/y/g, "i").replace(/(.)\1+/g, "$1");
    if (pluriel) x = x.slice(0, -1);
    while (x.length > 3 && x.endsWith("e")) x = x.slice(0, -1);
    return x;
  };
  const motsDe = t => plat(t).split(/[^a-z0-9]+/).filter(w => w && !VIDES.has(w));
  const variantes = w => [...new Set((SYNO[w] ? SYNO[w].split(" ").concat(w) : [w]).map(sonne))];
  const clesDe = t => motsDe(t).flatMap(variantes);
  const groupesDe = t => motsDe(t).map(w => Object.assign(variantes(w), {long: w.length}));            // recherche : chaque mot tapé, avec ses variantes (l'une OU l'autre)
  // distance entre deux mots (lettres en trop, en moins, remplacées ou inversées)
  function ecart(a, b, max) {
    if (Math.abs(a.length - b.length) > max) return max + 1;
    let p2 = [], p = Array.from({length: b.length + 1}, (_, j) => j);
    for (let i = 1; i <= a.length; i++) {
      const c = [i];
      let mini = i;
      for (let j = 1; j <= b.length; j++) {
        c[j] = Math.min(p[j] + 1, c[j - 1] + 1, p[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
        if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) c[j] = Math.min(c[j], p2[j - 2] + 1);
        mini = Math.min(mini, c[j]);
      }
      if (mini > max) return max + 1;
      p2 = p; p = c;
    }
    return p[b.length];
  }
  // note d'un mot cherché face aux mots d'une montre : 0 = exact, 1-2 = avec faute, 3 = dans la description, null = absent
  // long = longueur du mot tapé : une faute est pardonnée à partir de 4 lettres, deux à partir de 8
  function noteMot(t, mots, desc, long = t.length) {
    if (mots.some(w => w === t || (t.length >= 2 && w.startsWith(t)))) return 0;
    if (long >= 4 && t.length >= 3) {
      const max = long >= 8 ? 2 : 1;
      let best = null;
      for (const w of mots) {
        if (w.length < 3 || w[0] !== t[0]) continue;              // la première lettre doit être la bonne
        const d = ecart(t, w, max);
        if (d <= max && (best === null || d < best)) best = d;
      }
      if (best !== null) return best;
    }
    if (desc.some(w => w === t || (t.length >= 4 && w.startsWith(t)))) return 3;
    return null;
  }
  const refCle = ref => { const m = String(ref).toLowerCase().match(/^pf-([a-z])-0*(\d+)$/); return m ? m[1] + m[2] : ""; };
  const CATS = {homme: "homme", femme: "femme", mixte: "homme femme"};
  const fiches = new WeakMap();                                // index de recherche de chaque montre / coffret
  const ficheDe = o => {
    let f = fiches.get(o);
    if (!f) {
      const textes = o.montres ? [o.nom, o.theme_label, "coffret", ...o.montres.map(m => m.nom)] : [o.nom, o.marque, CATS[o.cat] || ""];
      f = {mots: [...new Set(textes.flatMap(clesDe))], desc: [...new Set(clesDe(o.desc || ""))], ref: o.montres ? "" : refCle(o.id)};
      fiches.set(o, f);
    }
    return f;
  };
  let q = "", qGroupes = [], qRef = "";
  const noteGroupe = (g, mots, desc) => g.reduce((best, t) => { const x = noteMot(t, mots, desc, g.long); return x !== null && (best === null || x < best) ? x : best; }, null);
  // note d'une montre ou d'un coffret pour la recherche en cours (plus petite = plus proche), null = ne correspond pas
  function note(o) {
    if (!q) return 0;
    const f = ficheDe(o);
    if (qRef) return f.ref === qRef ? 0 : null;
    let n = 0;
    for (const g of qGroupes) { const x = noteGroupe(g, f.mots, f.desc); if (x === null) return null; n += x; }
    return n;
  }
  // surligne dans un texte les mots qui correspondent à la recherche
  function surligner(txt) {
    if (!q || qRef) return esc(txt);
    return String(txt).split(/([\p{L}\p{N}]+)/u).map((m, i) => {
      if (i % 2 === 0) return esc(m);
      const k = clesDe(m);
      return k.length && qGroupes.some(g => noteGroupe(g, k, []) !== null) ? `<mark>${esc(m)}</mark>` : esc(m);
    }).join("");
  }
  const champ = document.getElementById("q"), effacer = document.getElementById("q-x"), info = document.getElementById("r-info");
  function chercher(v) {
    q = v.trim().slice(0, 60);
    const compact = plat(q).replace(/[^a-z0-9]/g, "");
    const m = compact.match(/^(?:pf)?([hfm])0*(\d{1,4})$/);
    qRef = m ? m[1] + m[2] : "";
    qGroupes = groupesDe(q);
    if (!qGroupes.length && !qRef) q = "";
    if (effacer) effacer.hidden = !champ.value;
    nbVisibles = PAQUET;
    render();
  }
  if (champ) {
    let minuterie;
    champ.addEventListener("input", () => { clearTimeout(minuterie); minuterie = setTimeout(() => chercher(champ.value), 120); });
    champ.addEventListener("keydown", e => { if (e.key === "Enter") { e.preventDefault(); clearTimeout(minuterie); chercher(champ.value); champ.blur(); } if (e.key === "Escape") { champ.value = ""; chercher(""); } });
    effacer.addEventListener("click", () => { champ.value = ""; chercher(""); champ.focus(); });
  }
  const rangMarques = document.getElementById("marques");
  // Les montres s'affichent par paquets de 20 (bouton « Voir plus ») : la page reste courte sur téléphone
  const PAQUET = 20;
  let nbVisibles = PAQUET, liste = [], decalage = 0;
  const plus = document.createElement("div");
  plus.className = "voir-plus";
  grid.after(plus);
  const cartesDe = (debut, fin) => liste.slice(debut, fin).map((p, i) => p.montres ? carteCoffret(p, debut + i) : carte(p, debut + i + decalage, {panier: true, dedans: box.includes(p.id)})).join("");
  function majPlus() {
    const reste = liste.length - nbVisibles;
    plus.innerHTML = reste > 0
      ? `<button type="button" class="btn ghost">Voir plus de montres</button><small>${nbVisibles} sur ${liste.length} montres affichées</small>`
      : "";
  }
  plus.addEventListener("click", e => {
    if (!e.target.closest("button")) return;
    const avant = nbVisibles;
    nbVisibles += PAQUET;
    grid.insertAdjacentHTML("beforeend", cartesDe(avant, nbVisibles));
    const nouvelles = [...grid.querySelectorAll(".card")].slice(-(nbVisibles - avant));
    nouvelles.forEach(c => io.observe(c));
    marquer(nouvelles);
    majPlus();
  });
  const MAXI = 6, MINI = 2;
  const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); } }), {threshold: .12});

  // ----- coffret sur mesure : les montres choisies par le client (gardées le temps de la visite) -----
  let box = [];
  try { box = JSON.parse(sessionStorage.getItem("pf_coffret") || "[]"); } catch (e) {}
  const sauver = () => { try { sessionStorage.setItem("pf_coffret", JSON.stringify(box)); } catch (e) {} };
  const tray = document.createElement("div");
  tray.className = "tray"; tray.id = "tray"; tray.hidden = true; tray.setAttribute("aria-live", "polite");
  document.body.appendChild(tray);
  function majTray() {
    box = box.filter(id => P.some(p => p.id === id && !p.epuise));   // une montre retirée ou épuisée sort du coffret
    sauver();
    if (!box.length) { tray.hidden = true; document.body.classList.remove("has-tray"); return; }
    const m = box.map(id => P.find(p => p.id === id));
    const separes = m.reduce((s, p) => s + (p.prix_avant || p.prix), 0);
    const prix = Math.round(separes * (100 - REM) / 100 / 500) * 500;
    tray.hidden = false; document.body.classList.add("has-tray");
    tray.innerHTML = `<div class="tray-in">
      <div class="tray-pics">${m.map(p => p.img ? `<img src="${esc(src(p.img))}" alt="${esc(p.nom)}">` : `<span></span>`).join("")}</div>
      <div class="tray-txt">${box.length < MINI
        ? `<b>Mon coffret : ${box.length} montre</b><span>Ajoutez-en au moins une autre pour profiter de -${REM} %</span>`
        : `<b>Mon coffret : ${box.length} montres · ${fcfa(prix)}</b><span>au lieu de ${fcfa(separes)} séparément (-${REM} %)</span>`}</div>
      <div class="tray-act"><button type="button" class="sbtn" data-vider>Vider</button>
        ${box.length >= MINI ? `<a class="choose" href="commander.php?compose=${encodeURIComponent(box.join(","))}">${waIcon}Commander</a>` : ""}</div></div>`;
  }
  tray.addEventListener("click", e => { if (e.target.closest("[data-vider]")) { box = []; majTray(); render(); } });
  grid.addEventListener("click", e => {
    const b = e.target.closest("[data-add]");
    if (!b) return;
    const id = b.dataset.add;
    if (box.includes(id)) box = box.filter(x => x !== id);
    else if (box.length >= MAXI) { b.textContent = `${MAXI} montres maximum`; return; }
    else box.push(id);
    const on = box.includes(id);
    b.classList.toggle("on", on); b.setAttribute("aria-pressed", on); b.innerHTML = texteAjout(on);
    majTray();
  });

  function render() {
    // Filtre « Coffrets » : les coffrets préparés, puis toutes les montres pour composer le sien
    let montres = P.filter(p => filtre === "tous" || filtre === "coffrets" || p.cat === filtre || (p.cat === "mixte" && (filtre === "homme" || filtre === "femme")) || (filtre === "promos" && p.promo));
    // recherche : on garde ce qui correspond
    if (q) montres = montres.filter(p => note(p) !== null);
    // Pastilles des marques présentes dans ce filtre (les moins chères d'abord) ; une marque absente ici n'apparaît pas
    const parMarque = {};
    montres.forEach(p => { if (p.marque) parMarque[p.marque] = (parMarque[p.marque] || 0) + 1; });
    // ordre fixe (montre disponible la moins chère de la marque) : les pastilles ne bougent pas quand on passe d'Homme à Femme
    const mini = {};
    P.forEach(p => { if (p.marque && !p.epuise) mini[p.marque] = Math.min(mini[p.marque] ?? Infinity, p.prix); });
    const prixDe = n => mini[n] ?? Number.MAX_SAFE_INTEGER;   // marque entièrement épuisée : à la fin
    const noms = Object.keys(parMarque).sort((a, b) => prixDe(a) - prixDe(b) || a.localeCompare(b, "fr"));
    if (marque && !parMarque[marque]) marque = "";
    if (rangMarques) {
      rangMarques.hidden = noms.length < 2;
      rangMarques.innerHTML = `<button type="button" data-m="" aria-pressed="${!marque}">Toutes marques</button>`
        + noms.map(n => `<button type="button" data-m="${esc(n)}" aria-pressed="${marque === n}">${esc(n)}</button>`).join("");
      // téléphone : la pastille choisie reste visible dans la rangée qui défile
      const on = rangMarques.querySelector("[aria-pressed=true]");
      if (on && rangMarques.scrollWidth > rangMarques.clientWidth) rangMarques.scrollLeft = on.offsetLeft - (rangMarques.clientWidth - on.offsetWidth) / 2;
    }
    if (marque) montres = montres.filter(p => p.marque === marque);
    let coffrets = filtre === "coffrets" ? C : marque ? [] : filtre === "tous" ? C : filtre === "promos" ? C.filter(o => o.promo) : [];
    if (q) coffrets = coffrets.filter(o => note(o) !== null);
    // Ordre d'affichage : disponibles d'abord (les épuisées à la fin), puis le prix payé (promo comprise), du moins cher au plus cher.
    // Pendant une recherche, ce qui correspond le mieux passe avant, puis le prix. À prix égal : les dernières arrivées d'abord.
    const notes = new Map(q ? [...montres, ...coffrets].map(o => [o, note(o)]) : []);
    const ordre = (a, b) => !!a.epuise - !!b.epuise || (q && tri === "asc" ? notes.get(a) - notes.get(b) : 0) || (tri === "desc" ? b.prix - a.prix : a.prix - b.prix);
    // Les coffrets suivent la même règle, rangés parmi les montres (sauf dans le filtre « Coffrets », où ils passent en premier)
    if (filtre !== "coffrets") { montres = [...montres, ...coffrets]; coffrets = []; }
    montres = [...montres].sort(ordre); coffrets = [...coffrets].sort(ordre);
    const cartesCoffrets = coffrets.map((o, i) => carteCoffret(o, i)).join("");
    liste = montres; decalage = coffrets.length;
    const cartesMontres = cartesDe(0, nbVisibles);
    // Messages quand il n'y a encore rien à montrer
    const bientot = (titre, texte) => `<div class="bientot"><span class="bt-trait" aria-hidden="true"></span><h3>${titre}</h3><p>${texte}</p><b>Restez à l'affût.</b></div>`;
    if (filtre === "coffrets") {
      const aide = `<div class="sm-aide" id="composer"><b>Composez votre propre coffret</b><span>Appuyez sur le bouton « + » sous les montres qui vous plaisent : dès 2 montres, -${REM} % sur l'ensemble.</span></div>`;
      grid.innerHTML = (cartesCoffrets || bientot("Deux poignets, une même élégance.", "Nos premiers coffrets arrivent bientôt. En attendant, composez le vôtre juste en dessous, avec les montres de votre choix."))
        + (cartesMontres ? aide + cartesMontres : "");
    } else if (q && !cartesCoffrets && !cartesMontres) {
      const wa = champ && champ.dataset.wa ? `https://wa.me/${champ.dataset.wa}?text=${encodeURIComponent("Bonjour Poignée de Fer 👋 Je cherche la montre : " + q)}` : "";
      grid.innerHTML = `<div class="bientot r-vide"><span class="bt-trait" aria-hidden="true"></span><h3>Pas encore dans la collection</h3>
        <p>Envoyez-nous le nom ou une photo de la montre : on vous dit si on peut l'avoir.</p>
        ${wa ? `<a class="btn wa" href="${esc(wa)}" target="_blank" rel="noopener">${waIcon}Demander sur WhatsApp</a>` : ""}
        <button type="button" class="r-tout" data-r-tout>Voir toute la collection</button></div>`;
    } else {
      const html = cartesCoffrets + cartesMontres;
      grid.innerHTML = html || (filtre === "promos"
        ? bientot("Le calme avant la bonne affaire.", "Aucune promotion en cours. Les prochaines arrivent sans prévenir.")
        : `<div class="empty">Aucune montre ici pour le moment.</div>`);
    }
    grid.querySelectorAll(".card").forEach(c => io.observe(c));
    majPlus();
    majInfo();
  }
  // Surlignage des mots trouvés et ligne « 12 montres pour “doré” »
  function marquer(cartes) {
    if (!q) return;
    cartes.forEach(c => {
      const h = c.querySelector("h3"); if (h) h.innerHTML = surligner(h.textContent);
      const r = c.querySelector(".ref"); if (r && qRef) r.innerHTML = `Réf. <mark>${esc(r.textContent.replace(/^Réf\.\s*/, ""))}</mark>`;
    });
  }
  function majInfo() {
    marquer(grid.querySelectorAll(".card"));
    if (!info) return;
    if (!q) { info.hidden = true; return; }
    const n = liste.length + (filtre === "coffrets" ? grid.querySelectorAll(".card.coffret").length : 0);
    const ou = [filtre !== "tous" ? {homme: "Homme", femme: "Femme", promos: "Promos", coffrets: "Coffrets"}[filtre] : "", marque].filter(Boolean).join(" · ");
    info.hidden = false;
    info.innerHTML = `<b>${n} ${n > 1 ? "résultats" : "résultat"}</b> pour « ${esc(q)} »${ou ? " · " + esc(ou) : ""} <button type="button" data-r-effacer>Effacer la recherche</button>`;
  }
  document.addEventListener("click", e => {
    if (!champ || !e.target.closest("[data-r-effacer],[data-r-tout]")) return;
    champ.value = ""; chercher("");
    if (e.target.closest("[data-r-tout]")) { filtre = "tous"; marque = ""; setFilter("tous"); }
  });
  function setFilter(f) {
    filtre = f; nbVisibles = PAQUET;
    document.querySelectorAll(".bar button").forEach(b => b.setAttribute("aria-pressed", b.dataset.f === f));
    render();
  }
  document.querySelectorAll(".bar button").forEach(b => b.addEventListener("click", () => setFilter(b.dataset.f)));
  if (rangMarques) rangMarques.addEventListener("click", e => {
    const b = e.target.closest("button[data-m]"); if (!b) return;
    marque = b.dataset.m; nbVisibles = PAQUET;
    render();
    // garde la rangée des marques en vue (le haut de la collection) après le filtrage
    const haut = rangMarques.getBoundingClientRect().top;
    if (haut < 60) scrollTo({top: scrollY + haut - 130, behavior: "smooth"});
  });
  // Fondu à droite de la barre de filtres tant qu'il reste des filtres cachés (téléphone)
  const barre = document.querySelector(".bar");
  if (barre) {
    const majFin = () => barre.classList.toggle("fin", barre.scrollLeft + barre.clientWidth >= barre.scrollWidth - 4);
    barre.addEventListener("scroll", majFin, {passive: true}); addEventListener("resize", majFin); majFin();
  }
  document.querySelectorAll("[data-go]").forEach(a => a.addEventListener("click", () => setFilter(a.dataset.go)));
  const sort = document.getElementById("sort");
  if (sort) {
    tri = sort.value || "asc";   // le navigateur peut avoir gardé le choix du client en revenant sur la page
    sort.addEventListener("change", e => { tri = e.target.value; nbVisibles = PAQUET; render(); });
  }
  // Lien direct vers un filtre : index.php#coffrets, #promos, #homme, #femme (ex. bouton de l'admin)
  const ouvrirFiltre = () => {
    const f = location.hash.slice(1);
    if (!["coffrets", "promos", "homme", "femme"].includes(f)) return false;
    setFilter(f);
    const col = document.getElementById("collection");
    const aller = () => col && scrollTo({top: col.getBoundingClientRect().top + scrollY - 70, behavior: "instant"});
    aller(); setTimeout(aller, 150);
    if (document.readyState !== "complete") addEventListener("load", aller, {once: true});
    return true;
  };
  if (!ouvrirFiltre()) render();
  addEventListener("hashchange", ouvrirFiltre);
  majTray();
  // Collection en direct : une montre, un coffret ou une promo ajouté(e) ou retiré(e) dans l'admin apparaît / disparaît tout(e) seul(e)
  setInterval(async () => {
    if (document.hidden) return;
    try {
      const r = await (await fetch("api.php?action=produits", {credentials: "same-origin"})).json();
      if (r.v && r.v !== PV) { P = r.produits; C = r.coffrets || []; REM = r.remise_sur_mesure ?? REM; PV = r.v; render(); majTray(); grid.querySelectorAll(".card").forEach(c => c.classList.add("in")); }
    } catch (e) {}
  }, 15000);
}

// ---------- « Mes commandes » : le suivi se met à jour tout seul (toutes les 25 s) ----------
const suivi = document.getElementById("suivi");
if (suivi) {
  let SV = suivi.dataset.v;
  const maj = async () => {
    if (document.hidden) return;
    try {
      const r = await (await fetch("api.php?action=mes_commandes", {credentials: "same-origin", cache: "no-store"})).json();
      if (!r.v || r.v === SV) return;
      SV = r.v;
      // on ne redessine que les cartes qui ont changé
      const avant = {};
      suivi.querySelectorAll(".suivi").forEach(el => avant[el.dataset.n] = el);
      const frag = document.createDocumentFragment();
      for (const o of r.commandes) {
        const t = document.createElement("template");
        t.innerHTML = o.html.trim();
        const neuf = t.content.firstElementChild, vieux = avant[o.numero];
        if (vieux && vieux.dataset.h === neuf.dataset.h) frag.appendChild(vieux);
        else { if (vieux) neuf.classList.add("maj"); frag.appendChild(neuf); }
      }
      suivi.replaceChildren(frag);
      document.getElementById("suivi-vide").hidden = r.commandes.length > 0;
    } catch (e) {}
  };
  setInterval(maj, 25000);
  document.addEventListener("visibilitychange", () => { if (!document.hidden) maj(); });
}

// ---------- poussière d'étoiles ----------
const cv = document.getElementById("dust");
if (cv) {
  const ctx = cv.getContext("2d");
  const still = matchMedia("(prefers-reduced-motion: reduce)").matches;
  let W = 0, H = 0, dots = [], lastW = innerWidth;
  const size = () => {
    const d = Math.min(devicePixelRatio || 1, 2); W = innerWidth; H = innerHeight;
    cv.width = W * d; cv.height = H * d; ctx.setTransform(d, 0, 0, d, 0, 0);
    dots = Array.from({length: Math.round(W * H / 14000)}, () => ({x: Math.random()*W, y: Math.random()*H, r: Math.random()*1.4+.3, v: Math.random()*.25+.05, t: Math.random()*6.28}));
  };
  const frame = () => {
    ctx.clearRect(0, 0, W, H);
    for (const p of dots) {
      if (!still) { p.y -= p.v; p.t += .02; if (p.y < -4) { p.y = H + 4; p.x = Math.random() * W; } }
      ctx.globalAlpha = .35 + .35 * Math.sin(p.t); ctx.fillStyle = p.r > 1.2 ? "#f0c9a4" : "#ffffff";
      ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, 6.283); ctx.fill();
    }
    if (!still) requestAnimationFrame(frame);
  };
  addEventListener("resize", () => { if (Math.abs(innerWidth - lastW) > 40) { lastW = innerWidth; size(); if (still) frame(); } });
  size(); frame();
}
}
