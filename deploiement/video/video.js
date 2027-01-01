// Tutoriel vidéo de l'espace investisseur AMANAH, filmé sur la démo locale
// (données fictives). Sortie : un MP4 sous-titré et commenté, en deux formats :
//   FORMAT=telephone  (défaut) vertical 540 × 1170, pour WhatsApp ;
//   FORMAT=ordinateur paysage 1280 × 720, menu de gauche, « cliquez ».
// Se lance par tourner.sh, qui prépare puis remet en état le compte de démo.
const { chromium } = require('playwright-core');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

const ICI = __dirname;
const BASE = 'http://localhost:8001';
const FFMPEG = require('ffmpeg-static');
const FORMAT = process.env.FORMAT || 'telephone';
if (!['telephone', 'ordinateur'].includes(FORMAT)) throw new Error('FORMAT : telephone ou ordinateur.');
const PC = FORMAT === 'ordinateur';
const [LARGEUR, HAUTEUR] = PC ? [1280, 720] : [540, 1170];
// Le même texte pour les deux formats, sauf le geste : « touchez » ou « cliquez ».
const t = (texte) => texte
  .replace(/\{touchez\}/g, PC ? 'cliquez sur' : 'touchez')
  .replace(/\{Touchez\}/g, PC ? 'Cliquez sur' : 'Touchez');
// Ce qui diffère vraiment d'un format à l'autre.
const selon = (telephone, ordinateur) => (PC ? ordinateur : telephone);
// Un onglet de l'espace : la barre du bas sur téléphone (le tiroir, fermé, est
// hors de l'écran), le menu de gauche sur ordinateur.
const onglet = (page) => PC
  ? `nav a[href$="/mon-compte/${page}"]:visible`
  : `nav[aria-label="Accès rapide"] a[href$="/mon-compte/${page}"]`;
const IDENTIFIANT = 'fatou.ndiaye@example.sn';
const MDP = process.env.MDP;           // mot de passe de démonstration
const NOUVEAU = process.env.NOUVEAU;   // mot de passe choisi à la « première connexion »
// Directement là où le mode d'emploi la sert (voir App\Support\Aide::TUTORIELS).
const SORTIE = process.env.SORTIE || path.join(ICI, '..', '..', 'public', 'videos', `espace-investisseur-${FORMAT}.mp4`);

const pause = (ms) => new Promise((r) => setTimeout(r, ms));

// ---- Habillage injecté dans chaque page : sous-titre et « doigt » ----------
const HABILLAGE = `(() => {
  // Seule la page principale porte l'habillage : un cadre (le PDF) le doublerait.
  if (window.top !== window) return;
  function legende() {
    let d = document.getElementById('__leg');
    if (!d) {
      d = document.createElement('div');
      d.id = '__leg';
      d.style.cssText = '__POSITION__;z-index:2147483647;background:rgba(5,46,22,.93);color:#fff;font:600 __TAILLE__px/1.38 "Segoe UI",system-ui,sans-serif;padding:13px 18px;border-radius:14px;box-shadow:0 8px 28px rgba(0,0,0,.35);text-align:center;transition:opacity .25s;pointer-events:none;opacity:0';
      document.documentElement.appendChild(d);
    }
    return d;
  }
  window.__legende = (t) => {
    const d = legende();
    d.textContent = t || '';
    d.style.opacity = t ? '1' : '0';
    try { sessionStorage.setItem('__leg', t || ''); } catch (e) {}
  };
  window.__doigt = (x, y) => {
    const r = document.createElement('div');
    r.style.cssText = 'position:fixed;z-index:2147483646;left:' + (x - 26) + 'px;top:' + (y - 26) + 'px;width:52px;height:52px;border-radius:50%;background:rgba(234,179,8,.45);border:3px solid rgba(234,179,8,.95);transform:scale(.4);transition:transform .45s ease-out,opacity .45s ease-out;pointer-events:none';
    document.documentElement.appendChild(r);
    requestAnimationFrame(() => { r.style.transform = 'scale(1.15)'; });
    setTimeout(() => { r.style.opacity = '0'; }, 650);
    setTimeout(() => r.remove(), 1200);
  };
  const reprendre = () => { try { window.__legende(sessionStorage.getItem('__leg') || ''); } catch (e) {} };
  document.addEventListener('DOMContentLoaded', reprendre);
  document.addEventListener('livewire:navigated', reprendre);
})();`
  .replace('__POSITION__', PC
    ? 'position:fixed;left:50%;transform:translateX(-50%);width:min(920px,70vw);bottom:26px'
    : 'position:fixed;left:14px;right:14px;bottom:86px')
  .replace('__TAILLE__', PC ? '24' : '20');

async function sousTitre(p, texte) {
  await p.evaluate((t) => window.__legende && window.__legende(t), texte).catch(() => {});
}

async function toucher(p, cible, options = {}) {
  const el = typeof cible === 'string' ? p.locator(cible).first() : cible;
  await el.scrollIntoViewIfNeeded();
  const b = await el.boundingBox();
  if (b) await p.evaluate(([x, y]) => window.__doigt(x, y), [b.x + b.width / 2, b.y + b.height / 2]);
  await pause(450);
  if (!options.sansClic) await el.click();
}

async function saisir(p, selecteur, texte) {
  const champ = p.locator(selecteur).first();
  // Une page qui finit de se charger peut vider un champ juste rempli :
  // on vérifie, et on recommence au besoin.
  for (let essai = 0; essai < 3; essai++) {
    await toucher(p, selecteur);
    await champ.fill('');
    await champ.pressSequentially(texte, { delay: 55 });
    await pause(300);
    if ((await champ.inputValue()) === texte) return;
  }
  throw new Error(`Le champ ${selecteur} ne garde pas sa saisie.`);
}

async function defilerVers(p, selecteur, marge = 90) {
  await p.evaluate(([s, m]) => {
    const el = typeof s === 'string' ? document.querySelector(s) : null;
    const y = el ? el.getBoundingClientRect().top + window.scrollY - m : 0;
    window.scrollTo({ top: y, behavior: 'smooth' });
  }, [selecteur, marge]);
  await pause(900);
}

async function defilerTexte(p, texte, marge = 90) {
  await p.evaluate(([t, m]) => {
    const el = [...document.querySelectorAll('h1,h2,h3,p,span,div,th,td,a,button')]
      .find((e) => e.children.length === 0 && e.textContent.trim().toUpperCase() === t.toUpperCase());
    if (el) window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - m, behavior: 'smooth' });
  }, [texte, marge]);
  await pause(900);
}

const carte = (titre, lignes) => `<!doctype html><html><head><meta charset="utf-8"><style>
  body{margin:0;height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:22px;
       background:linear-gradient(160deg,#052e16,#14532d);color:#fff;font-family:"Segoe UI",system-ui,sans-serif;text-align:center;padding:0 36px;box-sizing:border-box}
  .logos{display:flex;gap:26px;align-items:center;background:#fff;border-radius:18px;padding:16px 24px}
  .logos img{height:64px}
  h1{font-size:40px;margin:8px 0 0;letter-spacing:.5px}
  p{font-size:22px;line-height:1.45;margin:0;opacity:.92}
  .petit{font-size:17px;opacity:.7}
</style></head><body>
  <div class="logos"><img src="${BASE}/images/logo_anddox.png"><img src="${BASE}/images/logo_waqf.png"></div>
  <h1>${titre}</h1>${lignes.map((l) => `<p class="${l.petit ? 'petit' : ''}">${l.t}</p>`).join('')}
</body></html>`;

// ---- Le scénario ------------------------------------------------------------
// avant : ce qui se passe avant la réplique ; pendant : ce qui l'accompagne.
const SCENES = [
  { id: '01-accueil', legende: t(''),
    voix: t(`Bienvenue. Cette vidéo vous montre, en quelques minutes, comment utiliser votre espace investisseur Amanah sur votre ${selon('téléphone', 'ordinateur')}. Les noms et les chiffres sont fictifs.`),
    avant: async (p) => { await p.setContent(carte('Votre espace investisseur', [{ t: 'Mode d’emploi en vidéo' }, { t: 'Démonstration · données fictives', petit: true }])); } },

  { id: '02-adresse', legende: t('Ouvrez : amanah.waqfdolelxamxam.sn'),
    voix: t("Ouvrez votre navigateur, à l'adresse : amanah, point, wakf dolèl khamkham, point, S N."),
    avant: async (p) => { await p.goto(BASE + '/login'); } },

  { id: '03-langue', legende: t('Choisissez votre langue : français, anglais ou arabe'),
    voix: t("En bas de la page, vous pouvez choisir la langue de l'application : français, anglais ou arabe."),
    pendant: async (p) => {
      await pause(1500);
      await toucher(p, 'button:has-text("English")');
      await p.waitForLoadState('networkidle'); await pause(1800);
      await toucher(p, 'button:has-text("Français")');
      await p.waitForLoadState('networkidle');
    } },

  { id: '04-oubli', legende: t('Pas encore d’accès ou mot de passe oublié ? {Touchez} « Mot de passe oublié ? »'),
    voix: t("Vous n'avez pas encore d'accès, ou vous avez oublié votre mot de passe ? {Touchez} : mot de passe oublié."),
    pendant: async (p) => { await pause(2200); await toucher(p, 'a:has-text("Mot de passe oublié")'); await p.waitForLoadState('networkidle'); } },

  { id: '05-demande', legende: t('Indiquez votre email ou votre numéro, puis « Demander un nouvel accès »'),
    voix: t("Indiquez l'email ou le numéro de téléphone de votre dossier, puis {touchez} : demander un nouvel accès. Avec un email, le lien arrive aussitôt. Avec un numéro, votre gestionnaire vous envoie un mot de passe par WhatsApp."),
    pendant: async (p) => {
      await saisir(p, 'input[type=text]', '77 110 00 09');
      await pause(1200);
      await toucher(p, 'button:has-text("Demander un nouvel accès")', { sansClic: true });
    } },

  { id: '06-connexion', legende: t('Saisissez votre email ou téléphone, puis votre mot de passe'),
    voix: t("Pour vous connecter, saisissez votre email ou votre numéro de téléphone, puis votre mot de passe, et {touchez} : se connecter."),
    avant: async (p) => {
      await toucher(p, 'a:has-text("Retour à la connexion")');
      await p.waitForURL('**/login');
      await p.waitForLoadState('networkidle');
      await pause(600);
    },
    pendant: async (p) => {
      await saisir(p, 'input[type=text]', IDENTIFIANT);
      await saisir(p, 'input[type=password]', MDP);
      await pause(500);
      if ((await p.locator('input[type=text]').first().inputValue()) !== IDENTIFIANT) {
        await saisir(p, 'input[type=text]', IDENTIFIANT);
      }
      await toucher(p, 'button:has-text("Se connecter")');
      await p.waitForURL('**/mot-de-passe/changer-obligatoire');
    } },

  { id: '07-premiere', legende: t('Première connexion : choisissez votre propre mot de passe'),
    voix: t("À votre première connexion, l'application vous demande de choisir votre propre mot de passe. Saisissez celui que vous avez reçu, puis deux fois le nouveau. Gardez-le pour vous."),
    pendant: async (p) => {
      await pause(1500);
      await saisir(p, '#mot_de_passe_actuel', MDP);
      await saisir(p, '#mot_de_passe', NOUVEAU);
      await saisir(p, '#mot_de_passe_confirmation', NOUVEAU);
      await pause(400);
      await toucher(p, 'form button[type=submit]');
      await p.waitForURL('**/mon-compte');
    } },

  { id: '08-position', legende: t('Ce que vous détenez : actions commerciales, actions waqf, solde'),
    voix: t("Votre espace s'ouvre sur ce que vous détenez : vos actions commerciales, vos actions wakf, et votre solde total, en francs CFA."),
    avant: async (p) => { await pause(600); } },

  { id: '09-compte', legende: t('« Réinvestissement auto : Oui » : vos dividendes achètent de nouvelles actions'),
    voix: t("Chaque compte affiche ses actions et son solde. Réinvestissement automatique, oui : vos dividendes achètent de nouvelles actions dès qu'ils atteignent le prix d'une action."),
    pendant: async (p) => { await defilerTexte(p, 'Actions détenues', 170); } },

  { id: '10-achats', legende: t('« Mes achats » : {touchez} « Attestation » pour le document PDF'),
    voix: t("Mes achats liste chaque entrée d'actions, avec sa date et son montant. {Touchez} : attestation, pour obtenir le document en PDF."),
    pendant: async (p) => {
      await defilerTexte(p, 'Mes achats', 120);
      await pause(2500);
      await toucher(p, 'a:has-text("Attestation")', { sansClic: true });
    } },

  { id: '11-attestation', legende: t('L’attestation s’ouvre : gardez-la ou envoyez-la'),
    voix: t("L'attestation s'ouvre. Vous pouvez l'enregistrer, l'imprimer, ou l'envoyer."),
    avant: async (p) => {
      const lien = await p.locator('a:has-text("Attestation")').first().getAttribute('href');
      await p.goto(BASE + '/__apercu?doc=' + encodeURIComponent(lien));
      await pause(1500);
    } },

  { id: '12-mouvements', legende: t('« Derniers mouvements » : dividendes en vert, achats en rouge'),
    voix: t("Derniers mouvements montre l'argent de votre compte : les dividendes reçus, en vert, et les achats d'actions, en rouge."),
    avant: async (p) => { await p.goto(BASE + '/mon-compte'); await p.waitForLoadState('networkidle'); },
    pendant: async (p) => { await defilerTexte(p, 'Derniers mouvements', 120); } },

  { id: '13-releves', legende: t(selon('En bas : « Relevés », un relevé par mois', 'Dans le menu : « Mes relevés », un relevé par mois')),
    voix: t(selon("En bas de l'écran, relevés vous donne un relevé de compte pour chaque mois, à ouvrir ou à télécharger.",
                  "Dans le menu de gauche, mes relevés vous donne un relevé de compte pour chaque mois, à ouvrir ou à télécharger.")),
    pendant: async (p) => { await pause(1200); await toucher(p, onglet('releves')); await p.waitForLoadState('networkidle'); } },

  { id: '14-dividendes', legende: t('« Dividendes » : ce que vous avez perçu, mois par mois'),
    voix: t("Dividendes montre ce que vous avez perçu, mois par mois, et le total."),
    pendant: async (p) => { await toucher(p, onglet('dividendes')); await p.waitForLoadState('networkidle'); } },

  { id: '15-documents', legende: t('« Documents » : toutes vos attestations et vos reçus'),
    voix: t("Documents rassemble toutes vos attestations et tous vos reçus."),
    pendant: async (p) => { await toucher(p, onglet('documents')); await p.waitForLoadState('networkidle'); } },

  { id: '16-support', legende: t(selon('Une question ? « Plus », puis « Contacter le support »', 'Une question ? « Contacter le support », dans le menu')),
    voix: t(selon("Une question ? Touchez : plus, puis : contacter le support.", "Une question ? Dans le menu de gauche, cliquez sur : contacter le support.")),
    pendant: async (p) => {
      if (!PC) { await toucher(p, 'nav[aria-label="Accès rapide"] button'); await pause(1400); }
      else { await pause(1200); }
      await toucher(p, 'a[href$="/support"]:visible');
      await p.waitForLoadState('networkidle');
    } },

  { id: '17-message', legende: t('Choisissez le sujet, écrivez, puis « Envoyer la demande »'),
    voix: t("Choisissez le sujet, écrivez votre question, puis {touchez} : envoyer la demande. Votre gestionnaire vous répond. Ses coordonnées sont aussi affichées, pour le joindre directement."),
    pendant: async (p) => {
      await saisir(p, 'input[type=text]', 'Je ne trouve pas mon attestation');
      await pause(600);
      await toucher(p, 'button:has-text("Envoyer la demande")', { sansClic: true });
      await pause(900);
      await defilerTexte(p, 'Joindre directement', 260);
    } },

  { id: '18-aide', legende: t('Le « Mode d’emploi » explique tout en détail'),
    voix: t(selon("Dans le même menu, le mode d'emploi explique tout cela en détail.", "Juste au-dessus, le mode d'emploi explique tout cela en détail.")),
    pendant: async (p) => {
      await p.evaluate(() => window.scrollTo({ top: 0, behavior: 'smooth' }));
      if (!PC) { await toucher(p, 'nav[aria-label="Accès rapide"] button'); await pause(900); }
      else { await pause(900); }
      await toucher(p, 'a[href$="/aide"]:visible', { sansClic: true });
    } },

  { id: '19-deconnexion', legende: t('Pour finir : {touchez} votre nom, puis « Déconnexion »'),
    voix: t(selon("Pour finir, touchez votre nom, en bas du menu, puis : déconnexion. C'est important sur un téléphone partagé.",
                  "Pour finir, cliquez sur votre nom, en bas du menu, puis : déconnexion. C'est important sur un ordinateur partagé.")),
    pendant: async (p) => {
      await pause(1800);
      await toucher(p, 'button[x-on\\:click="menu = !menu"]:visible');
      await pause(1000);
      await toucher(p, 'button:has-text("Déconnexion"):visible');
      await p.waitForURL('**/login');
    } },

  { id: '20-fin', legende: t(''),
    voix: t("Merci. Votre espace Amanah vous attend."),
    avant: async (p) => { await p.setContent(carte('Amanah', [{ t: 'amanah.waqfdolelxamxam.sn' }, { t: 'Waqf Dolel Xamxam · And Dox S.A.', petit: true }])); } },
];

// ---- Voix -------------------------------------------------------------------
function dureeWav(fichier) {
  const b = fs.readFileSync(fichier);
  const octetsParSeconde = b.readUInt32LE(28);
  let i = 12;
  while (i < b.length - 8) {
    const id = b.toString('ascii', i, i + 4), taille = b.readUInt32LE(i + 4);
    if (id === 'data') return taille / octetsParSeconde;
    i += 8 + taille;
  }
  throw new Error('WAV illisible : ' + fichier);
}

function preparerVoix() {
  const dossier = path.join(ICI, 'voix');
  fs.mkdirSync(dossier, { recursive: true });
  fs.writeFileSync(path.join(ICI, 'repliques.json'), JSON.stringify(SCENES.map((s) => ({ id: s.id, voix: s.voix }))), 'utf8');
  execFileSync('powershell.exe', ['-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', path.join(ICI, 'voix.ps1'), path.join(ICI, 'repliques.json'), dossier], { stdio: 'inherit' });
  for (const s of SCENES) { s.wav = path.join(dossier, s.id + '.wav'); s.duree = dureeWav(s.wav); }
}

// ---- Tournage ---------------------------------------------------------------
async function tourner() {
  const navigateur = await chromium.launch({ channel: 'msedge', headless: true });
  const dossierVideo = path.join(ICI, 'rush');
  fs.rmSync(dossierVideo, { recursive: true, force: true });
  const ctx = await navigateur.newContext({
    viewport: { width: LARGEUR, height: HAUTEUR }, locale: 'fr-FR', hasTouch: false,
    recordVideo: { dir: dossierVideo, size: { width: LARGEUR, height: HAUTEUR } },
  });
  await ctx.addInitScript(HABILLAGE);
  // Une page d'aperçu servie sur la même origine : elle montre un PDF de
  // l'application dans un cadre, sous le sous-titre.
  await ctx.route('**/__apercu**', (route) => {
    const doc = new URL(route.request().url()).searchParams.get('doc');
    route.fulfill({ contentType: 'text/html; charset=utf-8', body: `<!doctype html><html><head><meta charset="utf-8"></head>
      <body style="margin:0;background:#525659"><iframe src="${doc}#view=${PC ? 'Fit' : 'FitH'}&toolbar=0" style="border:0;width:100vw;height:100vh"></iframe></body></html>` });
  });
  const p = await ctx.newPage();
  const t0 = Date.now();

  for (const s of SCENES) {
    if (s.avant) await s.avant(p);
    await sousTitre(p, s.legende);
    s.debut = (Date.now() - t0) / 1000;
    const fin = Date.now() + s.duree * 1000 + 700;
    if (s.pendant) {
      try {
        await s.pendant(p);
      } catch (e) {
        // L'écran au moment de l'échec dit presque toujours pourquoi.
        await p.screenshot({ path: path.join(ICI, `echec-${FORMAT}-${s.id}.png`) }).catch(() => {});
        throw e;
      }
    }
    const reste = fin - Date.now();
    if (reste > 0) await pause(reste);
    console.log(`${s.id}  début ${s.debut.toFixed(1)} s  voix ${s.duree.toFixed(1)} s`);
  }
  await pause(800);
  const video = await p.video().path();
  await ctx.close();
  await navigateur.close();
  return video;
}

// ---- Montage ----------------------------------------------------------------
function monter(video) {
  const derniere = SCENES[SCENES.length - 1];
  const fin = derniere.debut + derniere.duree + 2;
  const provisoire = SORTIE.replace(/\.mp4$/, '.en-cours.mp4');
  const args = ['-y', '-loglevel', 'error', '-i', video];
  SCENES.forEach((s) => args.push('-i', s.wav));
  const pistes = SCENES.map((s, i) => `[${i + 1}:a]adelay=${Math.round(s.debut * 1000)}:all=1[a${i}]`).join(';');
  const melange = SCENES.map((_, i) => `[a${i}]`).join('') + `amix=inputs=${SCENES.length}:normalize=0[voix]`;
  args.push('-filter_complex', `${pistes};${melange}`, '-map', '0:v', '-map', '[voix]',
    '-c:v', 'libx264', '-preset', 'slow', '-crf', '20', '-pix_fmt', 'yuv420p', '-r', '25',
    '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart',
    // L'enregistrement peut se prolonger sur un écran figé : on coupe juste
    // après la dernière phrase.
    '-t', fin.toFixed(2), provisoire);
  execFileSync(FFMPEG, args, { stdio: 'inherit' });
  // Encodé à côté puis renommé : un lecteur qui tient l'ancienne vidéo
  // ouverte ne fait pas échouer tout le tournage.
  try {
    fs.renameSync(provisoire, SORTIE);
  } catch (e) {
    throw new Error(`Impossible de remplacer ${SORTIE} (ouverte dans un lecteur ?). La nouvelle vidéo est ici : ${provisoire}`);
  }
  // L'image d'attente du lecteur : la carte de titre, trois secondes après le début.
  execFileSync(FFMPEG, ['-y', '-loglevel', 'error', '-ss', '3', '-i', SORTIE,
    '-frames:v', '1', '-q:v', '4', SORTIE.replace(/\.mp4$/, '.jpg')], { stdio: 'inherit' });
}

(async () => {
  if (!MDP || !NOUVEAU) throw new Error('MDP et NOUVEAU sont requis.');
  preparerVoix();
  const video = await tourner();
  monter(video);
  console.log('Vidéo : ' + SORTIE);
})().catch((e) => { console.error(e); process.exit(1); });
