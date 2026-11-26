// Pu d'Puff! : interface du téléphone. Aucune librairie. Hors ligne : file d'attente IndexedDB (plan 11.4).
'use strict';

if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});

const $ = (s, r = document) => r.querySelector(s);
const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, (c) => (c ^ (crypto.getRandomValues(new Uint8Array(1))[0] & (15 >> (c / 4)))).toString(16)));
const postJson = async (url, data) => {
  const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(data || {}) });
  const j = await r.json().catch(() => ({}));
  if (!r.ok) { const e = new Error(j.erreur || 'Erreur ' + r.status); e.status = r.status; e.data = j; throw e; }
  return j;
};
const plur = (n, un, plus) => n + ' ' + (Math.abs(n) >= 2 ? plus : un);
const argent = (c) => (c < 0 ? 'moins ' : '') + (Math.abs(c) / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' $';
const arrondiDiv = (n, d) => (n < 0 ? -1 : 1) * Math.floor((2 * Math.abs(n) + d) / (2 * d));
// R12 : les heures s'affichent dans le fuseau de l'appli (etat.tz), pas celui du téléphone. tzApp est fixé dès que l'état du jour est lu.
let tzApp;
const formats = {};
/** Minutes depuis minuit, dans le fuseau de l'appli, d'un instant (ms). */
const minLocale = (ms) => {
  const f = formats[tzApp || ''] ||= new Intl.DateTimeFormat('fr-CA', { timeZone: tzApp, hour: 'numeric', minute: '2-digit', hourCycle: 'h23' });
  const p = Object.fromEntries(f.formatToParts(new Date(ms)).map((x) => [x.type, x.value]));
  return (parseInt(p.hour, 10) % 24) * 60 + parseInt(p.minute, 10);
};
const hm = (ms) => { const m = minLocale(ms); return Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0'); };
const minHm = (m) => { m = ((m % 1440) + 1440) % 1440; return Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0'); };
const duree = (ms) => { const m = Math.max(0, Math.round(ms / 60000)); if (m < 60) return plur(m, 'minute', 'minutes'); const h = Math.floor(m / 60); return h + ' h ' + String(m % 60).padStart(2, '0'); };

// ---------- Clés d'accès (copie adaptée de Tchin) ----------
(() => {
  const toBuf = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(s.length / 4) * 4, '=')), (c) => c.charCodeAt(0)).buffer;
  const toB64u = (b) => btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const erreur = (e) => {
    const box = $('#cle-erreur');
    if (!box) return;
    box.hidden = false;
    box.textContent = e.name === 'NotAllowedError' ? 'Opération annulée ou expirée.' : (e.message || String(e));
  };
  const ok = !!(window.PublicKeyCredential && navigator.credentials);
  const login = $('#cle-connexion');
  if (login && ok) {
    login.hidden = false;
    if ($('#cle-ou')) $('#cle-ou').hidden = false;
    login.addEventListener('click', async () => {
      login.disabled = true;
      try {
        const o = await postJson('/cle/connexion/options');
        o.challenge = toBuf(o.challenge);
        const c = await navigator.credentials.get({ publicKey: o });
        await postJson('/cle/connexion/verifier', {
          id: c.id,
          clientDataJSON: toB64u(c.response.clientDataJSON),
          authenticatorData: toB64u(c.response.authenticatorData),
          signature: toB64u(c.response.signature),
          userHandle: c.response.userHandle ? toB64u(c.response.userHandle) : null,
        });
        location.href = '/';
      } catch (e) { erreur(e); } finally { login.disabled = false; }
    });
  }
  const ajout = $('#cle-ajout');
  if (ajout) {
    if (!ok) { ajout.disabled = true; ajout.textContent = 'Cet appareil ne prend pas en charge les clés d\'accès'; }
    ajout.addEventListener('click', async () => {
      ajout.disabled = true;
      try {
        const o = await postJson('/cle/ajout/options');
        o.challenge = toBuf(o.challenge);
        o.user.id = toBuf(o.user.id);
        o.excludeCredentials = (o.excludeCredentials || []).map((x) => ({ ...x, id: toBuf(x.id) }));
        const c = await navigator.credentials.create({ publicKey: o });
        await postJson('/cle/ajout/verifier', { nom: $('#cle-nom')?.value || '', clientDataJSON: toB64u(c.response.clientDataJSON), attestationObject: toB64u(c.response.attestationObject) });
        location.reload();
      } catch (e) {
        if (e.name === 'InvalidStateError') e = new Error('Cet appareil a déjà une clé d\'accès pour Pu d\'Puff!.');
        erreur(e);
      } finally { ajout.disabled = false; }
    });
  }
})();

// ---------- Notifications ----------
(() => {
  const box = $('#notif');
  if (!box) return;
  const st = $('#notif-etat'), on = $('#notif-activer'), essai = $('#notif-essai');
  if (!('serviceWorker' in navigator) || !('PushManager' in window)) { st.textContent = 'Ce navigateur ne prend pas en charge les notifications. Installe l\'appli sur l\'écran d\'accueil.'; on.hidden = true; return; }
  const cle = (s) => { s = s.replace(/-/g, '+').replace(/_/g, '/'); const r = atob(s + '='.repeat((4 - s.length % 4) % 4)); return Uint8Array.from(r, (c) => c.charCodeAt(0)); };
  const maj = async () => {
    const reg = await navigator.serviceWorker.ready;
    const sub = await reg.pushManager.getSubscription();
    st.textContent = sub ? 'Activées sur cet appareil.' : 'Pas activées sur cet appareil.';
    on.textContent = sub ? 'Désactiver sur cet appareil' : 'Activer sur cet appareil';
    on.classList.toggle('secondaire', !!sub);
    essai.hidden = !sub;
  };
  on.addEventListener('click', async () => {
    on.disabled = true;
    try {
      const reg = await navigator.serviceWorker.ready;
      let sub = await reg.pushManager.getSubscription();
      if (sub) { await postJson('/push/abonnement', { endpoint: sub.endpoint, off: true }); await sub.unsubscribe(); }
      else {
        if (await Notification.requestPermission() !== 'granted') { st.textContent = 'Permission refusée. Change-la dans les réglages du téléphone.'; return; }
        sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: cle(box.dataset.cle) });
        const j = await postJson('/push/abonnement', sub.toJSON());
        if (!j.ok) throw new Error();
      }
      await maj();
    } catch (_) { st.textContent = 'Ça n\'a pas marché. Réessaie.'; } finally { on.disabled = false; }
  });
  essai.addEventListener('click', async () => {
    essai.disabled = true;
    try { const j = await postJson('/push/essai'); st.textContent = j.envoyees ? 'Notification envoyée.' : 'Aucun envoi réussi.'; }
    catch (_) { st.textContent = 'Échec de l\'envoi.'; } finally { essai.disabled = false; }
  });
  maj().catch(() => {});
})();

// ---------- Graphiques (R35) : la barre touchée écrit « étiquette : valeur » sous le graphique ----------
document.addEventListener('click', (ev) => {
  const z = ev.target.closest('.graph .zone');
  if (!z) return;
  const fig = z.closest('figure');
  const sortie = fig && fig.querySelector('.graph-valeur');
  if (!sortie) return;
  fig.querySelectorAll('.zone.choisie').forEach((x) => x.classList.remove('choisie'));
  z.classList.add('choisie');
  sortie.textContent = z.dataset.e + ' : ' + z.dataset.v + (z.dataset.l ? ' (objectif ' + z.dataset.l + ')' : '');
});

// ---------- Menu du compte (R60) : se ferme en touchant ailleurs ou avec Échap ----------
(() => {
  const m = $('#menu-compte');
  if (!m) return;
  document.addEventListener('click', (ev) => { if (m.open && !m.contains(ev.target)) m.open = false; });
  document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && m.open) { m.open = false; m.querySelector('summary').focus(); } });
})();

// ---------- Déconnexion (R44) : envoyer la file d'attente d'abord; s'il en reste, demander ----------
(() => {
  const f = $('#f-deconnexion');
  if (!f) return;
  let confirme = false;
  const lireFile = () => new Promise((ok) => {
    let r;
    try { r = indexedDB.open('pudpuff', 1); } catch (_) { ok([]); return; }
    r.onupgradeneeded = () => r.result.createObjectStore('file', { keyPath: 'ordre', autoIncrement: true });
    r.onerror = () => ok([]);
    r.onsuccess = () => {
      const db = r.result;
      const out = [];
      const c = db.transaction('file', 'readwrite').objectStore('file').openCursor();
      c.onsuccess = () => { const k = c.result; if (k) { out.push(k.value); k.continue(); } else ok({ db, out }); };
      c.onerror = () => ok([]);
    };
  });
  $('#deco-quand-meme').addEventListener('click', () => { confirme = true; });
  $('#deco-rester').addEventListener('click', () => { $('#deco-reste').hidden = true; });
  f.addEventListener('submit', async (ev) => {
    if (confirme) return;
    ev.preventDefault();
    let reste = 0;
    const lu = await lireFile();
    if (lu && lu.out && lu.out.length) {
      try {
        await postJson('/api/evenements', { evenements: lu.out });
        await new Promise((ok) => { const t = lu.db.transaction('file', 'readwrite'); lu.out.forEach((x) => t.objectStore('file').delete(x.ordre)); t.oncomplete = ok; t.onerror = ok; });
      } catch (_) { reste = lu.out.length; }
    }
    if (!reste) { confirme = true; f.submit(); return; }
    $('#deco-texte').textContent = 'Il reste ' + plur(reste, 'saisie pas encore envoyée', 'saisies pas encore envoyées') + '. Me déconnecter quand même? Elles seraient perdues.';
    $('#deco-reste').hidden = false;
  });
})();

// ---------- Achats : prix prérempli selon le format et la quantité ----------
(() => {
  const f = $('.form-achat');
  if (!f) return;
  const prix = $('#f-prix', f), qte = $('#f-quantite', f);
  const maj = () => {
    const r = $('input[name="format"]:checked', f);
    if (!r || !r.dataset.prix) return;
    const u = parseFloat(r.dataset.prix.replace(',', '.'));
    const n = Math.max(1, parseInt(qte.value || '1', 10));
    prix.value = (u * n).toFixed(2).replace('.', ',');
  };
  f.addEventListener('change', (e) => { if (e.target.name === 'format' || e.target === qte) maj(); });
  qte.addEventListener('input', maj);
})();

// ---------- Écran du jour ----------
(() => {
  const racine = $('#jour');
  if (!racine) return;

  /* File d'attente IndexedDB : chaque événement garde son identifiant unique, le serveur ignore les renvois. */
  const DB = new Promise((ok, ko) => {
    const r = indexedDB.open('pudpuff', 1);
    r.onupgradeneeded = () => r.result.createObjectStore('file', { keyPath: 'ordre', autoIncrement: true });
    r.onsuccess = () => ok(r.result);
    r.onerror = () => ko(r.error);
  });
  const tx = async (mode, f) => { const db = await DB; return new Promise((ok, ko) => { const t = db.transaction('file', mode); const s = t.objectStore('file'); const r = f(s); t.oncomplete = () => ok(r && r.result); t.onerror = () => ko(t.error); }); };
  const fileAjout = (ev) => tx('readwrite', (s) => s.add(ev));
  const fileTout = async () => { const db = await DB; return new Promise((ok) => { const out = []; const c = db.transaction('file').objectStore('file').openCursor(); c.onsuccess = () => { const k = c.result; if (k) { out.push(k.value); k.continue(); } else ok(out); }; }); };
  const fileRetirer = (ordres) => tx('readwrite', (s) => { ordres.forEach((o) => s.delete(o)); });

  // État de la page; hors ligne, la page vient du cache : on prend le plus récent entre elle et le dernier état reçu
  let base = JSON.parse(racine.dataset.etat);
  try {
    const ls = JSON.parse(localStorage.getItem('pudpuff-etat') || 'null');
    if (ls && ls.serveur_ts > base.serveur_ts) base = ls; else localStorage.setItem('pudpuff-etat', racine.dataset.etat);
  } catch (_) {}
  let etat = base;
  tzApp = etat.tz;
  let dernierTap = 0;

  /** Applique à l'état du serveur les événements encore dans la file (affichage immédiat, même hors ligne). */
  const appliquer = (base, file) => {
    const e = JSON.parse(JSON.stringify(base));
    const connus = new Set(e.cigs.map((c) => c.uuid));
    let delta = 0;
    for (const ev of file) {
      if (ev.type === 'cigarette' && !connus.has(ev.uuid)) {
        connus.add(ev.uuid);
        if (ev.ts >= e.debut_ts && ev.ts < e.fin_ts) e.cigs.push({ uuid: ev.uuid, ts: ev.ts, declencheur_id: ev.declencheur_id ?? null, moment_id: ev.moment_id ?? null });
        delta++;
      } else if (ev.type === 'preciser') {
        // R02 : le déclencheur choisi s'affiche tout de suite dans l'historique, même hors ligne
        const c = e.cigs.find((x) => x.uuid === ev.uuid);
        if (c) { if ('declencheur_id' in ev) c.declencheur_id = ev.declencheur_id; if ('moment_id' in ev) c.moment_id = ev.moment_id; }
      } else if (ev.type === 'annuler') {
        const i = ev.cible ? e.cigs.findIndex((c) => c.uuid === ev.cible) : e.cigs.length - 1;
        if (i >= 0) { e.cigs.splice(i, 1); delta--; }
      } else if (ev.type === 'retablir' && ev.cible && !e.cigs.some((c) => c.uuid === ev.cible)) {
        // Rétablir (R03) : la cigarette revient avec son heure d'origine, gardée dans l'événement
        if (ev.cts >= e.debut_ts && ev.cts < e.fin_ts) { e.cigs.push({ uuid: ev.cible, ts: ev.cts }); delta++; }
      }
    }
    e.cigs.sort((a, b) => a.ts - b.ts);
    e.fumees = e.cigs.length;
    if (e.cartouche) e.cartouche.reste -= delta;
    // R33 : la jauge de la semaine bouge à chaque tap, même hors ligne
    if (e.semaine) e.semaine.consomme += delta;
    return e;
  };

  const phraseDuJour = (ctx) => {
    const l = (etat.phrases && etat.phrases[ctx]) || [];
    if (!l.length) return '';
    const graine = (etat.jour + ctx + etat.fumees).split('').reduce((a, c) => a + c.charCodeAt(0), 0);
    return l[graine % l.length];
  };

  const rendre = (anime = false) => {
    const e = etat;
    const now = Date.now();
    const nouveauJour = now >= e.fin_ts;
    const fum = e.fumees, perm = e.permises;
    $('#j-fumees').textContent = fum;
    $('#j-permises').textContent = perm;
    $('#j-date').textContent = nouveauJour ? 'Nouvelle journée : en attente du réseau' : e.jour_txt;
    const cpt = $('.compteur');
    cpt.classList.toggle('trop', fum > perm);
    cpt.classList.toggle('pile', fum === perm && perm > 0);
    $('#j-sous').textContent = perm === 0 && fum === 0 ? 'objectif à zéro aujourd\'hui' : (fum > perm ? plur(fum - perm, 'de plus que l\'objectif', 'de plus que l\'objectif') : plur(Math.max(0, perm - fum), 'encore permise', 'encore permises'));
    // Rangée : blanches = encore permises, grises = fumées, ambre hachuré = dépassement (R29)
    const r = $('#j-rangee');
    let h = '';
    const tot = Math.max(fum, perm);
    if (tot === 0) h = '<span class="vide-permis">Rien de permis, rien de fumé.</span>';
    for (let i = 0; i < tot; i++) {
      const sym = i < Math.min(fum, perm) ? 'cig-fumee' : (i < perm ? 'cig-blanche' : 'cig-trop');
      const neuf = anime && i === fum - 1 ? ' class="nouvelle"' : '';
      h += '<svg viewBox="0 0 16 64"' + neuf + ' aria-hidden="true"><use href="#' + sym + '"/></svg>';
    }
    r.innerHTML = h;
    r.setAttribute('aria-label', fum + ' fumées sur ' + perm + ' permises');
    const minute = minLocale(now);
    const ctx = fum > perm ? 'depassement' : (perm > 0 && fum === perm ? 'pile' : (fum === 0 && minute < 660 ? 'matin' : (minute >= 1200 ? 'soir' : 'sous')));
    // R24 : le message calculé par le serveur tant que le compteur n'a pas bougé depuis; sinon, les phrases locales (hors ligne aussi)
    $('#j-phrase').textContent = e.message && e.message.fumees === fum && e.message.texte ? e.message.texte : phraseDuJour(ctx);
    // Temps depuis la dernière
    const der = e.cigs.length ? e.cigs[e.cigs.length - 1].ts : null;
    const pd = $('#j-derniere span');
    pd.innerHTML = der ? 'Dernière il y a <strong>' + duree(now - der) + '</strong> (' + hm(der) + ')' : 'Aucune cigarette notée aujourd\'hui.';
    // R02 : historique du jour, replié par défaut. Les noms passent par textContent.
    $('#j-historique-titre').textContent = 'Aujourd\'hui : ' + plur(fum, 'cigarette', 'cigarettes');
    const ul = $('#j-historique-liste');
    ul.replaceChildren();
    for (const cig of e.cigs.slice().reverse()) {
      const li = document.createElement('li');
      const quand = document.createElement('strong');
      quand.textContent = hm(cig.ts);
      const quoi = document.createElement('span');
      const nd = e.noms_declencheurs || {}, nm = e.noms_moments || {};
      quoi.textContent = (cig.moment_id != null && nm[cig.moment_id]) || (cig.declencheur_id != null && nd[cig.declencheur_id]) || 'Pas précisé';
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'lien danger';
      b.textContent = 'Retirer';
      b.addEventListener('click', () => retirer(cig));
      li.append(quand, quoi, b);
      ul.appendChild(li);
    }
    $('#j-historique').hidden = fum === 0;
    // Méthode D : compte à rebours. Horaire planifié : prochaine heure prévue.
    const pr = $('#j-prochaine');
    pr.hidden = true;
    pr.classList.remove('permise');
    if (e.d && e.d.intervalle) {
      const proch = der === null ? e.lever_ts : Math.max(e.lever_ts, der + e.d.intervalle * 60000);
      pr.hidden = false;
      if (proch <= now) { pr.classList.add('permise'); $('span', pr).innerHTML = '<strong>C\'est permis.</strong> Intervalle du jour : ' + e.d.intervalle + ' min.'; }
      else $('span', pr).innerHTML = 'Prochaine permise dans <strong>' + duree(proch - now) + '</strong> (' + hm(proch) + ')';
    } else if (e.horaire) {
      pr.hidden = false;
      const prochaine = e.horaire[fum];
      $('span', pr).innerHTML = prochaine === undefined ? 'Toutes les heures prévues sont passées.' : 'Prochaine heure prévue : <strong>' + minHm(prochaine) + '</strong>';
    }
    // Méthode F : ce qui reste permis par moment
    const mo = $('#j-moments');
    if (e.moments) {
      mo.hidden = false;
      mo.innerHTML = e.moments.map((m) => '<span class="' + (m.fumees >= m.permis ? 'fini' : '') + '">' + m.nom.replace(/[<>&]/g, '') + ' ' + Math.max(0, m.permis - m.fumees) + '/' + m.permis + '</span>').join('');
    } else mo.hidden = true;
    // R33 : jauge de la semaine (limite = somme des objectifs, calculée par le serveur), mise à jour hors ligne par appliquer()
    const sm = e.semaine, js = $('#j-semaine');
    if (sm) {
      const rs = sm.limite - sm.consomme;
      js.innerHTML = '<p class="jauge-titre">Semaine</p><p class="jauge-chiffre"><strong>' + sm.consomme + '</strong> sur ' + sm.limite + '</p>'
        + '<meter min="0" max="' + Math.max(1, sm.limite) + '" value="' + Math.min(Math.max(1, sm.limite), sm.consomme) + '"></meter>'
        + '<p class="jauge-detail">' + (rs >= 0 ? 'reste ' + rs : plur(-rs, 'de plus', 'de plus')) + '</p>';
    }
    // Décompte de cartouche (plan 6.5) : jauge compacte; la phrase longue devient le détail au toucher
    const c = e.cartouche, cz = $('#j-cartouche');
    if (c) {
      const reste = c.reste;
      let t = 'Cartouche achetée le ' + c.jour1_txt + ' : il t\'en reste <strong>' + Math.max(0, reste) + '</strong>' + (reste < 0 ? ' (' + plur(-reste, 'de plus', 'de plus') + ')' : '') + '. ';
      if (c.jours > 0) {
        const n = Math.floor(Math.max(0, reste) / c.jours);
        t += 'Prochain achat prévu le ' + c.cible_txt + ', dans ' + plur(c.jours, 'jour', 'jours') + '. Pour te rendre : <strong>' + (e.methode === 'H' ? e.permises : n) + ' par jour</strong>.';
      } else {
        t += c.depasse > 0 ? 'Ta cartouche a dépassé la cible de ' + plur(c.depasse, 'jour', 'jours') + '. Bravo!' : 'C\'est le jour prévu du prochain achat.';
      }
      const ouvert = cz.open;
      cz.innerHTML = '<summary><p class="jauge-titre">Cartouche</p><p class="jauge-chiffre">reste <strong>' + Math.max(0, reste) + '</strong></p>'
        + '<meter min="0" max="' + c.budget + '" low="' + Math.round(c.budget * 0.15) + '" optimum="' + c.budget + '" value="' + Math.max(0, reste) + '"></meter>'
        + '<p class="jauge-detail">' + (c.jours > 0 ? 'jusqu\'au ' + c.cible_txt : 'cible atteinte') + '</p></summary><p class="jauge-phrase">' + t + '</p>';
      cz.open = ouvert;
    } else {
      cz.innerHTML = '<summary><p class="jauge-titre">Cartouche</p><p class="jauge-detail">pas encore notée</p></summary><p class="jauge-phrase"><a href="/argent#achat">Note ta cartouche pour partir le décompte.</a></p>';
    }
    // R33 : argent du jour et de la semaine (jours terminés + aujourd'hui en direct), économie possible en petit
    const a = e.argent;
    const dep = a.nb > 0 ? arrondiDiv(fum * a.prix, a.nb) : 0;
    const possible = a.nb > 0 ? arrondiDiv((a.reference - perm) * a.prix, a.nb) : 0;
    $('#j-argent').innerHTML = '<div><span>Dépensé aujourd\'hui</span><strong>' + argent(dep) + '</strong></div>'
      + '<div><span>Cette semaine</span><strong>' + argent((a.semaine_cents || 0) + dep) + '</strong></div>'
      + '<p class="petit">Économie possible aujourd\'hui : ' + argent(possible) + '</p>';
  };

  /* Bandeau d'état (role="status") : annulation à rétablir, événement refusé. Disparaît seul. */
  let bandeauMin = null;
  const bandeau = (texte, action = null, fn = null, ms = 8000) => {
    const b = $('#j-bandeau'), btn = $('#j-bandeau-action');
    clearTimeout(bandeauMin);
    $('#j-bandeau-txt').textContent = texte;
    btn.hidden = !action;
    btn.textContent = action || '';
    btn.onclick = fn ? () => { btn.hidden = true; fn(); } : null;
    b.classList.add('visible');
    bandeauMin = setTimeout(() => { b.classList.remove('visible'); $('#j-bandeau-txt').textContent = ''; btn.hidden = true; }, ms);
  };

  /** Retire une cigarette (erreur de tap) et offre de la rétablir pendant 8 secondes (R03). */
  const retirer = async (cig) => {
    if (!cig) return;
    await fileAjout({ type: 'annuler', uuid: uuid(), ts: Date.now(), cible: cig.uuid });
    etat = appliquer(etat, [{ type: 'annuler', cible: cig.uuid }]);
    rendre();
    envoyer();
    bandeau('Cigarette de ' + hm(cig.ts) + ' retirée.', 'Rétablir', async () => {
      const ev = { type: 'retablir', uuid: uuid(), ts: Date.now(), cible: cig.uuid, cts: cig.ts };
      await fileAjout(ev);
      etat = appliquer(etat, [ev]);
      rendre();
      envoyer();
      bandeau('Cigarette de ' + hm(cig.ts) + ' rétablie.', null, null, 4000);
    });
  };

  const majHorsLigne = (horsLigne) => { const b = $('#hors-ligne'); if (b) b.hidden = !horsLigne; };

  let envoiEnCours = false;
  const envoyer = async () => {
    if (envoiEnCours) return;
    envoiEnCours = true;
    try {
      const file = await fileTout();
      if (!file.length) { await rafraichir(); return; }
      const j = await postJson('/api/evenements', { evenements: file });
      await fileRetirer(file.map((x) => x.ordre));
      // R11 : un événement refusé par le serveur ne disparaît pas en silence
      const refus = (j.resultats || []).find((x) => x.resultat !== 'ok');
      if (refus) bandeau('Une saisie n\'a pas été enregistrée : ' + refus.resultat, null, null, 10000);
      const reste = await fileTout();
      etat = appliquer(j.etat, reste);
      tzApp = etat.tz;
      try { localStorage.setItem('pudpuff-etat', JSON.stringify(j.etat)); } catch (_) {}
      majHorsLigne(false);
      $('#connexion-requise')?.remove();
      rendre();
    } catch (e) {
      if (e.status === 401) {
        // Session expirée : la file est gardée, on demande la connexion
        if (!$('#connexion-requise')) racine.insertAdjacentHTML('afterbegin', '<p class="flash" id="connexion-requise">Ta connexion a expiré. <a href="/connexion">Reconnecte-toi</a> : tes saisies attendent sur le téléphone et partiront ensuite.</p>');
      } else if (!e.status) majHorsLigne(true);
    } finally { envoiEnCours = false; }
  };
  const rafraichir = async () => {
    try {
      const r = await fetch('/api/etat', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (r.status === 401) return;
      if (!r.ok) return;
      const base = await r.json();
      etat = appliquer(base, await fileTout());
      try { localStorage.setItem('pudpuff-etat', JSON.stringify(base)); } catch (_) {}
      majHorsLigne(false);
      rendre();
    } catch (_) { majHorsLigne(true); }
  };

  const ouvrir = (id) => { const d = $(id); if (d && !d.open) d.showModal(); return d; };
  document.addEventListener('click', (ev) => { const f = ev.target.closest('[data-fermer]'); if (f) f.closest('dialog').close(); });

  const noter = async (extra = {}) => {
    const ev = { type: 'cigarette', uuid: uuid(), ts: Date.now(), ...extra };
    await fileAjout(ev);
    etat = appliquer(etat, [ev]);
    dernierTap = Date.now();
    rendre(true);
    if (navigator.vibrate) navigator.vibrate(25);
    envoyer();
    if (etat.question) demanderDeclencheur(ev.uuid);
  };

  /* Déclencheur (R31) : une rangée de puces sous le message, visible quelques secondes, qui disparaît seule.
     Une nouvelle cigarette pendant ce temps recible les puces sur elle. Sous la méthode F : les moments. */
  let quoiMin = null;
  const cacherQuoi = () => { clearTimeout(quoiMin); $('#j-quoi').hidden = true; };
  const demanderDeclencheur = (cigUuid) => {
    const box = $('#j-quoi-choix');
    const m = etat.moments;
    $('#j-quoi-titre').textContent = m ? 'C\'était quel moment?' : 'C\'était quoi?';
    const items = m ? m.map((x) => ({ k: 'moment_id', id: x.id, nom: x.nom, epuise: x.fumees >= x.permis })).concat([{ k: 'moment_id', id: null, nom: 'Autre' }]) : etat.declencheurs.map((x) => ({ k: 'declencheur_id', id: x.id, nom: x.nom, plan: x.plan || '' }));
    box.replaceChildren();
    for (const it of items) {
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = it.nom;
      if (it.epuise) b.className = 'epuise';
      b.addEventListener('click', async () => {
        cacherQuoi();
        const ev = { type: 'preciser', uuid: cigUuid, ts: Date.now(), [it.k]: it.id };
        await fileAjout(ev);
        etat = appliquer(etat, [ev]);
        rendre();
        // R20 : le plan « quand, alors » de ce déclencheur, quelques secondes à la place du message (vient de l'état en cache)
        if (it.plan) { $('#j-phrase').textContent = 'Ton plan : ' + it.plan; setTimeout(() => rendre(), 10000); }
        envoyer();
      });
      box.appendChild(b);
    }
    clearTimeout(quoiMin);
    $('#j-quoi').hidden = false;
    quoiMin = setTimeout(cacherQuoi, (etat.question_s || 10) * 1000);
  };

  $('#b-fume').addEventListener('click', () => {
    if (Date.now() - dernierTap < etat.double_tap_s * 1000) { ouvrir('#d-double'); return; }
    noter();
  });
  $('#d-double-oui').addEventListener('click', () => { $('#d-double').close(); noter(); });

  // R38 : arrivé par le raccourci de l'icône : le bouton est mis en évidence, rien n'est noté tout seul
  // (un rechargement ne doit pas ajouter une cigarette), et le paramètre est retiré de l'adresse.
  if (new URLSearchParams(location.search).get('noter') === '1') {
    const b = $('#b-fume');
    b.classList.add('evidence');
    b.focus({ preventScroll: true });
    history.replaceState(null, '', '/');
    const fin = () => b.classList.remove('evidence');
    b.addEventListener('click', fin, { once: true });
    setTimeout(fin, 8000);
  }


  $('#b-resiste').addEventListener('click', async () => {
    await fileAjout({ type: 'envie', uuid: uuid(), ts: Date.now(), origine: 'bouton', resultat: 'resistee' });
    $('#j-phrase').textContent = phraseDuJour('envie') || 'Envie battue!';
    envoyer();
  });

  // Minuteur d'envie : crée l'envie au lancement, le résultat est mis à jour à la fin (plan 5.3)
  let minuteur = null;
  $('#b-envie').addEventListener('click', async () => {
    const id = uuid();
    await fileAjout({ type: 'envie', uuid: id, ts: Date.now(), origine: 'minuteur', resultat: 'en_cours' });
    envoyer();
    const fin = Date.now() + etat.minuteur_min * 60000;
    // R20 : les plans « quand, alors » de Marc s'ajoutent aux trucs du minuteur
    const plans = (etat.declencheurs || []).filter((x) => x.plan).map((x) => x.nom + ' : ' + x.plan);
    const trucs = plans.concat(etat.trucs).length ? plans.concat(etat.trucs) : ['Respire lentement.'];
    let i = 0;
    $('#d-envie-fin').hidden = true;
    $('#d-envie-abandon').hidden = false;
    $('#d-envie-truc').textContent = trucs[0];
    const d = ouvrir('#d-envie');
    d.dataset.envie = id;
    clearInterval(minuteur);
    const tic = () => {
      const r = Math.max(0, fin - Date.now());
      $('#d-envie-temps').textContent = Math.floor(r / 60000) + ':' + String(Math.floor(r / 1000) % 60).padStart(2, '0');
      if (Math.floor((fin - r) / 20000) !== i) { i = Math.floor((fin - r) / 20000); $('#d-envie-truc').textContent = trucs[i % trucs.length]; }
      if (r === 0) { clearInterval(minuteur); $('#d-envie-fin').hidden = false; $('#d-envie-abandon').hidden = true; if (navigator.vibrate) navigator.vibrate([80, 60, 80]); }
    };
    tic();
    minuteur = setInterval(tic, 500);
  });
  const finirEnvie = async (resultat) => {
    clearInterval(minuteur);
    const d = $('#d-envie');
    await fileAjout({ type: 'envie_fin', uuid: d.dataset.envie, ts: Date.now(), resultat });
    d.close();
    if (resultat === 'resistee') $('#j-phrase').textContent = phraseDuJour('envie') || 'Envie battue!';
    envoyer();
  };
  $('#d-envie-oui').addEventListener('click', () => finirEnvie('resistee'));
  $('#d-envie-non').addEventListener('click', () => finirEnvie('pas_resistee'));
  $('#d-envie-abandon').addEventListener('click', () => finirEnvie('abandonnee'));
  $('#d-envie').addEventListener('cancel', (ev) => { ev.preventDefault(); finirEnvie('abandonnee'); });

  // « J'en ai fumé une plus tôt » : une heure dans la journée logique en cours seulement
  $('#b-plus-tot').addEventListener('click', () => {
    $('#d-plus-tot-err').hidden = true;
    const m = minLocale(Date.now());
    $('#d-plus-tot-heure').value = String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
    ouvrir('#d-plus-tot');
  });
  $('#d-plus-tot-ok').addEventListener('click', () => {
    const v = $('#d-plus-tot-heure').value.split(':');
    if (v.length !== 2) return;
    const now = Date.now();
    // R12 : l'instant se calcule à partir du début de la journée logique (etat.debut_ts, à l'heure de coupure),
    // dans le fuseau de l'appli, puis se corrige d'une heure un jour de changement d'heure.
    const m = parseInt(v[0], 10) * 60 + parseInt(v[1], 10);
    let choisi = etat.debut_ts + (((m - etat.coupure) % 1440) + 1440) % 1440 * 60000;
    let ecart = m - minLocale(choisi);
    if (ecart > 720) ecart -= 1440;
    if (ecart < -720) ecart += 1440;
    choisi += ecart * 60000;
    if (!(choisi >= etat.debut_ts && choisi <= now && choisi < etat.fin_ts)) choisi = null;
    if (choisi === null) { const e = $('#d-plus-tot-err'); e.textContent = 'Cette heure n\'est pas dans la journée en cours (ou elle est dans le futur).'; e.hidden = false; return; }
    $('#d-plus-tot').close();
    noter({ ts: choisi, plus_tot: true });
  });

  rendre();
  fileTout().then((f) => { etat = appliquer(base, f); rendre(); envoyer(); }).catch(() => envoyer());
  setInterval(() => rendre(), 30000);
  setInterval(envoyer, 60000);
  window.addEventListener('online', envoyer);
  window.addEventListener('offline', () => majHorsLigne(true));
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { rendre(); envoyer(); } });
})();
