// Agendaweergave en agenda-export, gedeeld door product.html en account.html.
// Seizoen 2027 als voorbeeld: juli is zomerstop; twee trainingen zijn testdag.

const AGENDA_MAANDEN = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
const AGENDA_DAGKOP = ['ma', 'di', 'wo', 'do', 'vr', 'za', 'zo'];
const ZOMERSTOP = [6]; // juli

// Trainingsdagen (dagnummers) van een maand in 2027 op weekdag wd.
function agendaDagen(m, wd) {
  if (ZOMERSTOP.includes(m)) return [];
  const uit = [];
  for (let d = 1; d <= new Date(2027, m + 1, 0).getDate(); d++) if (new Date(2027, m, d).getDay() === wd) uit.push(d);
  return uit;
}

// Testdagen in dit voorbeeld: de eerste training van maart en van juni.
function agendaTestdagen(wd) {
  return [[2, agendaDagen(2, wd)[0]], [5, agendaDagen(5, wd)[0]]];
}
const agendaIsTest = (wd, m, d) => agendaTestdagen(wd).some(([tm, td]) => tm === m && td === d);

// Eén maandkalender. opties: { vandaag: [m, d], uit: [[m, d], ...], onder: 'html onder de kop' }
function agendaMaand(m, wd, opties = {}) {
  const dagen = agendaDagen(m, wd);
  const uit = (opties.uit || []).filter(([um]) => um === m).map(([, d]) => d);
  const [vm, vd] = opties.vandaag || [-1, -1];
  const eerste = (new Date(2027, m, 1).getDay() + 6) % 7; // maandag = 0
  const aantal = new Date(2027, m + 1, 0).getDate();
  let cellen = AGENDA_DAGKOP.map(k => `<span class="ag-kop">${k}</span>`).join('');
  for (let i = 0; i < eerste; i++) cellen += '<span></span>';
  for (let d = 1; d <= aantal; d++) {
    const kl = ['ag-dag'];
    let titel = '';
    if (dagen.includes(d)) {
      kl.push('ag-training'); titel = 'Training';
      if (agendaIsTest(wd, m, d)) { kl.push('ag-test'); titel = 'Testdag'; }
      if (uit.includes(d)) { kl.push('ag-uit'); titel = 'Ging niet door'; }
      if (m < vm || (m === vm && d < vd)) kl.push('ag-geweest');
    }
    if (m === vm && d === vd) kl.push('ag-vandaag');
    cellen += `<span class="${kl.join(' ')}"${titel ? ` title="${titel}"` : ''}>${d}</span>`;
  }
  const naam = AGENDA_MAANDEN[m][0].toUpperCase() + AGENDA_MAANDEN[m].slice(1);
  const zomer = ZOMERSTOP.includes(m);
  return `<div class="ag-maand${zomer ? ' ag-zomer' : ''}">
    <div class="ag-titel"><b>${naam} 2027</b>${opties.onder ? `<span>${opties.onder}</span>` : ''}</div>
    <div class="ag-raster">${cellen}</div>
    ${zomer ? '<div class="ag-noot">Zomerstop: geen trainingen, geen incasso</div>' : ''}
  </div>`;
}

const AGENDA_LEGENDA = `<div class="ag-legenda">
  <span><i class="ag-dag ag-training"></i>Training</span>
  <span><i class="ag-dag ag-training ag-test"></i>Testdag</span>
  <span><i class="ag-dag ag-training ag-uit"></i>Ging niet door</span>
  <span><i class="ag-dag ag-vandaag"></i>Vandaag</span>
</div>`;

// Agendabestand (.ics) met alle trainingen vanaf een datum tot de zomerstop.
// trainingen: [{ datum: Date, start: '18:00', eind: '19:15', titel, plaats, notitie }]
function agendaIcs(trainingen) {
  const t = (d, hhmm) => `${d.getFullYear()}${String(d.getMonth() + 1).padStart(2, '0')}${String(d.getDate()).padStart(2, '0')}T${hhmm.replace(':', '')}00`;
  const esc = s => String(s).replace(/[\\;,]/g, c => '\\' + c).replace(/\n/g, '\\n');
  const regels = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Grovia//Trainingen (mock-up)//NL', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:Grovia trainingen'];
  trainingen.forEach((tr, i) => regels.push(
    'BEGIN:VEVENT',
    `UID:mockup-${t(tr.datum, tr.start)}-${i}@grovia.nl`,
    `DTSTAMP:20270113T120000Z`,
    `DTSTART;TZID=Europe/Amsterdam:${t(tr.datum, tr.start)}`,
    `DTEND;TZID=Europe/Amsterdam:${t(tr.datum, tr.eind)}`,
    `SUMMARY:${esc(tr.titel)}`,
    `LOCATION:${esc(tr.plaats)}`,
    `DESCRIPTION:${esc(tr.notitie || '')}`,
    'END:VEVENT'));
  regels.push('END:VCALENDAR');
  return regels.join('\r\n');
}

function agendaDownload(bestandsnaam, ics) {
  const url = URL.createObjectURL(new Blob([ics], { type: 'text/calendar;charset=utf-8' }));
  const a = document.createElement('a');
  a.href = url; a.download = bestandsnaam;
  document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

// Alle trainingsdatums vanaf [m, d] tot de zomerstop, zonder uitgevallen trainingen.
function agendaVanaf(wd, [vm, vd], uit = []) {
  const lijst = [];
  for (let m = vm; m < 6; m++) agendaDagen(m, wd).forEach(d => {
    if (m === vm && d < vd) return;
    if (uit.some(([um, ud]) => um === m && ud === d)) return;
    lijst.push({ datum: new Date(2027, m, d), test: agendaIsTest(wd, m, d) });
  });
  return lijst;
}
