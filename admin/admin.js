// Espace admin — tout se met à jour en direct, sans recharger la page
{
const CSRF = document.querySelector('meta[name="csrf"]')?.content || "";
const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const fcfa = n => Number(n || 0).toLocaleString("fr-FR").replace(/ | /g, " ") + " FCFA";
const live = document.getElementById("live");

async function api(action, data = null, url = "api.php") {
  const opt = {headers: {"X-Requested-With": "fetch"}, credentials: "same-origin"};
  if (data) {
    const fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) for (const [k, v] of Object.entries(data)) fd.append(k, v);
    fd.append("csrf", CSRF);
    if (action) fd.append("action", action);
    opt.method = "POST"; opt.body = fd;
  } else {
    opt.headers["X-Poll"] = "1";   // mise à jour automatique : ne compte pas comme une activité
    url += (url.includes("?") ? "&" : "?") + "action=" + action;
  }
  const r = await fetch(url, opt);
  if (r.status === 401) { location.href = "connexion.php"; throw new Error("session"); }
  // Le serveur peut répondre autre chose que du JSON (pare-feu de l'hébergeur, fichier trop lourd, erreur PHP) :
  // on garde le code HTTP pour afficher un message clair au lieu de ne rien faire
  const texte = await r.text();
  try { return JSON.parse(texte); }
  catch (_) { const e = new Error("reponse"); e.status = r.status; throw e; }
}

function toast(msg, type = "") {
  const box = document.getElementById("toasts") || document.body.appendChild(Object.assign(document.createElement("div"), {id: "toasts", className: "toasts"}));
  const t = document.createElement("div");
  t.className = "toast " + type; t.innerHTML = msg;
  box.appendChild(t);
  setTimeout(() => t.classList.add("out"), 4500);
  setTimeout(() => t.remove(), 5000);
}
function setLive(ok) {
  if (!live) return;
  live.classList.toggle("off", !ok);
  live.lastChild.textContent = ok ? " En direct" : " Reconnexion…";
}
// Bouton à confirmer en 2 temps (pas de fenêtre qui bloque)
function confirmer(btn, label) {
  if (btn.dataset.ok === "1") return true;
  btn.dataset.ok = "1"; btn.dataset.txt = btn.textContent; btn.textContent = label;
  setTimeout(() => { if (btn.isConnected) { btn.dataset.ok = ""; btn.textContent = btn.dataset.txt; } }, 4000);
  return false;
}

// =================== TABLEAU DE BORD ===================
const board = document.getElementById("board");
if (board) {
  const init = JSON.parse(document.getElementById("init").textContent);
  const MOI = init.moi, ETATS = init.etats;
  let data = init.tableau, avant = null;

  // Une étape à la fois : une commande reçue doit être encaissée (« Payée ») avant d'aller plus loin
  const suivant = {recue: ["payee", "Marquer payée · encaisser"], payee: ["traitement", "Lancer le traitement →"],
    traitement: ["expedition", "Mettre en expédition →"], expedition: ["terminee", "Marquer terminée ✓"]};
  const precedent = {payee: ["recue", "← Annuler l'encaissement"], traitement: ["payee", "← Revenir à « Payée »"],
    expedition: ["traitement", "← Revenir au traitement"], terminee: ["expedition", "← Rouvrir"]};
  const INDIC = init.indicatifs || {241: "+241 Gabon"};

  const quand = t => {
    if (!t) return "";
    const d = (new Date(data.maintenant.replace(" ", "T")) - new Date(t.replace(" ", "T"))) / 1000;
    if (d < 60) return "à l'instant";
    if (d < 3600) return "il y a " + Math.floor(d / 60) + " min";
    if (d < 86400) return "il y a " + Math.floor(d / 3600) + " h";
    const [y, m, j] = t.slice(0, 10).split("-");
    return `le ${j}/${m} à ${t.slice(11, 16)}`;
  };
  const date = t => t ? `${t.slice(8, 10)}/${t.slice(5, 7)} ${t.slice(11, 16)}` : "";

  function carte(c) {
    const nxt = c.etat === "annulee" ? [c.paye ? "payee" : "recue", "Restaurer la commande"] : suivant[c.etat], prv = precedent[c.etat];
    const etapes = [
      c.valide && `Reçue ${date(c.valide)}`,
      c.paye && `Payée ${date(c.paye)}`,
      c.traitement && `Traitement ${date(c.traitement)}`,
      c.expedie && `Expédiée ${date(c.expedie)}`,
      c.termine && `Terminée ${date(c.termine)}`,
    ].filter(Boolean).join(" · ");
    // client sans compte : son numéro WhatsApp (modifiable) et le bouton pour le prévenir
    const telForm = c.invite ? `<form class="oc-tel" data-tel="${c.id}"${c.tel ? " hidden" : ""}>
        <select name="indicatif" aria-label="Indicatif">${Object.entries(INDIC).map(([k, l]) => `<option value="${k}"${k === "241" ? " selected" : ""}>${esc(l.split(" ")[0])}</option>`).join("")}</select>
        <input name="tel" type="tel" inputmode="tel" placeholder="N° WhatsApp du client" aria-label="Numéro WhatsApp du client" required>
        <button class="sbtn" type="submit">Enregistrer</button></form>` : "";
    const waBtn = c.wa ? `<a class="wa-prev" href="${esc(c.wa)}" target="_blank" rel="noopener" data-wa="${c.id}" data-etat="${esc(c.etat)}">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.1 5.1 0 0 0 1.1 2.7 11.7 11.7 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/></svg>
        Prévenir le client sur WhatsApp</a>` : "";
    // Fournisseur(s) : pastille de couleur et « À commander chez » (une ligne par montre pour un coffret)
    const pa = m => m.couleur ? `<span class="pastille" style="background:${esc(m.couleur)}" title="${esc(m.fournisseur)}"></span>` : `<span class="pastille vide" title="Fournisseur non indiqué"></span>`;
    const chez = m => (m.fournisseur ? `<b>${esc(m.fournisseur)}</b>` : `<em>fournisseur non indiqué</em>`)
      + (m.modele ? ` <span class="code-mod" title="Code modèle du fabricant">${esc(m.modele)}</span>` : "");
    const achat = c.achat || [];
    const four = achat.length === 1
      ? `<div class="oc-four">${pa(achat[0])}<span>À commander chez ${chez(achat[0])}</span></div>`
      : achat.length ? `<div class="oc-four multi"><span>À commander chez :</span>${achat.map(m => `<div>${pa(m)}<span>${esc(m.nom)} · ${chez(m)}</span></div>`).join("")}</div>` : "";
    return `<article class="oc" data-id="${c.id}">
      <div class="oc-top"><b>${esc(c.numero)}</b><span title="${esc(c.maj)}">${quand(c.maj)}</span></div>
      <div class="oc-prod">
        <div class="oth">${c.img ? `<img src="../${esc(c.img)}" alt="">` : `<span>PF</span>`}</div>
        <div><strong>${esc(c.produit)}</strong><span><span class="code-pf">${esc(c.ref)}</span> ${fcfa(c.prix)}</span></div>
      </div>
      ${four}
      <div class="oc-cli">
        <div>${c.client ? `<b>${esc(c.client)}</b>` : `<b>Client</b>`}${c.quartier ? " · " + esc(c.quartier) : ""}${c.invite ? ` <small class="sans-compte">sans compte</small>` : ""}</div>
        ${c.tel ? `<div class="oc-wa"><a class="wa-mini" href="https://wa.me/${esc(c.tel)}" target="_blank" rel="noopener">WhatsApp ${esc(c.tel_lisible)}</a>${c.invite ? `<button class="lien" type="button" data-tel-edit="${c.id}">modifier</button>` : ""}</div>`
          : c.invite ? `<small>Numéro WhatsApp inconnu : ajoutez-le pour le prévenir directement.</small>` : ""}
        ${telForm}
      </div>
      ${waBtn}
      <div class="oc-trace">${etapes || "—"}${c.par ? ` · dernière action : <b>${esc(c.par)}</b>` : ""}</div>
      <div class="oc-act">
        ${nxt ? `<button class="go${nxt[0] === "payee" && c.etat === "recue" ? " pay" : ""}" data-etat="${nxt[0]}" data-prix="${c.prix}">${nxt[1]}</button>` : ""}
        ${prv ? `<button class="sm" data-etat="${prv[0]}">${prv[1]}</button>` : ""}
        ${c.etat !== "annulee" && c.etat !== "terminee" ? `<button class="sm red" data-etat="annulee">Annuler</button>` : ""}
      </div>
    </article>`;
  }

  function afficher(d, signaler = true) {
    const prev = avant; avant = {};
    for (const c of d.commandes) avant[c.id] = c.etat;
    data = d;
    // chiffres
    document.querySelectorAll("[data-k]").forEach(el => {
      const k = el.dataset.k, v = d.stats[k] ?? 0;
      el.textContent = k === "ca_mois" ? Number(v).toLocaleString("fr-FR").replace(/ | /g, " ") : v;
    });
    const par = {recue: [], payee: [], traitement: [], expedition: [], terminee: [], annulee: []};
    for (const c of d.commandes) (par[c.etat] || []).push(c);
    par.terminee = par.terminee.slice(0, 40);
    document.querySelectorAll("[data-n]").forEach(el => el.textContent = (par[el.dataset.n] || []).length);
    const vide = {recue: "Aucune commande à encaisser. Validez un n° reçu sur WhatsApp pour commencer.", payee: "Aucune commande payée en attente de préparation.",
      traitement: "Rien en cours de traitement.", expedition: "Rien en cours d'expédition.", terminee: "Aucune commande terminée pour l'instant."};    board.querySelectorAll(".col").forEach(col => {
      const k = col.dataset.col;
      col.querySelector(".cards").innerHTML = par[k].length ? par[k].map(carte).join("") : `<p class="empty-col">${vide[k]}</p>`;
    });
    document.getElementById("annulees").innerHTML = par.annulee.length ? par.annulee.map(carte).join("") : `<p class="empty-col">Aucune commande annulée.</p>`;
    // demandes en attente (sans n° donné)
    document.getElementById("alist").innerHTML = d.attente.length ? d.attente.map(a => `
      <div class="arow"><div><b>${esc(a.numero)}</b> · ${esc(a.produit)} · ${fcfa(a.prix)}<br><small>${a.nom ? esc(a.nom) : "Sans compte"}${a.tel_lisible ? " · WhatsApp " + esc(a.tel_lisible) : ""} · ${quand(a.cree_le)}</small></div>
      <button class="sbtn" data-valider="${esc(a.numero)}">Valider</button></div>`).join("")
      : `<p class="empty-col">Aucune demande récente.</p>`;
    // nouveautés faites par l'associé
    if (prev && signaler) {
      for (const c of d.commandes) {
        const el = document.querySelector(`.oc[data-id="${c.id}"]`);
        if (prev[c.id] !== c.etat) {
          el?.classList.add("flash");
          if (c.par && c.par !== MOI) toast(prev[c.id] ? `<b>${esc(c.par)}</b> a passé ${esc(c.numero)} en « ${esc(ETATS[c.etat][0])} »` : `<b>${esc(c.par)}</b> a validé ${esc(c.numero)} (${esc(c.produit)})`, "info");
        }
      }
    }
    const n = d.stats.recue;
    document.title = (n ? `(${n}) ` : "") + "Tableau de bord — Admin Poignée de Fer";
  }

  async function rafraichir() {
    // ne pas effacer un numéro en cours de saisie pendant la mise à jour en direct
    if (document.activeElement?.closest?.(".oc-tel")) return;
    try { const d = await api("tableau"); setLive(true); if (d.v !== data.v) afficher(d); }
    catch (e) { setLive(false); }
  }

  board.parentElement.addEventListener("click", async ev => {
    const b = ev.target.closest("button[data-etat]");
    if (b) {
      const card = b.closest(".oc"), etat = b.dataset.etat;
      if (etat === "annulee" && !confirmer(b, "Confirmer l'annulation")) return;
      if (b.classList.contains("pay") && !confirmer(b, `Confirmer l'encaissement de ${fcfa(b.dataset.prix)}`)) return;
      if (b.textContent.includes("Annuler l'encaissement") && !confirmer(b, "Confirmer : pas encore encaissée")) return;
      card.classList.add("busy");
      const r = await api("etat", {id: card.dataset.id, etat});
      const num = esc(card.querySelector(".oc-top b").textContent);
      if (r.err) toast(esc(r.err), "err");
      else toast(`${num} → « ${esc(ETATS[etat][0])} »` + (r.wa === "envoye" ? " · client prévenu sur WhatsApp ✓" : r.wa === "a_faire" ? " · pensez à prévenir le client sur WhatsApp" : ""), "ok");
      afficher(r.tableau, false);
      const el = document.querySelector(`.oc[data-id="${card.dataset.id}"]`);
      el?.classList.add("flash");
      if (!r.err && el) showTab(el.closest(".col")?.dataset.col || "recue");
      return;
    }
    // « Prévenir le client sur WhatsApp » : WhatsApp s'ouvre, et l'étape est notée comme signalée
    const w = ev.target.closest("a[data-wa]");
    if (w) {
      const r = await api("wa_fait", {id: w.dataset.wa, etat: w.dataset.etat});
      if (r.tableau) afficher(r.tableau, false);
      return;
    }
    const te = ev.target.closest("button[data-tel-edit]");
    if (te) {
      const f = document.querySelector(`form[data-tel="${te.dataset.telEdit}"]`);
      if (f) { f.hidden = false; f.querySelector("input").focus(); }
      return;
    }
    const v = ev.target.closest("button[data-valider]");
    if (v) valider(v.dataset.valider);
  });

  // enregistrer le numéro WhatsApp d'un client sans compte
  board.parentElement.addEventListener("submit", async ev => {
    const f = ev.target.closest("form[data-tel]");
    if (!f) return;
    ev.preventDefault();
    const r = await api("tel", {id: f.dataset.tel, indicatif: f.indicatif.value, tel: f.tel.value});
    f.querySelector("input").blur();
    if (r.err) toast(esc(r.err), "err"); else toast("Numéro WhatsApp enregistré", "ok");
    if (r.tableau) afficher(r.tableau, false);
  });

  const vmsg = document.getElementById("vmsg");
  async function valider(numero) {
    const r = await api("valider", {numero});
    vmsg.className = "vmsg " + (r.ok ? "ok" : "err");
    vmsg.textContent = (r.ok || r.err) + (r.wa === "envoye" ? " Le client a été prévenu sur WhatsApp." : r.wa === "a_faire" ? " Pensez à prévenir le client sur WhatsApp (bouton sur la carte)." : "");
    afficher(r.tableau, false);
    if (r.id) {
      const el = document.querySelector(`.oc[data-id="${r.id}"]`);
      el?.classList.add("flash");
      if (r.ok) { showTab(el?.closest(".col")?.dataset.col || "recue"); el?.scrollIntoView({behavior: "smooth", block: "center"}); }
    }
  }
  document.getElementById("f-valider").addEventListener("submit", ev => {
    ev.preventDefault();
    const i = document.getElementById("i-numero");
    if (i.value.trim()) { valider(i.value.trim()); i.value = ""; }
  });

  // onglets (téléphone)
  function showTab(col) {
    document.querySelectorAll("#tabs button").forEach(b => b.setAttribute("aria-selected", b.dataset.col === col));
    board.querySelectorAll(".col").forEach(c => c.classList.toggle("on", c.dataset.col === col));
  }
  document.querySelectorAll("#tabs button").forEach(b => b.addEventListener("click", () => showTab(b.dataset.col)));

  afficher(data, false);
  window.PF_rafraichir = async () => { try { const d = await api("tableau"); afficher(d, false); } catch (e) {} };
  setInterval(() => { if (!document.hidden) rafraichir(); }, 4000);
  setInterval(() => { if (document.hidden) rafraichir(); }, 20000);
  setInterval(() => afficher(data, false), 60000); // « il y a x min »
  document.addEventListener("visibilitychange", () => { if (!document.hidden) rafraichir(); });
}

// =================== CATALOGUE ===================
const app = document.getElementById("cat-app");
if (app) {
  const init = JSON.parse(document.getElementById("cat-init").textContent);
  window.PF_BASE = "../";
  const STYLE = init.style;
  let cat = init.catalogue;
  const $ = id => document.getElementById(id);
  const form = $("pform"), list = $("plist"), msg = $("fmsg");
  let photo = null, styleEdit = null, filtreF = "", filtreM = "", filtreO = "", cherche = "", nbAff = 20;
  // Recherche sans tenir compte des accents ni des majuscules
  const plat = t => String(t || "").normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
  const COULEURS = init.couleurs;
  const fournDe = p => (cat.fournisseurs || []).find(f => f.id === p.fournisseur_id);
  const marqueDe = p => (cat.marques || []).find(m => m.id === p.marque_id);
  const pastille = f => f ? `<span class="pastille" style="background:${esc(f.couleur)}" title="${esc(f.nom)}"></span>` : `<span class="pastille vide" title="Fournisseur non indiqué"></span>`;

  // ----- liste -----
  function afficherListe(c) {
    cat = c;
    $("pcount").textContent = c.produits.length;
    // Résumé du stock et réglage « montres épuisées visibles »
    const enLigne = c.produits.filter(p => p.actif), ep = enLigne.filter(p => p.stock <= 0).length, der = enLigne.filter(p => p.stock === 1).length;
    $("stock-resume").innerHTML = ep ? `<b class="st-ep">${ep} épuisée${ep > 1 ? "s" : ""}</b>` : `<b class="st-ok">Aucune montre épuisée</b>`;
    $("stock-resume").innerHTML += der ? ` · ${der} dernière${der > 1 ? "s" : ""} pièce${der > 1 ? "s" : ""}` : "";
    $("epuisees-vis").checked = c.epuisees_visibles !== false;
    // Légende des pastilles (cliquer = n'afficher que ce fournisseur)
    const sans = c.produits.filter(p => p.actif && !p.fournisseur_id).length;
    $("fourn-legende").innerHTML = (c.fournisseurs || []).map(f => `<button type="button" class="leg${filtreF == f.id ? " on" : ""}" data-f="${f.id}">${pastille(f)}${esc(f.nom)} <em>${f.montres}</em></button>`).join("")
      + (sans ? `<button type="button" class="leg${filtreF === "0" ? " on" : ""}" data-f="0">${pastille(null)}Sans fournisseur <em>${sans}</em></button>` : "");
    choixFournisseurs();
    choixMarques();
    // Filtre par marque de la liste
    const sansM = c.produits.filter(p => p.actif && !p.marque_id).length;
    if ((c.marques || []).every(m => String(m.id) !== filtreM) && !(filtreM === "0" && sansM)) filtreM = "";
    $("p-marque").innerHTML = `<option value="">Toutes les marques</option>`
      + (c.marques || []).filter(m => m.montres).map(m => `<option value="${m.id}" ${filtreM == m.id ? "selected" : ""}>${esc(m.nom)} (${m.montres})</option>`).join("")
      + (sansM ? `<option value="0" ${filtreM === "0" ? "selected" : ""}>Sans marque (${sansM})</option>` : "");
    // Onglets : toutes les montres, ou seulement les épuisées (en ligne avec un stock à 0)
    const epuisee = p => p.actif && p.stock <= 0;
    $("o-toutes").textContent = c.produits.length;
    $("o-epuisees").textContent = c.produits.filter(epuisee).length;
    $("p-onglets").querySelectorAll("button").forEach(b => { const on = b.dataset.o === filtreO; b.classList.toggle("on", on); b.setAttribute("aria-selected", on); });
    const mots = plat(cherche).split(/\s+/).filter(Boolean);
    const tous = c.produits.filter(p => (filtreO !== "epuisees" || epuisee(p))
      && (filtreF === "" || String(p.fournisseur_id || 0) === filtreF)
      && (filtreM === "" || String(p.marque_id || 0) === filtreM)
      && mots.every(m => plat(`${p.nom} ${p.id} ${p.modele || ""} ${fournDe(p)?.nom || ""} ${marqueDe(p)?.nom || ""} ${p.cat_label}`).includes(m)));
    const vis = tous.slice(0, nbAff);
    $("p-plus").innerHTML = tous.length > nbAff
      ? `<button type="button" class="sbtn" id="p-plus-btn">Voir plus de montres</button><small>${nbAff} sur ${tous.length} montres affichées</small>` : "";
    list.innerHTML = (tous.length ? "" : `<p class="lead" style="margin:6px 0">${filtreO === "epuisees" && !cherche && filtreF === "" && filtreM === "" ? "Aucune montre épuisée : tout est en stock." : `Aucune montre ne correspond${cherche ? ` à « ${esc(cherche)} »` : " à ces filtres"}.`}</p>`) + vis.map(p => `
      <div class="prow${p.actif ? "" : " off"}" data-ref="${esc(p.id)}">
        <div class="th">${PF.pic(p)}${pastille(fournDe(p))}</div>
        <div><b>${esc(p.nom)}${p.actif ? "" : '<span class="pill">Retirée</span>'}</b>
          <span class="codes"><span class="code-pf">${esc(p.id)}</span>${p.modele ? `<span class="code-mod" title="Code modèle du fabricant">${esc(p.modele)}</span>` : ""}</span>
          <small>${marqueDe(p) ? esc(marqueDe(p).nom) + " · " : ""}${esc(p.cat_label)} · ${fcfa(p.prix)}${fournDe(p) ? " · " + esc(fournDe(p).nom) : ""}${p.prix_achat ? " · achat " + euros(p.prix_achat) : ""}</small>
          <span class="stk"><button class="sbtn mini" data-a="moins" aria-label="Retirer une pièce" ${p.stock <= 0 ? "disabled" : ""}>−</button>
            <em class="${p.stock <= 0 ? "st-ep" : p.stock === 1 ? "st-der" : "st-ok"}">${p.stock <= 0 ? "Épuisée" : p.stock === 1 ? "Dernière pièce" : p.stock + " en stock"}</em>
            <button class="sbtn mini" data-a="plus" aria-label="Ajouter une pièce">+</button></span></div>
        <div class="acts">
          <button class="sbtn" data-a="modifier">Modifier</button>
          ${p.actif ? `<button class="sbtn" data-a="retirer">Retirer du catalogue</button>`
                    : `<button class="sbtn" data-a="remettre">Remettre en ligne</button><button class="sbtn red" data-a="supprimer">Supprimer</button>`}
        </div>
      </div>`).join("");
  }
  $("fourn-legende").addEventListener("click", ev => {
    const b = ev.target.closest("button[data-f]"); if (!b) return;
    filtreF = filtreF === b.dataset.f ? "" : b.dataset.f;
    nbAff = 20;
    afficherListe(cat);
  });
  $("p-onglets").addEventListener("click", ev => {
    const b = ev.target.closest("button[data-o]"); if (!b) return;
    filtreO = b.dataset.o; nbAff = 20; afficherListe(cat);
  });
  $("p-cherche").addEventListener("input", e => { cherche = e.target.value; nbAff = 20; afficherListe(cat); });
  $("p-marque").addEventListener("change", e => { filtreM = e.target.value; nbAff = 20; afficherListe(cat); });

  // ----- marque (filtre du site) -----
  const cleM = t => plat(t).replace(/[\s'_-]+/g, "");
  let marqueTouchee = false;   // la marque a été choisie à la main : on ne la devine plus d'après le nom
  function choixMarques() {
    const s = $("i-marque"), actuel = s.value;
    s.innerHTML = `<option value="">Choisir la marque…</option>`
      + (cat.marques || []).map(m => `<option value="${m.id}">${esc(m.nom)} (${m.montres})</option>`).join("")
      + `<option value="nouvelle">+ Nouvelle marque…</option>`;
    s.value = [...s.options].some(o => o.value === actuel) ? actuel : "";
  }
  function noteMarque() {
    const nouv = $("i-marque").value === "nouvelle", n = $("marque-note");
    $("marque-nouv").hidden = !nouv;
    const t = form.marque_nom.value.trim();
    if (!nouv || t.length < 2) { n.hidden = true; return; }
    const ex = (cat.marques || []).find(m => cleM(m.nom) === cleM(t));
    // marques proches (« Casio » → Casio Collection, Casio Vintage) : on les propose, sans empêcher la création
    const proches = ex ? [] : (cat.marques || []).filter(m => cleM(m.nom).startsWith(cleM(t)) || cleM(t).startsWith(cleM(m.nom)));
    n.hidden = false;
    n.className = "marque-note " + (ex || proches.length ? "info" : "ok");
    n.innerHTML = ex
      ? `ℹ <b>${esc(ex.nom)}</b> existe déjà (${ex.montres} montre${ex.montres > 1 ? "s" : ""}). La montre sera rangée dedans, sans créer de doublon. <button type="button" class="lien" data-m="${ex.id}">Choisir ${esc(ex.nom)} dans la liste</button>`
      : proches.length
      ? `ℹ Vous cherchez peut-être : ${proches.map(m => `<button type="button" class="lien" data-m="${m.id}">${esc(m.nom)}</button>`).join(" · ")}. Sinon, la marque <b>${esc(t)}</b> sera créée en enregistrant la montre.`
      : `✓ La marque <b>${esc(t)}</b> sera créée en enregistrant la montre. Sa pastille apparaîtra sur le site.`;
  }
  // Nouvelle montre : la marque est devinée d'après le nom tant qu'on ne l'a pas choisie soi-même
  function devinerMarque() {
    if (marqueTouchee || form.ref.value) return;
    const nom = " " + plat(form.nom.value).replace(/[^a-z0-9]+/g, " ") + " ";
    const m = [...(cat.marques || [])].sort((a, b) => b.nom.length - a.nom.length)
      .find(m => plat(m.nom).split(/[^a-z0-9]+/).filter(Boolean).every(w => nom.includes(" " + w + " ")));
    $("i-marque").value = m ? String(m.id) : "";
    noteMarque();
  }
  $("i-marque").addEventListener("change", () => { marqueTouchee = true; noteMarque(); if ($("i-marque").value === "nouvelle") form.marque_nom.focus(); });
  form.marque_nom.addEventListener("input", noteMarque);
  form.nom.addEventListener("input", devinerMarque);
  $("marque-note").addEventListener("click", ev => {
    const b = ev.target.closest("button[data-m]"); if (!b) return;
    $("i-marque").value = b.dataset.m; marqueTouchee = true; form.marque_nom.value = ""; noteMarque();
  });
  $("p-plus").addEventListener("click", ev => {
    if (!ev.target.closest("#p-plus-btn")) return;
    nbAff += 20; afficherListe(cat);
  });

  // ----- fournisseur et prix d'achat -----
  const euros = n => Number(n).toLocaleString("fr-FR", {minimumFractionDigits: 2, maximumFractionDigits: 2}) + " €";
  const fraisDe = a => Math.round((a * 0.16 + 3) * 100) / 100;
  const venteDe = a => Math.round((a * 2 + fraisDe(a)) * 100) / 100;
  const fcfaDe = a => Math.round(venteDe(a) * 655.957 / 1000) * 1000;
  function choixFournisseurs() {
    const actuel = (form.querySelector("input[name=fournisseur]:checked") || {}).value || "";
    $("fourn-chips").innerHTML = (cat.fournisseurs || []).map(f =>
      `<label><input type="radio" name="fournisseur" value="${f.id}" ${actuel == f.id ? "checked" : ""}>${pastille(f)}${esc(f.nom)}</label>`).join("")
      + `<label><input type="radio" name="fournisseur" value="nouveau" ${actuel === "nouveau" ? "checked" : ""}>+ Nouveau fournisseur</label>`;
    const prises = (cat.fournisseurs || []).map(f => f.couleur.toUpperCase());
    const choisie = form.fournisseur_couleur.value.toUpperCase();
    $("fourn-sw").innerHTML = Object.entries(COULEURS).map(([c, n]) => prises.includes(c)
        ? `<button type="button" class="sw pris" style="background:${c}" title="${n} : déjà prise" aria-label="${n}, déjà prise" data-c="${c}"></button>`
        : `<button type="button" class="sw${choisie === c ? " on" : ""}" style="background:${c}" title="${n}" aria-label="${n}" data-c="${c}"></button>`).join("")
      + `<label class="sw-perso" title="Autre couleur"><input type="color" id="sw-perso" value="${choisie && !COULEURS[choisie] ? choisie.toLowerCase() : "#00a0b0"}"> Autre</label>`;
    $("fourn-nouv").hidden = actuel !== "nouveau";
  }
  function calcPrix() {
    const a = parseFloat(form.prix_achat.value.replace(/\s|€/g, "").replace(",", "."));
    $("calc-prix").innerHTML = a > 0
      ? `Prix sur le site : <b>${fcfaDe(a).toLocaleString("fr-FR")} FCFA</b> <span>(vente ${euros(venteDe(a))} = achat ${euros(a)} + frais ${euros(fraisDe(a))} + marge ${euros(a)})</span>`
      : `Prix sur le site : calculé avec la formule dès que vous indiquez le prix d'achat.`;
    return a > 0 ? a : 0;
  }
  form.prix_achat.addEventListener("input", calcPrix);

  // Un code modèle tapé dans le nom serait visible sur le site : on propose de le ranger dans « Code modèle »
  const codeDans = nom => {
    const m = /(?<![\w\/-])([A-Z0-9][A-Z0-9\/.-]*\d[A-Z0-9\/.-]*)(?![\w\/-])/u.exec(nom);
    return m && m[1].length >= 5 ? m[1] : null;
  };
  function verifCode() {
    const code = codeDans(form.nom.value), h = $("hint-code");
    h.hidden = !code;
    if (code) h.innerHTML = `Ce nom contient un code modèle : <b>${esc(code)}</b>. Il serait visible sur le site.
      <button type="button" class="sbtn mini" id="hint-code-btn">Le déplacer dans « Code modèle »</button>`;
  }
  form.nom.addEventListener("input", verifCode);
  $("hint-code").addEventListener("click", ev => {
    if (!ev.target.closest("#hint-code-btn")) return;
    const code = codeDans(form.nom.value); if (!code) return;
    form.nom.value = form.nom.value.replace(code, "").replace(/\s+/g, " ").replace(/\s+([,–])/g, "$1")
      .replace(/–\s*–/g, "–").replace(/(\S)–/g, "$1 –").replace(/^[\s–-]+|[\s–-]+$/g, "");
    if (!form.modele.value.trim()) form.modele.value = code;
    verifCode(); apercu(); form.modele.focus();
  });
  // Lien chez le fournisseur : vérifié pendant qu'on tape, selon le fournisseur choisi (le serveur revérifie)
  function verifLien() {
    const v = form.lien_fourn.value.trim(), m = $("lien-msg");
    const fid = (form.querySelector("input[name=fournisseur]:checked") || {}).value || "";
    const f = (cat.fournisseurs || []).find(x => String(x.id) === fid);
    form.lien_fourn.placeholder = `Coller le lien de la montre chez ${f ? f.nom : "le fournisseur"}…`;
    const dire = (t, c = "") => { m.textContent = t; m.className = "lien-msg" + (c ? " " + c : ""); };
    if (!v) return dire(form.ref.value ? "" : "Sans lien, la montre ira dans Fournisseurs → Liens manquants.");
    let u; try { u = new URL(v); } catch (e) { return dire("Ce n'est pas une adresse web.", "ko"); }
    if (u.protocol !== "https:") return dire("Le lien doit commencer par https://", "ko");
    if (u.pathname.length < 2) return dire("Colle la page de la montre, pas la page d'accueil.", "ko");
    if (f && f.site) {
      const d = new URL(f.site).hostname.replace(/^www\./, ""), h = u.hostname.replace(/^www\./, "");
      if (h !== d && !h.endsWith("." + d)) return dire(`Ce lien n'est pas sur le site de ${f.nom} (${d}).`, "ko");
    }
    dire(f ? `Lien ${f.nom} correct : la montre sera surveillée dès la nuit suivante.` : "Lien enregistré avec la montre.", "ok");
  }
  form.lien_fourn.addEventListener("input", verifLien);
  $("fourn-chips").addEventListener("change", () => { $("fourn-nouv").hidden = form.fournisseur.value !== "nouveau"; verifLien(); });
  $("fourn-sw").addEventListener("click", ev => {
    const b = ev.target.closest("button.sw"); if (!b) return;
    if (b.classList.contains("pris")) { toast("Cette couleur est déjà prise par un autre fournisseur : choisissez-en une autre.", "err"); return; }
    form.fournisseur_couleur.value = b.dataset.c;
    $("fourn-sw").querySelectorAll(".sw").forEach(x => x.classList.toggle("on", x === b));
  });
  $("fourn-sw").addEventListener("input", ev => {
    if (ev.target.id !== "sw-perso") return;
    form.fournisseur_couleur.value = ev.target.value.toUpperCase();
    $("fourn-sw").querySelectorAll(".sw").forEach(x => x.classList.remove("on"));
  });

  list.addEventListener("click", async ev => {
    const b = ev.target.closest("button[data-a]"); if (!b) return;
    const row = b.closest(".prow"), ref = row.dataset.ref, p = cat.produits.find(x => x.id === ref);
    if (b.dataset.a === "modifier") return remplir(p);
    if (b.dataset.a === "plus" || b.dataset.a === "moins") {
      row.classList.add("busy");
      const r = await api("stock", {ref, delta: b.dataset.a === "plus" ? 1 : -1});
      if (r.err) toast(esc(r.err), "err");
      return afficherListe(r);
    }
    if (b.dataset.a === "supprimer" && !confirmer(b, "Confirmer la suppression")) return;
    row.classList.add("busy");
    const r = b.dataset.a === "supprimer" ? await api("produit_supprimer", {ref}) : await api("produit_actif", {ref, actif: b.dataset.a === "remettre" ? 1 : 0});
    if (r.err) toast(esc(r.err), "err");
    else toast({retirer: `« ${esc(p.nom)} » est retirée : elle n'apparaît plus sur le site.`, remettre: `« ${esc(p.nom)} » est de retour dans la collection.`, supprimer: `« ${esc(p.nom)} » est supprimée.`}[b.dataset.a], "ok");
    afficherListe(r);
  });

  // ----- formulaire (ajout / modification) -----
  const choixCat = () => (form.querySelector("input[name=cat]:checked") || {}).value || "homme";
  function apercu() {
    const c = choixCat();
    const style = styleEdit && !styleEdit.duo ? styleEdit : (STYLE[c] || STYLE.homme);
    const p = Object.assign({}, style, {
      id: form.ref.value || "PF-NEW", cat: c,
      nom: form.nom.value.trim() || "Nom de la montre",
      prix: (a => a ? fcfaDe(a) : 0)(calcPrix()),
      desc: form.description.value.trim(), badge: form.badge.value.trim(),
      img: $("i-sans")?.checked ? null : photo
    });
    $("apercu").innerHTML = PF.carte(p);
  }
  function remplir(p) {
    form.reset(); $("hint-code").hidden = true; msg.textContent = ""; msg.className = "vmsg";
    form.ref.value = p ? p.id : "";
    $("ftitre").textContent = p ? `Modifier « ${p.nom} »` : "Ajouter une montre";
    $("fbtn").textContent = p ? "Enregistrer les modifications" : "Ajouter au catalogue";
    $("fannuler").hidden = !p;
    $("sans-wrap").hidden = !(p && p.img);
    form.fournisseur_couleur.value = "";
    choixFournisseurs();
    if (p && p.fournisseur_id) { const r = form.querySelector(`input[name=fournisseur][value="${p.fournisseur_id}"]`); if (r) r.checked = true; }
    $("fourn-nouv").hidden = true;
    choixMarques();
    $("i-marque").value = p && p.marque_id ? String(p.marque_id) : "";
    marqueTouchee = !!p; noteMarque();
    calcPrix();
    photo = p ? p.img : null;
    styleEdit = p && !p.img ? (({caseC, dial, strap, hand, small, links, square, chrono, duo}) => ({caseC, dial, strap, hand, small, links, square, chrono, duo}))(p) : null;
    if (p) {
      form.nom.value = p.nom; form.description.value = p.desc || ""; form.badge.value = p.badge || ""; form.stock.value = p.stock ?? 1;
      form.querySelector(`input[name=cat][value="${p.cat}"]`).checked = true;
      form.prix_achat.value = p.prix_achat ? String(p.prix_achat).replace(".", ",") : "";
      form.modele.value = p.modele || "";
      form.lien_fourn.value = p.lien_fourn || "";
      verifCode();
      form.scrollIntoView({behavior: "smooth", block: "start"});
    }
    verifLien(); apercu();
  }
  $("fannuler").addEventListener("click", () => remplir(null));
  $("i-photo").addEventListener("change", () => {
    const f = $("i-photo").files[0];
    if (!f) { apercu(); return; }
    const r = new FileReader(); r.onload = () => { photo = r.result; apercu(); }; r.readAsDataURL(f);
  });
  form.addEventListener("input", apercu);
  form.addEventListener("change", apercu);
  form.addEventListener("submit", async ev => {
    ev.preventDefault();
    const btn = $("fbtn"); btn.disabled = true; const txt = btn.textContent; btn.textContent = "Enregistrement…";
    try {
      const r = await api("", new FormData(form), "catalogue.php");
      if (r.err) { msg.className = "vmsg err"; msg.innerHTML = r.err.map(esc).join("<br>"); }
      else {
        toast(esc(r.ok) + ` <a href="../index.php?depuis=catalogue#collection">Voir dans la collection ↗</a>`, "ok");
        afficherListe(r.catalogue);
        remplir(null);
        list.querySelector(`.prow[data-ref="${r.ref}"]`)?.classList.add("flash");
      }
    } catch (e) {
      if (e.message === "session") return;
      const s = e.status;
      msg.className = "vmsg err";
      msg.textContent = s === 413 ? "La photo est trop lourde pour le serveur. Essayez une photo plus légère (moins de 2 Mo)."
        : s === 403 || s === 406 || s === 429 || s === 503 ? `Le serveur de l'hébergeur a bloqué l'envoi (code ${s}) : trop d'envois rapprochés. Attendez 5 à 10 minutes, puis réessayez. La montre n'a pas été enregistrée.`
        : s ? `Le serveur a refusé l'enregistrement (code ${s}). La montre n'a pas été enregistrée : réessayez dans quelques minutes.`
        : "La connexion a été coupée pendant l'envoi. La montre n'a peut-être pas été enregistrée : vérifiez la liste avant de recommencer.";
    } finally { btn.disabled = false; if (btn.textContent === "Enregistrement…") btn.textContent = txt; }
  });

  $("epuisees-vis").addEventListener("change", async e => {
    const r = await api("reglage_epuisees", {visibles: e.target.checked ? 1 : 0});
    toast(e.target.checked ? "Les montres épuisées restent visibles sur le site, avec la mention « Épuisée »." : "Les montres épuisées sont masquées du site.", "ok");
    afficherListe(r);
  });
  afficherListe(cat);
  remplir(null);
  // Ouverture depuis Fournisseurs (« Fiche complète ») : catalogue.php?fiche=PF-26 ouvre directement la fiche de la montre
  const fiche = new URLSearchParams(location.search).get("fiche"), pFiche = fiche && cat.produits.find(x => x.id === fiche);
  if (pFiche) { remplir(pFiche); form.scrollIntoView({block: "start"}); history.replaceState(null, "", location.pathname); }
  window.PF_rafraichir = async () => { try { afficherListe(await api("catalogue")); } catch (e) {} };
  setInterval(async () => {
    if (document.hidden) return;
    try { const r = await api("catalogue"); if (r.v !== cat.v) afficherListe(r); } catch (e) {}
  }, 8000);
}

// =================== FIL D'ACTIVITÉ (à droite) ===================
// Groupes repliables : 24 h (moments de la journée), semaines, mois, années.
const feed = document.getElementById("feed");
if (feed) {
  const list = document.getElementById("flist"), more = document.getElementById("fmore");
  const btn = document.getElementById("feedbtn"), badge = document.getElementById("feedn");
  const COUL = {valide: "#f0c9a4", restauree: "#f0c9a4", payee: "#ffd08a", traitement: "#c8a6ff", tel: "#25d366", expedition: "#a9c4ff", terminee: "#7be0a4", annulee: "#ff8a7a",
    retour: "#c9b8a4", ajoutee: "#c8a6ff", modifiee: "#d9d2e2", retiree: "#ffb37a", remise: "#7be0a4", supprimee: "#ff8a7a", epuisee: "#ff8a7a", stock: "#f0c9a4"};
  const JOURS = ["dim.", "lun.", "mar.", "mer.", "jeu.", "ven.", "sam."];
  const MOIS = ["janv.", "févr.", "mars", "avr.", "mai", "juin", "juil.", "août", "sept.", "oct.", "nov.", "déc."];
  let mode = "24h", type = "", moi = "", top = 0, gv = "", groupes = [];
  const ouverts = new Set(), contenus = {}, finis = {};
  let neufs = new Set();
  try { mode = localStorage.getItem("pf-periode") || "24h"; } catch (e) {}
  if (!["24h", "semaine", "mois", "annee"].includes(mode)) mode = "24h";
  more.hidden = true;

  const heure = q => {
    const d = new Date(q.replace(" ", "T")), hm = q.slice(11, 16);
    if (mode === "24h") return hm;
    if (mode === "semaine") return `${JOURS.at(d.getDay())} ${hm}`;
    return `${d.getDate()} ${MOIS.at(d.getMonth())}${mode === "annee" ? "" : " · " + hm}`;
  };
  const ligne = i => `<div class="fit${neufs.has(i.id) ? " nouveau" : ""}" data-hid="${i.id}"${i.cible ? ` data-cible="${esc(i.cible)}" title="Voir ${esc(i.cible)}"` : ""}>
      <span class="fd" style="background:${COUL[i.action] || "#8a8494"}"></span>
      <div><b class="${i.admin === moi ? "me" : ""}">${esc(i.admin)}${i.admin === moi ? " (toi)" : ""}</b> ${esc(i.texte)}<time>${heure(i.quand)}</time></div></div>`;

  function corps(g) {
    const items = contenus[g.cle];
    if (!items) return `<p class="fempty">Chargement…</p>`;
    return (g.bilan.length ? `<div class="fbil">${g.bilan.map(b => `<span>${esc(b)}</span>`).join("")}</div>` : "")
      + `<div class="fitems">${items.map(ligne).join("")}</div>`
      + (finis[g.cle] ? "" : `<button type="button" class="fmore2" data-plus="${esc(g.cle)}">Voir plus</button>`);
  }
  function dessiner() {
    if (!groupes.length) {
      list.innerHTML = `<p class="fempty">${mode === "24h" ? "Rien ces dernières 24 heures." : "Aucune action pour l'instant."}</p>`;
      return;
    }
    list.innerHTML = groupes.map(g => {
      const o = ouverts.has(g.cle);
      return `<div class="fg${o ? " open" : ""}" data-cle="${esc(g.cle)}">
        <button type="button" class="fgh" aria-expanded="${o}">
          <span><b>${esc(g.titre)}</b>${g.sous ? `<small>${esc(g.sous)}</small>` : ""}</span>
          <em>${g.n} action${g.n > 1 ? "s" : ""} <i>${o ? "▾" : "▸"}</i></em></button>
        ${o ? `<div class="fgb">${corps(g)}</div>` : ""}</div>`;
    }).join("");
  }
  const q = (action, extra = "") => api(`${action}&mode=${mode}&type=${type}${extra}`);

  async function chargerItems(cle, plus = false) {
    const avant = plus && contenus[cle]?.length ? "&avant=" + contenus[cle].at(-1).id : "";
    const r = await q("histo_items", `&cle=${encodeURIComponent(cle)}${avant}`);
    contenus[cle] = plus ? (contenus[cle] || []).concat(r.items) : r.items;
    finis[cle] = r.items.length < 50;
  }
  async function charger(garder = false) {
    const r = await q("histo_groupes");
    moi = r.moi; top = Math.max(top, r.top);
    if (garder && r.v === gv) return false;
    gv = r.v; groupes = r.groupes;
    if (!garder) { ouverts.clear(); for (const k in contenus) delete contenus[k]; }
    if (groupes.length && !ouverts.size) ouverts.add(groupes[0].cle);      // le groupe le plus récent est ouvert
    for (const c of [...ouverts]) if (groupes.some(g => g.cle === c)) await chargerItems(c); else ouverts.delete(c);
    dessiner();
    return true;
  }

  // nouveautés : pastille + mise à jour en direct
  let vu = 0;
  const cle = () => "pf-vu-" + moi;
  const ouvertFeed = () => feed.classList.contains("open") || matchMedia("(min-width:1280px)").matches;
  async function suivre(premier = false) {
    try {
      const r = await api("historique&apres=" + top);
      if (premier) {
        let deja = null; try { deja = localStorage.getItem(cle()); } catch (e) {}
        vu = deja === null ? top : Number(deja) || 0;
        if (deja === null) try { localStorage.setItem(cle(), vu); } catch (e) {}
      }
      if (r.items.length) {
        top = Math.max(top, r.items[0].id);
        neufs = new Set(r.items.filter(i => i.admin !== moi).map(i => i.id));
        await charger(true);
        compter(r.items);
      }
    } catch (e) {}
  }
  let attente = 0;
  function compter(items = []) {
    attente += items.filter(i => i.admin !== moi && i.id > vu).length;
    badge.hidden = !attente; badge.textContent = attente;
    if (ouvertFeed() && !document.hidden) { vu = top; attente = 0; badge.hidden = true; try { localStorage.setItem(cle(), vu); } catch (e) {} }
  }

  // ouvrir / fermer un groupe, voir plus
  list.addEventListener("click", async ev => {
    const h = ev.target.closest(".fgh");
    if (h) {
      const c = h.parentElement.dataset.cle;
      if (ouverts.has(c)) ouverts.delete(c); else { ouverts.add(c); dessiner(); if (!contenus[c]) await chargerItems(c); }
      dessiner(); return;
    }
    const p = ev.target.closest("[data-plus]");
    if (p) { p.textContent = "Chargement…"; await chargerItems(p.dataset.plus, true); dessiner(); return; }
    const it = ev.target.closest(".fit[data-cible]"); if (!it) return;
    const c = it.dataset.cible;
    const cible = c.startsWith("CMD-")
      ? [...document.querySelectorAll(".oc")].find(o => o.querySelector(".oc-top b")?.textContent === c)
      : document.querySelector(`.prow[data-ref="${c}"]`);
    if (cible) {
      const col = cible.closest(".col");
      if (col && !col.classList.contains("on")) document.querySelector(`#tabs button[data-col="${col.dataset.col}"]`)?.click();
      const det = cible.closest("details"); if (det && !det.open) det.open = true;
      if (!matchMedia("(min-width:1280px)").matches) feed.classList.remove("open");
      cible.scrollIntoView({behavior: "smooth", block: "center"});
      cible.classList.remove("flash"); void cible.offsetWidth; cible.classList.add("flash");
    } else if (c.startsWith("CMD-") && !document.getElementById("board")) location.href = "index.php";
    else if (!c.startsWith("CMD-") && !document.getElementById("plist")) location.href = "catalogue.php";
  });

  // période et filtre
  const boutonsP = feed.querySelectorAll(".fp button");
  const marquerP = () => boutonsP.forEach(x => x.setAttribute("aria-pressed", x.dataset.p === mode));
  boutonsP.forEach(b => b.addEventListener("click", () => {
    mode = b.dataset.p; marquerP(); neufs = new Set();
    try { localStorage.setItem("pf-periode", mode); } catch (e) {}
    list.innerHTML = `<p class="fempty">Chargement…</p>`; charger();
  }));
  feed.querySelectorAll(".ff button").forEach(b => b.addEventListener("click", () => {
    type = b.dataset.t; neufs = new Set();
    feed.querySelectorAll(".ff button").forEach(x => x.setAttribute("aria-pressed", x === b));
    list.innerHTML = `<p class="fempty">Chargement…</p>`; charger();
  }));
  marquerP();

  btn.addEventListener("click", () => { feed.classList.add("open"); compter(); });
  document.getElementById("fclose").addEventListener("click", () => feed.classList.remove("open"));
  document.addEventListener("keydown", e => { if (e.key === "Escape") feed.classList.remove("open"); });
  document.addEventListener("visibilitychange", () => { if (!document.hidden) { suivre(); compter(); } });
  // « ce soir », « il y a… » : on rafraîchit les titres de temps en temps
  setInterval(() => { if (!document.hidden && mode === "24h") charger(true); }, 120000);

  charger().then(() => suivre(true));
  setInterval(() => { if (!document.hidden) suivre(); }, 4000);
}

// =================== APPLICATION : service worker ===================
if ("serviceWorker" in navigator) {
  navigator.serviceWorker.register("sw.js").catch(() => {});
  navigator.serviceWorker.addEventListener("message", async e => {
    const m = e.data || {};
    if (m.type === "aller") { location.href = m.url; return; }
    if (m.type === "voir") {
      if (window.PF_rafraichir) await window.PF_rafraichir();
      allumerDepuis(new URL(m.url));
    }
  });
}

// =================== OUVERTURE DEPUIS UNE NOTIFICATION : doré pendant 6 s ===================
const attendre = (f, ms = 4000) => new Promise(ok => {
  const t0 = Date.now();
  const k = () => { const r = f(); if (r || Date.now() - t0 > ms) ok(r); else setTimeout(k, 120); };
  k();
});
function briller(el) {
  el.classList.remove("notif-flash"); void el.offsetWidth; el.classList.add("notif-flash");
  setTimeout(() => el.classList.remove("notif-flash"), 6100);
}
async function allumerDepuis(u) {
  const voir = (u.searchParams.get("voir") || "").split(",").map(x => x.trim()).filter(Boolean).slice(0, 20);
  const fil = u.searchParams.get("fil");
  const trouves = [];
  for (const c of voir) {
    const el = await attendre(() => c.startsWith("CMD-")
      ? [...document.querySelectorAll(".oc")].find(o => o.querySelector(".oc-top b")?.textContent === c)
      : document.querySelector(`.prow[data-ref="${CSS.escape(c)}"]`), trouves.length ? 300 : 4000);
    if (!el) continue;
    const col = el.closest(".col");
    if (col && !col.classList.contains("on")) document.querySelector(`#tabs button[data-col="${col.dataset.col}"]`)?.click();
    const det = el.closest("details"); if (det && !det.open) det.open = true;
    trouves.push(el);
  }
  // la ligne correspondante dans le fil d'activité brille aussi
  const lignes = [...document.querySelectorAll(".fit[data-cible]")].filter(l => voir.includes(l.dataset.cible));
  if (fil) {
    const l = await attendre(() => document.querySelector(`.fit[data-hid="${CSS.escape(fil)}"]`));
    if (l) { lignes.push(l); document.getElementById("feed")?.classList.add("open"); }
  }
  if (trouves.length) {
    trouves[0].scrollIntoView({behavior: "smooth", block: "center"});
    trouves.forEach(briller);
  } else if (lignes.length) lignes[0].scrollIntoView({behavior: "smooth", block: "center"});
  else if (voir.length) toast("Cet élément n'est plus affiché ici : regarde le fil d'activité.", "info");
  lignes.forEach(briller);
  if (voir.length || fil) history.replaceState(null, "", location.pathname);
}
if (/[?&](voir|fil)=/.test(location.search)) allumerDepuis(new URL(location.href));

// =================== PAGE « APPLICATION » ===================
const appPage = document.getElementById("app-page");
if (appPage) {
  const $ = id => document.getElementById(id);
  const ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
  const installee = matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;
  let invite = null;

  // --- installation ---
  const etatInst = $("inst-etat");
  function majInstall() {
    if (installee) { etatInst.textContent = "Tu utilises déjà l'application installée."; etatInst.className = "app-etat ok"; return; }
    if (invite) { etatInst.textContent = "Ton appareil peut installer PF Admin en un clic."; $("inst-android").hidden = false; $("inst-autre").hidden = true; return; }
    if (ios) { etatInst.textContent = "Sur iPhone, l'installation se fait depuis Safari :"; $("inst-ios").hidden = false; return; }
    etatInst.textContent = "Pour installer PF Admin :"; $("inst-autre").hidden = false;
  }
  addEventListener("beforeinstallprompt", e => { e.preventDefault(); invite = e; majInstall(); });
  addEventListener("appinstalled", () => { etatInst.textContent = "PF Admin est installée sur l'écran d'accueil."; etatInst.className = "app-etat ok"; $("inst-android").hidden = true; });
  $("inst-btn").addEventListener("click", async () => { if (!invite) return; invite.prompt(); await invite.userChoice; invite = null; majInstall(); });
  majInstall();

  // --- notifications ---
  const etat = $("notif-etat"), on = $("notif-on"), off = $("notif-off"), test = $("notif-test"), prefs = $("prefs");
  const boites = {commandes: $("p-commandes"), catalogue: $("p-catalogue"), fournisseurs: $("p-fournisseurs"), calme: $("p-calme")};
  const b64 = s => { const p = "=".repeat((4 - s.length % 4) % 4), r = atob((s + p).replace(/-/g, "+").replace(/_/g, "/")); return Uint8Array.from(r, c => c.charCodeAt(0)); };
  const enc = buf => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
  const message = (t, cls = "") => { etat.textContent = t; etat.className = "app-etat " + cls; };
  let abo = null;

  async function majNotif() {
    on.hidden = off.hidden = test.hidden = true;
    if (!("serviceWorker" in navigator) || !("PushManager" in window) || !("Notification" in window)) {
      message(ios && !installee ? "Sur iPhone, installe d'abord l'application (étape 1), puis ouvre-la depuis l'écran d'accueil." : "Cet appareil ou ce navigateur ne gère pas les notifications.", "err");
      prefs.classList.add("off"); return;
    }
    if (!isSecureContext) { message("Les notifications demandent un site en HTTPS. Elles marcheront une fois le site en ligne.", "err"); prefs.classList.add("off"); return; }
    if (Notification.permission === "denied") { message("Les notifications sont bloquées pour ce site. Autorise-les dans les réglages du navigateur, puis recharge la page.", "err"); prefs.classList.add("off"); return; }
    const reg = await navigator.serviceWorker.ready;
    abo = await reg.pushManager.getSubscription();
    if (abo) { message("Activées sur cet appareil.", "ok"); off.hidden = test.hidden = false; prefs.classList.remove("off"); }
    else { message("Pas encore activées sur cet appareil."); on.hidden = false; prefs.classList.add("off"); }
    listeAppareils();
  }
  const valeursPrefs = () => ({commandes: boites.commandes.checked ? 1 : 0, catalogue: boites.catalogue.checked ? 1 : 0, fournisseurs: boites.fournisseurs.checked ? 1 : 0, calme: boites.calme.checked ? 1 : 0});

  on.addEventListener("click", async () => {
    on.disabled = true;
    try {
      const perm = await Notification.requestPermission();
      if (perm !== "granted") { message("Tu n'as pas autorisé les notifications.", "err"); return; }
      const k = await api("push_cle");
      if (k.err) { message(k.err, "err"); return; }
      const reg = await navigator.serviceWorker.ready;
      abo = await reg.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: b64(k.cle)});
      const j = abo.toJSON();
      const r = await api("push_abonner", {endpoint: j.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth, ...valeursPrefs()});
      if (r.err) message(r.err, "err"); else toast("Notifications activées sur cet appareil.", "ok");
    } catch (e) { message("L'activation a échoué : " + (e.message || e), "err"); }
    finally { on.disabled = false; majNotif(); }
  });
  off.addEventListener("click", async () => {
    if (!abo) return;
    await api("push_desabonner", {endpoint: abo.endpoint});
    await abo.unsubscribe().catch(() => {});
    toast("Notifications désactivées sur cet appareil.", "ok"); majNotif();
  });
  test.addEventListener("click", async () => {
    if (!abo) return;
    const r = await api("push_test", {endpoint: abo.endpoint});
    toast(r.err ? esc(r.err) : "Notification de test envoyée.", r.err ? "err" : "ok");
  });
  Object.values(boites).forEach(b => b.addEventListener("change", async () => {
    if (abo) { await api("push_prefs", {endpoint: abo.endpoint, ...valeursPrefs()}); toast("Réglage enregistré.", "ok"); }
  }));

  async function listeAppareils() {
    const r = await api("push_liste");
    const box = $("appareils");
    const moiHash = abo ? await crypto.subtle.digest("SHA-256", new TextEncoder().encode(abo.endpoint)).then(b => [...new Uint8Array(b)].map(x => x.toString(16).padStart(2, "0")).join("")).catch(() => "") : "";
    const cet = r.appareils.find(a => a.endpoint_hash === moiHash);
    if (cet) { boites.commandes.checked = !!+cet.pref_commandes; boites.catalogue.checked = !!+cet.pref_catalogue; boites.fournisseurs.checked = !!+(cet.pref_fournisseurs ?? 1); boites.calme.checked = !!+cet.calme; }
    box.innerHTML = r.appareils.length ? r.appareils.map(a => `<div class="li"><div><b>${esc(a.appareil || "Appareil")}</b>${a.endpoint_hash === moiHash ? ' <small>(cet appareil)</small>' : ""}<br>
      <small>depuis le ${esc(a.cree_le.slice(8, 10) + "/" + a.cree_le.slice(5, 7) + "/" + a.cree_le.slice(0, 4))}</small></div>
      <button type="button" class="sbtn" data-retirer="${a.id}">Retirer</button></div>`).join("")
      : `<p style="color:var(--soft);margin:0">Aucun appareil pour l'instant.</p>`;
  }
  $("appareils").addEventListener("click", async e => {
    const b = e.target.closest("[data-retirer]"); if (!b) return;
    await api("push_desabonner", {id: b.dataset.retirer}); toast("Appareil retiré.", "ok"); majNotif();
  });
  majNotif();
}
}

// =================== SÉCURITÉ : impression des codes de secours ===================
document.querySelector("[data-imprimer]")?.addEventListener("click", () => window.print());
// code à 6 chiffres : on garde seulement les chiffres pendant la saisie (pas pour les codes de secours)
document.querySelectorAll('input.code-2fa[inputmode="numeric"]').forEach(i => i.addEventListener("input", () => { i.value = i.value.replace(/\D/g, "").slice(0, 6); }));
