import { useEffect, useState } from "react";
import Staafgrafiek from "./Staafgrafiek";
import { metTest } from "./testmodus";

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
    fetch(metTest(`/api/dashboard?${p}`), { credentials: "same-origin" }).then(async (a) => {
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
              <Staafgrafiek
                naam="Actief"
                reeks={d.per_maand.map((m) => ({
                  sleutel: m.maand,
                  label: maandNaam(m.maand, true),
                  titel: maandNaam(m.maand),
                  waarde: m.actief,
                  regels: [`${m.nieuw} nieuw · ${m.gestopt} gestopt`],
                }))}
                toon={(v) => `${v} actief`}
                asLabel={String}
                kolommen={[
                  { kop: "Nieuw", waarde: (s) => String(d.per_maand.find((m) => m.maand === s.sleutel)?.nieuw ?? "") },
                  {
                    kop: "Gestopt",
                    waarde: (s) => String(d.per_maand.find((m) => m.maand === s.sleutel)?.gestopt ?? ""),
                  },
                ]}
              />
            </div>
            <Aandacht a={d.aandacht} />
          </div>
        </>
      )}
    </>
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
