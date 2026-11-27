// Champs mot de passe de l'admin : bouton « œil » (afficher / masquer)
// et, à la création d'un mot de passe, les règles cochées en direct.
{
const oeil = `<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>`;
const ferme = `<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M3 3l18 18M10.6 5.1A10.6 10.6 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.8 8.4 2 12 2 12s3.6 7 10 7a9.9 9.9 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>`;

document.querySelectorAll('input[type="password"]').forEach(champ => {
  const boite = document.createElement("span");
  boite.className = "mdp-champ";
  champ.parentNode.insertBefore(boite, champ);
  boite.appendChild(champ);
  const b = document.createElement("button");
  b.type = "button"; b.className = "oeil"; b.innerHTML = oeil;
  b.setAttribute("aria-label", "Afficher le mot de passe");
  b.addEventListener("click", () => {
    const visible = champ.type === "text";
    champ.type = visible ? "password" : "text";
    b.innerHTML = visible ? oeil : ferme;
    b.setAttribute("aria-label", visible ? "Afficher le mot de passe" : "Masquer le mot de passe");
    champ.focus();
  });
  boite.appendChild(b);
});

// Règles des mots de passe admin, cochées pendant la saisie
const mdp = document.querySelector('input[name="mdp"][data-regles="admin"]');
const mdp2 = document.querySelector('input[name="mdp2"][data-regles="admin"]');
if (mdp) {
  const ident = document.querySelector('input[name="identifiant"]');
  const regles = [
    ["12 caractères minimum", v => [...v].length >= 12],
    ["une lettre", v => /\p{L}/u.test(v)],
    ["un chiffre", v => /\p{N}/u.test(v)],
    ["un caractère spécial (! ? @ # - _ .)", v => /[^\p{L}\p{N}\s]/u.test(v)],
    ["pas « poignee » ni votre identifiant", v => { const b = v.toLowerCase(), i = (ident?.value || "").toLowerCase(); return v !== "" && !b.includes("poignee") && !b.includes("poignée") && !(i.length >= 3 && b.includes(i)); }],
  ];
  if (mdp2) regles.push(["les deux mots de passe sont identiques", v => v !== "" && v === mdp2.value]);
  const ul = document.createElement("ul");
  ul.className = "regles"; ul.setAttribute("aria-live", "polite");
  ul.innerHTML = regles.map(([t]) => `<li>${t}</li>`).join("");
  const apres = (mdp2 || mdp).closest(".two-col") || (mdp2 || mdp).closest("label") || mdp;
  apres.insertAdjacentElement("afterend", ul);
  const maj = () => regles.forEach(([, ok], i) => ul.children[i].classList.toggle("ok", ok(mdp.value)));
  [mdp, mdp2, ident].forEach(c => c?.addEventListener("input", maj));
  maj();
}
}
