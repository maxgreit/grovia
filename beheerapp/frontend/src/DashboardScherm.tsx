import { useEffect, useState } from "react";

// Dashboard met Aandacht nodig (GRO-119). De cijfers komen uit WooCommerce via de koppeling (GRO-117);
// de statussen zijn die van WooCommerce, zodat ze naast de tellingen daar te leggen zijn.

type Maand = { maand: string; actief: number; nieuw: number; gestopt: number };
type Item = {
  soort: "incasso" | "pauze" | "geen_incasso";
  abonnement_id: number;
  woo_abonnement_id: number | null;
  academie_code: string;
  tekst: string;
  toelichting: string;
};
type Vakantie = { omschrijving: string; van: string; tot: string; academie_code: string | null; loopt: boolean };
type Dashboard = {
  vandaag: string;
  maand: string;
  tegels: {
    actief: number;
    actief_per_academie: Record<string, number>;
    wacht_op_betaling: number;
    gepauzeerd: number;
    loopt_af: number;
    beeindigd: number;
    opgezegd_in_maand: number;
    ontvangen: { totaal_cent: number; abonnementen_cent: number; los_cent: number };
  };
  per_maand: Maand[];
  aandacht: { items: Item[]; vakanties: Vakantie[]; pauzeaanvragen: number };
};

const ACADEMIES: [string, string][] = [
  ["", "Alle academies"],
  ["KA", "Kolping"],
  ["SU", "Schagen United"],
  ["SVW", "SVW'27"],
];
const ACADEMIENAAM: Record<string, string> = { KA: "Kolping", SU: "Schagen United", SVW: "SVW'27" };
// Kleur van de stip per soort; de tekst zegt altijd ook wat het is.
const SOORT: Record<Item["soort"], { kop: string; klasse: string }> = {
  incasso: { kop: "Incasso mislukt", klasse: "fout" },
  geen_incasso: { kop: "Geen volgende incasso", klasse: "fout" },
  pauze: { kop: "Pauze loopt af", klasse: "wacht" },
};

const euro = (cent: number) =>
  (cent / 100).toLocaleString("nl-NL", { style: "currency", currency: "EUR", maximumFractionDigits: 0 });
const datum = (iso: string) =>
  new Date(`${iso.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL", { day: "numeric", month: "short" });
const maandNaam = (ym: string, kort = false) =>
  new Date(`${ym}-15T12:00:00`).toLocaleDateString("nl-NL", kort ? { month: "short" } : { month: "long", year: "numeric" });
function verschuif(ym: string, stap: number): string {
  const [j, m] = ym.split("-").map(Number);
  const d = new Date(j, m - 1 + stap, 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
}

export default function DashboardScherm() {
  const [maand, setMaand] = useState<string | null>(null);
  const [academie, setAcademie] = useState("");
  const [d, setD] = useState<Dashboard | null>(null);
  const [fout, setFout] = useState<string | null>(null);

  useEffect(() => {
    const p = new URLSearchParams();
    if (maand) p.set("maand", maand);
    if (academie) p.set("academie", academie);
    let weg = false;
    fetch(`/api/dashboard?${p}`, { credentials: "same-origin" }).then(async (a) => {
      if (weg) return;
      if (!a.ok) {
        setFout(a.status === 403 ? "Je hebt nog geen toegang." : `Het dashboard laden lukte niet (${a.status}).`);
        return;
      }
      setFout(null);
      setD(await a.json());
    });
    return () => {
      weg = true;
    };
  }, [maand, academie]);

  const huidig = d?.vandaag.slice(0, 7);
  const t = d?.tegels;
  return (
    <>
      <div className="kop">
        <h1>Dashboard</h1>
        <p>Uit WooCommerce, bijgewerkt bij elke wijziging en elke nacht.</p>
      </div>
      <div className="balk">
        <div className="knoppen">
          <button className="knop" aria-label="Vorige maand" onClick={() => d && setMaand(verschuif(d.maand, -1))}>
            ‹
          </button>
          <b className="dash-maand">{d ? maandNaam(d.maand) : "…"}</b>
          <button
            className="knop"
            aria-label="Volgende maand"
            disabled={!d || d.maand === huidig}
            onClick={() => d && setMaand(verschuif(d.maand, 1))}
          >
            ›
          </button>
        </div>
        <select className="keuze" value={academie} onChange={(e) => setAcademie(e.target.value)}>
          {ACADEMIES.map(([code, naam]) => (
            <option key={code} value={code}>
              {naam}
            </option>
          ))}
        </select>
      </div>
      {fout && <div className="melding">{fout}</div>}
      {d && t && (
        <>
          <div className="dash-tegels">
            <a className="kaart dash-tegel" href="#abonnementen">
              <div className="label">Actieve abonnementen</div>
              <div className="waarde">{t.actief}</div>
              <small className="stil">
                {Object.entries(t.actief_per_academie)
                  .map(([code, n]) => `${n} ${ACADEMIENAAM[code] ?? code}`)
                  .join(" · ") || "Nog geen"}
              </small>
            </a>
            <div className="kaart dash-tegel">
              <div className="label">Ontvangen in {maandNaam(d.maand, true)}</div>
              <div className="waarde">{euro(t.ontvangen.totaal_cent)}</div>
              <small className="stil">
                {euro(t.ontvangen.abonnementen_cent)} abonnementen · {euro(t.ontvangen.los_cent)} losse orders
              </small>
            </div>
            <div className="kaart dash-tegel">
              <div className="label">Gepauzeerd vandaag</div>
              <div className="waarde">{t.gepauzeerd}</div>
              <small className="stil">
                Los daarvan {t.wacht_op_betaling} {t.wacht_op_betaling === 1 ? "wacht" : "wachten"} op betaling
              </small>
            </div>
            <div className="kaart dash-tegel">
              <div className="label">Opgezegd, loopt nog af</div>
              <div className="waarde">{t.loopt_af}</div>
              <small className="stil">
                {t.opgezegd_in_maand} opgezegd in {maandNaam(d.maand, true)} · {t.beeindigd} beëindigd
              </small>
            </div>
          </div>
          <div className="dash-raster">
            <div className="paneel">
              <h2 className="paneel-kop">Actieve abonnementen per maand</h2>
              <p className="stil klein dash-uitleg">
                Aan het eind van elke maand, inclusief wacht op betaling. Van {maandNaam(d.per_maand[0].maand)} tot en
                met {maandNaam(d.per_maand[d.per_maand.length - 1].maand)}.
              </p>
              <Staafgrafiek reeks={d.per_maand} />
            </div>
            <Aandacht a={d.aandacht} />
          </div>
        </>
      )}
    </>
  );
}

// Een ronde stap (1, 2, 5, 10, 20, ...) voor ongeveer drie hulplijnen.
function rondeStap(max: number): number {
  const ruw = Math.max(1, max / 3);
  const macht = Math.pow(10, Math.floor(Math.log10(ruw)));
  return ([1, 2, 5, 10].find((f) => f * macht >= ruw) ?? 10) * macht;
}

function Staafgrafiek({ reeks }: { reeks: Maand[] }) {
  const [hover, setHover] = useState<number | null>(null);
  const [tabel, setTabel] = useState(false);
  const max = Math.max(1, ...reeks.map((m) => m.actief));
  const stap = rondeStap(max);
  const top = stap * Math.ceil(max / stap);
  const B = 560, H = 200, links = 34, onder = 22, boven = 8;
  const breedte = (B - links) / reeks.length;
  const y = (v: number) => boven + (H - boven - onder) * (1 - v / top);
  if (tabel)
    return (
      <>
        <table className="tabel dash-tabel">
          <thead>
            <tr>
              <th>Maand</th>
              <th className="getal">Actief</th>
              <th className="getal">Nieuw</th>
              <th className="getal">Gestopt</th>
            </tr>
          </thead>
          <tbody>
            {reeks.map((m) => (
              <tr key={m.maand}>
                <td>{maandNaam(m.maand)}</td>
                <td className="getal">{m.actief}</td>
                <td className="getal">{m.nieuw}</td>
                <td className="getal">{m.gestopt}</td>
              </tr>
            ))}
          </tbody>
        </table>
        <button className="knop dash-wissel" onClick={() => setTabel(false)}>
          Toon grafiek
        </button>
      </>
    );
  const h = hover !== null ? reeks[hover] : null;
  return (
    <div className="dash-grafiek">
      <svg viewBox={`0 0 ${B} ${H}`} role="img" aria-label="Actieve abonnementen per maand">
        {Array.from({ length: Math.round(top / stap) + 1 }, (_, i) => i * stap).map((v) => (
          <g key={v}>
            <line x1={links} x2={B} y1={y(v)} y2={y(v)} className="dash-lijn" />
            <text x={links - 6} y={y(v) + 4} textAnchor="end" className="dash-as">
              {v}
            </text>
          </g>
        ))}
        {reeks.map((m, i) => {
          const x = links + i * breedte + breedte * 0.2;
          const w = breedte * 0.6;
          const hoog = Math.max(0, H - onder - y(m.actief));
          const r = Math.min(4, w / 2, hoog);
          return (
            <g key={m.maand} onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)}>
              <rect x={links + i * breedte} y={boven} width={breedte} height={H - boven} fill="transparent" />
              {hoog > 0 && (
                <path
                  className={`dash-staaf ${hover === i ? "aan" : ""}`}
                  d={`M${x},${H - onder} V${y(m.actief) + r} q0,-${r} ${r},-${r} H${x + w - r} q${r},0 ${r},${r} V${H - onder} Z`}
                />
              )}
              <text x={links + i * breedte + breedte / 2} y={H - 6} textAnchor="middle" className="dash-as">
                {maandNaam(m.maand, true)}
              </text>
            </g>
          );
        })}
      </svg>
      {h && hover !== null && (
        <div
          className="dash-tip"
          style={{ left: `${((links + (hover + 0.5) * breedte) / B) * 100}%`, top: `${(y(h.actief) / H) * 100}%` }}
        >
          <b>{maandNaam(h.maand)}</b>
          <span>{h.actief} actief</span>
          <span>
            {h.nieuw} nieuw · {h.gestopt} gestopt
          </span>
        </div>
      )}
      <button className="knop dash-wissel" onClick={() => setTabel(true)}>
        Toon als tabel
      </button>
    </div>
  );
}

function Aandacht({ a }: { a: Dashboard["aandacht"] }) {
  const leeg = a.items.length === 0 && a.vakanties.length === 0 && a.pauzeaanvragen === 0;
  return (
    <div className="paneel">
      <h2 className="paneel-kop">Aandacht nodig</h2>
      <p className="stil klein dash-uitleg">Wat opgepakt moet worden. Klik om het abonnement te openen.</p>
      {leeg && <p className="stil">Niets op dit moment.</p>}
      <div className="dash-lijst">
        {a.pauzeaanvragen > 0 && (
          <a className="dash-rij" href="#pauzes">
            <span className="dash-stip wacht" />
            <span className="dash-rij-tekst">
              {a.pauzeaanvragen} {a.pauzeaanvragen === 1 ? "pauzeaanvraag wacht" : "pauzeaanvragen wachten"} op een
              besluit
              <small>Van ouders, via de website</small>
            </span>
            <span className="stil">›</span>
          </a>
        )}
        {a.items.map((i) => (
          <a key={`${i.soort}-${i.abonnement_id}`} className="dash-rij" href={`#abonnementen/${i.abonnement_id}`}>
            <span className={`dash-stip ${SOORT[i.soort].klasse}`} />
            <span className="dash-rij-tekst">
              {i.tekst}
              <small>
                {i.toelichting} · {ACADEMIENAAM[i.academie_code] ?? i.academie_code}
                {i.woo_abonnement_id ? ` · #${i.woo_abonnement_id}` : ""}
              </small>
            </span>
            <span className="stil">›</span>
          </a>
        ))}
        {a.vakanties.map((v) => (
          <a key={`${v.van}-${v.omschrijving}-${v.academie_code}`} className="dash-rij" href="#academies">
            <span className="dash-stip" />
            <span className="dash-rij-tekst">
              {v.omschrijving} {datum(v.van)} – {datum(v.tot)}
              <small>
                {v.loopt ? "Loopt nu" : "Komt eraan"} · geen training
                {v.academie_code ? ` bij ${ACADEMIENAAM[v.academie_code] ?? v.academie_code}` : " bij alle academies"}
              </small>
            </span>
            <span className="stil">›</span>
          </a>
        ))}
      </div>
    </div>
  );
}
