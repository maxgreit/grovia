// Academiestijl, gedeeld door product.html en account.html.
// Stijl, logo's en foto's komen van de academiepagina's op grovia.nl.
// Trainingstijden van Kolping en SVW'27 zijn voorbeelden.
const UP = 'https://grovia.nl/wp-content/uploads/';
const ACADEMIES = {
  schagen: { naam: 'Schagen United Academie', kort: 'Schagen United', accent: '#FEDF32', hover: '#F0CF14', op: '#000', zacht: '#FFF9D6',
    logo: UP + '2026/03/schagen_united_academie_logo_transparant.png', hero: UP + '2026/07/WhatsApp-Image-2026-06-28-at-12.21.35-scaled-e1782934543447.jpeg',
    tweede: '#1A1A1A', club: 'Schagen United', wd: 1, dag: 'maandag', tijd: '18:00 – 19:15' },
  kolping: { naam: 'Kolping Academie', kort: 'Kolping', accent: '#E63812', hover: '#C92F0E', op: '#fff', zacht: '#FDEBE6',
    logo: UP + '2026/02/logo-kolpingacademie-blauw.png', hero: UP + '2026/01/kolpingacademie-ls-_0034_image00040-e1782934000229.jpg',
    tweede: '#1F3C88', club: 'Kolping Boys', wd: 3, dag: 'woensdag', tijd: '17:30 – 18:45' },
  svw: { naam: "SVW'27 Academie", kort: "SVW'27", accent: '#518F34', hover: '#447A2B', op: '#000', zacht: '#E9F2E4',
    logo: UP + '2026/09/ChatGPT-Image-26-sep-2026-09_52_52-600x649.png', hero: UP + '2026/08/1287.jpg',
    tweede: '#1A1A1A', club: "SVW'27", wd: 6, dag: 'zaterdag', tijd: '09:30 – 10:45' },
};

let laatsteAcademie = 'schagen';

// Zet de vormgeving: een academie, of 'grovia' voor de Grovia-huisstijl met de
// inhoud van de laatst gekozen academie. Vult elementen met data-aca="naam|kort|tijd|dag|club".
function pasAcademieToe(sleutel) {
  const grovia = sleutel === 'grovia';
  if (!grovia) laatsteAcademie = sleutel;
  const aca = ACADEMIES[laatsteAcademie];
  document.body.classList.toggle('aca', !grovia);
  const st = document.body.style;
  if (grovia) {
    ['--oranje', '--oranje-hover', '--oranje-tekst', '--op-accent', '--accent-zacht', '--hero', '--tint', '--tweede'].forEach(v => st.removeProperty(v));
  } else {
    st.setProperty('--oranje', aca.accent); st.setProperty('--oranje-hover', aca.hover); st.setProperty('--oranje-tekst', 'var(--inkt)');
    st.setProperty('--op-accent', aca.op); st.setProperty('--accent-zacht', aca.zacht); st.setProperty('--tweede', aca.tweede);
    st.setProperty('--hero', `url("${aca.hero}")`); st.setProperty('--tint', '#FEDF32');
    const logo = document.getElementById('acaLogo');
    if (logo) { logo.src = aca.logo; logo.alt = aca.naam; }
  }
  const tekst = { naam: aca.naam, kort: aca.kort, tijd: `${aca.dag} ${aca.tijd}`, dag: aca.dag, club: aca.club };
  document.querySelectorAll('[data-aca]').forEach(e => { if (tekst[e.dataset.aca] !== undefined) e.textContent = tekst[e.dataset.aca]; });
  const sel = document.getElementById('stijl'); if (sel) sel.value = sleutel;
  try { const u = new URL(location); u.searchParams.set('academie', sleutel); history.replaceState(null, '', u); } catch (e) {}
  // Links naar product en Mijn account houden de gekozen academie vast.
  document.querySelectorAll('a[href^="product.html"], a[href^="account.html"]').forEach(l => {
    const [pad, hash] = l.getAttribute('href').split('#');
    l.setAttribute('href', pad.split('?')[0] + '?academie=' + sleutel + (hash ? '#' + hash : ''));
  });
  return aca;
}

// Koppelt het keuzemenu #stijl en leest ?academie= uit de link.
function startAcademie(naWissel) {
  const sel = document.getElementById('stijl');
  if (sel) sel.onchange = () => naWissel(pasAcademieToe(sel.value));
  const gevraagd = new URLSearchParams(location.search).get('academie');
  naWissel(pasAcademieToe(ACADEMIES[gevraagd] || gevraagd === 'grovia' ? gevraagd : 'schagen'));
}
