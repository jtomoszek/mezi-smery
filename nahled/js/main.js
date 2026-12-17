// MEZI/SMĚRY — interakce a animace (podle šablony itconf.framer.website)

// =====================================================================
// PROGRAM ROČNÍKU 2027 — JEDINÝ ZDROJ PRAVDY
// Z tohoto rozpisu se generuje tabulka programu (obě záložky)
// i karty v sekci Přednášející, aby se nemohly rozejít.
// Zdroj: „MS3 program na web.xlsx“ (17. 12.)
// =====================================================================
const PROGRAM = {
  patek: [
    { cas: '10:00 – 10:45', nazev: 'Ordinace v klidu: Jak předcházet problémům dřív, než vzniknou', kdo: ['JUDr. Václav Janalík, MHA'] },
    { cas: '10:45 – 11:30', nazev: 'Když každý táhne jiným směrem: Jak vytvořit společný rozhodovací kompas ambulance', kdo: ['Mgr. et Bc. Jindra Hraško Brousková, MBA'] },
    { cas: '11:30 – 12:30', nazev: 'Novinky v účetnictví a daňovém poradenství', kdo: ['Ing. Barbora Bujnochová'] },
    { cas: '12:30 – 13:00', nazev: 'Paragrafy v ambulanci a jak na to', kdo: ['Ing. Jana Svobodová', 'Mgr. Marcela Šimíková, MBA'] },
    { cas: '13:00 – 13:30', nazev: 'Inositol', kdo: ['Michal Vágner'] },
    { cas: '13:30 – 14:00', nazev: 'Když chybují jiní: Prevence stížností a disciplinárních řízení', kdo: ['MUDr. Bc. Lucia Ihnát Rudinská, Ph.D., MBA, LL.M.'] },
    { cas: '14:00 – 14:30', nazev: 'Přestávka', prestavka: true },
    { cas: '14:30 – 15:00', nazev: 'Obezita v souvislostech', kdo: ['Ing. Petra Ježová'] },
    { cas: '15:00 – 16:00', nazev: 'Základy trestního práva pro lékaře', kdo: ['Mgr. Ing. Jan Zonek'] },
    { cas: '16:00 – 16:45', nazev: 'Léčíme pacienta, nebo snímek? Soudobý pohled na management bolesti zad: od struktury k funkci.', kdo: ['Mgr. Daniel Pejčoch'] },
    { cas: '16:45 – 17:15', nazev: 'Jak na bolest z pohledu ortopeda', kdo: ['MUDr. David Čmelík'] },
    { cas: '17:15 – 17:30', nazev: 'Přestávka', prestavka: true },
    { cas: '17:30 – 18:00', nazev: 'Omega-3: Mořské bohatství pro lidské zdraví', kdo: ['Ing. Lenka Rašková'] },
    { cas: '18:00 – 18:30', nazev: 'Zdraví a finance v souvislostech, poradenství a empatie', kdo: ['Milan Loprais'] },
    { cas: '18:30 – 19:00', nazev: 'Neurolingvistika v endokrinologické praxi', kdo: ['Ondrej Dovalovský'] },
    { cas: '19:00 – 19:30', nazev: 'AI v provozu ambulance: Novinky a sdílení zkušeností', kdo: ['Ing. Jan Rychtar'] },
    { cas: '19:30 – 19:55', nazev: 'Hormonální joga na dobrou noc', kdo: ['Mgr. Linda Lacinová'] },
    { cas: '20:00', nazev: 'Večeře', prestavka: true },
  ],
  sobota: [
    { cas: '8:30 – 9:00', nazev: 'Brand-Marketing', kdo: ['Jakub Tomoszek'] },
    { cas: '9:00 – 9:40', nazev: 'Zátěžový test: převzetí kardiologické ambulance v praxi', kdo: ['MUDr. Jan Pavlas'] },
    { cas: '9:40 – 10:00', nazev: 'Check out', prestavka: true },
    { cas: '10:00 – 12:00', nazev: 'Práva pacienta a zdravotníka: Co smím, co musím a co mohu odmítnout?', kdo: ['MUDr. Mgr. Dagmar Záleská'] },
    { cas: '12:00 – 12:45', nazev: 'Oběd', prestavka: true },
    { cas: '12:45 – 14:15', nazev: 'Neurobiologie vztahové vazby a její význam pro endokrinní a metabolické zdraví', kdo: ['PhDr. Petr Štěpaník'] },
    { cas: '14:15 – 15:00', nazev: 'Mýty a fakta zdravé výživy', kdo: ['Bc. Adéla Francírková DiS.'] },
    { cas: '15:00 – 15:30', nazev: 'Nejen medicinální konopí', kdo: ['Mgr. Petr Polanský'] },
  ],
};

(function vykresliProgram() {
  const esc = (t) => { const d = document.createElement('div'); d.textContent = t; return d.innerHTML; };

  // tabulka programu
  for (const [den, polozky] of Object.entries(PROGRAM)) {
    const cil = document.getElementById('day-' + den);
    if (!cil) continue;
    cil.innerHTML = polozky.map((p) =>
      '<div class="agenda-row' + (p.prestavka ? ' is-break' : '') + ' reveal">'
      + '<span class="a-time">' + esc(p.cas) + '</span>'
      + '<div class="a-body"><h4>' + esc(p.nazev.toUpperCase()) + '</h4>'
      + (p.kdo ? '<p>' + esc(p.kdo.join(', ')) + '</p>' : '')
      + '</div></div>').join('');
  }

  // karty přednášejících (unikátní, v pořadí programu; garantka je v HTML zvlášť)
  const grid = document.getElementById('speakers-grid');
  if (!grid) return;
  const videni = new Set();
  const karty = [];
  for (const polozky of Object.values(PROGRAM)) {
    for (const p of polozky) {
      if (!p.kdo) continue;
      for (const jmeno of p.kdo) {
        if (videni.has(jmeno)) continue;
        videni.add(jmeno);
        const zaklad = jmeno.split(',')[0].trim();
        const slova = zaklad.split(/\s+/).filter((w) => !w.includes('.') && /^\p{Lu}/u.test(w));
        const inicialy = (slova.length ? slova[0][0] + slova[slova.length - 1][0] : jmeno[0]).toUpperCase();
        karty.push(
          '<div class="speaker reveal" style="--d:.' + String((karty.length % 3) * 6).padStart(2, '0') + 's">'
          + '<div class="speaker-photo" data-initials="' + esc(inicialy) + '"></div>'
          + '<h4>' + esc(jmeno.toUpperCase()) + '</h4>'
          + '<p>' + esc(p.nazev.toUpperCase()) + '</p>'
          + '</div>');
      }
    }
  }
  grid.insertAdjacentHTML('beforeend', karty.join(''));
})();

// Zarovnání prvního "okna": hero + dlaždice končí přesně tam,
// kde končí sticky sloupec (spodní hrany KDY/KDE/PRO KOHO a REGISTRACE lícují)
function syncHeroHeight() {
  const hero = document.querySelector('.hero-card');
  const sticky = document.querySelector('.side-sticky');
  const tile = document.querySelector('.tile');
  if (!hero || !sticky || !tile) return;

  if (window.innerWidth > 1100) {
    const gap = 10;
    hero.style.minHeight = (sticky.offsetHeight - tile.offsetHeight - gap) + 'px';
  } else {
    hero.style.minHeight = '';
  }
}

window.addEventListener('resize', syncHeroHeight);
window.addEventListener('load', syncHeroHeight);
syncHeroHeight();

// Scroll-reveal: prvky s .reveal se objeví při vstupu do viewportu
const observer = new IntersectionObserver(
  (entries) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.classList.add('in');
        observer.unobserve(entry.target);
      }
    });
  },
  { threshold: 0.12, rootMargin: '0px 0px -40px 0px' }
);

document.querySelectorAll('.reveal').forEach((el) => observer.observe(el));

// Přepínání dnů programu
const dayButtons = document.querySelectorAll('.day-btn');
const agendas = document.querySelectorAll('.agenda');

dayButtons.forEach((btn) => {
  btn.addEventListener('click', () => {
    dayButtons.forEach((b) => b.classList.remove('active'));
    btn.classList.add('active');

    agendas.forEach((a) => a.classList.remove('active'));
    const target = document.getElementById('day-' + btn.dataset.day);
    target.classList.add('active');

    // řádky nově zobrazeného dne rovnou odhalit
    target.querySelectorAll('.reveal').forEach((el) => el.classList.add('in'));
  });
});

// Lightbox pro galerie (fotky odkazované z .g-item)
const gItems = [...document.querySelectorAll('.g-item')];
if (gItems.length) {
  const lb = document.createElement('div');
  lb.className = 'lightbox';
  lb.innerHTML = '<button class="lb-btn lb-close" aria-label="Zavřít">✕</button>' +
    '<button class="lb-btn lb-prev" aria-label="Předchozí">←</button>' +
    '<img alt="Fotografie z akce">' +
    '<button class="lb-btn lb-next" aria-label="Další">→</button>';
  document.body.appendChild(lb);
  const img = lb.querySelector('img');
  let idx = 0;

  const show = (i) => {
    idx = (i + gItems.length) % gItems.length;
    img.src = gItems[idx].getAttribute('href');
    lb.classList.add('open');
  };
  const close = () => lb.classList.remove('open');

  gItems.forEach((a, i) => a.addEventListener('click', (e) => { e.preventDefault(); show(i); }));
  lb.querySelector('.lb-close').addEventListener('click', close);
  lb.querySelector('.lb-prev').addEventListener('click', () => show(idx - 1));
  lb.querySelector('.lb-next').addEventListener('click', () => show(idx + 1));
  lb.addEventListener('click', (e) => { if (e.target === lb) close(); });
  document.addEventListener('keydown', (e) => {
    if (!lb.classList.contains('open')) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowLeft') show(idx - 1);
    if (e.key === 'ArrowRight') show(idx + 1);
  });
}

// FAQ: nechat otevřenou vždy jen jednu položku
document.querySelectorAll('.faq-item').forEach((item) => {
  item.addEventListener('toggle', () => {
    if (item.open) {
      document.querySelectorAll('.faq-item[open]').forEach((other) => {
        if (other !== item) other.open = false;
      });
    }
  });
});
