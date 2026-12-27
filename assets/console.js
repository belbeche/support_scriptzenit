// La boîte se tient à jour toute seule tant qu'on la regarde.
const boite = document.querySelector('[data-suivre]');
if (boite) {
  setInterval(async () => {
    if (document.hidden || boite.contains(document.activeElement)) return;
    try {
      const r = await fetch(location.href, { headers: { Accept: 'text/html' } });
      if (!r.ok || r.redirected) return;
      const neuf = new DOMParser().parseFromString(await r.text(), 'text/html');
      for (const s of ['#boite', '.onglets', '.releve']) {
        const a = document.querySelector(s), b = neuf.querySelector(s);
        if (a && b && a.innerHTML !== b.innerHTML) a.innerHTML = b.innerHTML;
      }
    } catch { /* hors ligne : on réessaiera à la minute suivante */ }
  }, 60000);
}

// Une réponse en cours d'écriture survit à une page fermée par erreur.
const zone = document.querySelector('[data-brouillon]');
if (zone) {
  const cle = 'brouillon-' + zone.dataset.brouillon;
  if (!zone.value) zone.value = sessionStorage.getItem(cle) ?? '';
  zone.addEventListener('input', () => sessionStorage.setItem(cle, zone.value));
  zone.form.addEventListener('submit', () => sessionStorage.removeItem(cle));
}
