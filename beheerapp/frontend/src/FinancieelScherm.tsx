import { useEffect, useState } from "react";
import Staafgrafiek from "./Staafgrafiek";
import { metTest } from "./testmodus";

// Financieel en afdracht per academie (GRO-123). Per kalendermaand: ontvangen (abonnementen en losse
// orders), korting en verrekening bij uitval, en de afdracht aan de vereniging: per training per abonnee
// volgens het tarief, en voor cycli het bedrag per cyclus teruggerekend naar de trainingen in de maand.
// Met een export naar CSV voor Excel.

type Academie = {
  code: string;
  naam: string;
  ontvangen_cent: number;
  abonnementen_cent: number;
  los_cent: number;
  korting_cent: number;
  trainingen: number;
  trainingen_berekend: boolean;
  abonnees: number;
  afdracht_cent: number;
  afdracht_abonnementen_cent: number;
  afdracht_cycli_cent: number;
  trainingen_zonder_tarief: number;
};
type Financieel = {
  btw: number;
  maand: string;
  ontvangen_cent: number;
  ontvangen_excl_btw_cent: number;
  zonder_academie_cent: number;
  korting_cent: number;
  afdracht_cent: number;
  per_academie: Academie[];
  per_maand: { maand: string; ontvangen_cent: number; korting_cent: number; afdracht_cent: number }[];
};

const euro = (cent: number) => (cent / 100).toLocaleString("nl-NL", { style: "currency", currency: "EUR" });
const euroRond = (cent: number) =>
  (cent / 100).toLocaleString("nl-NL", { style: "currency", currency: "EUR", maximumFractionDigits: 0 });
const maandNaam = (ym: string, kort = false) =>
  new Date(`${ym}-15T12:00:00`).toLocaleDateString("nl-NL", kort ? { month: "short" } : { month: "long", year: "numeric" });
function verschuif(ym: string, stap: number): string {
  const [j, m] = ym.split("-").map(Number);
  const d = new Date(j, m - 1 + stap, 1);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
}
const huidigeMaand = () => new Date().toLocaleDateString("sv-SE").slice(0, 7);

export default function FinancieelScherm() {
  const [maand, setMaand] = useState(huidigeMaand);
  const [d, setD] = useState<Financieel | null>(null);
  const [fout, setFout] = useState<string | null>(null);

  useEffect(() => {
    let weg = false;
    fetch(metTest(`/api/financieel?maand=${maand}`), { credentials: "same-origin" }).then(async (a) => {
      if (weg) return;
      if (!a.ok) {
        setFout(a.status === 403 ? "Je hebt nog geen toegang." : `Het overzicht laden lukte niet (${a.status}).`);
        return;
      }
      setFout(null);
      setD(await a.json());
    });
    return () => {
      weg = true;
    };
  }, [maand]);

  const zonderTarief = d?.per_academie.filter((a) => a.trainingen_zonder_tarief > 0) ?? [];
  const berekend = d?.per_academie.filter((a) => a.trainingen_berekend) ?? [];
  return (
    <>
      <div className="kop">
        <h1>Financieel</h1>
        <p>
          Per maand: wat er binnenkwam, wat er verrekend is en wat naar de verenigingen gaat. De afdracht volgt het
          tarief bij Academies: per training voor abonnementen, per cyclus voor cycli en seizoenkaarten (verdeeld over
          de trainingen in de cyclus).
        </p>
      </div>
      <div className="balk">
        <div className="knoppen">
          <button className="knop" aria-label="Vorige maand" onClick={() => setMaand(verschuif(maand, -1))}>
            ‹
          </button>
          <b className="dash-maand">{maandNaam(maand)}</b>
          <button
            className="knop"
            aria-label="Volgende maand"
            disabled={maand >= huidigeMaand()}
            onClick={() => setMaand(verschuif(maand, 1))}
          >
            ›
          </button>
        </div>
        <a className="knop" href={metTest(`/api/financieel/export?maand=${maand}`)} download>
          Exporteer naar Excel (CSV)
        </a>
      </div>
      {fout && <div className="melding">{fout}</div>}
      {d && (
        <>
          <div className="dash-tegels">
            <div className="kaart dash-tegel">
              <div className="label">Ontvangen incl. btw</div>
              <div className="waarde">{euro(d.ontvangen_cent)}</div>
              <small className="stil">Abonnementen en losse orders, betaald in {maandNaam(d.maand, true)}</small>
            </div>
            <div className="kaart dash-tegel">
              <div className="label">Ontvangen excl. {d.btw}% btw</div>
              <div className="waarde">{euro(d.ontvangen_excl_btw_cent)}</div>
              <small className="stil">Btw: {euro(d.ontvangen_cent - d.ontvangen_excl_btw_cent)}</small>
            </div>
            <div className="kaart dash-tegel">
              <div className="label">Korting en verrekening</div>
              <div className="waarde">{euro(d.korting_cent)}</div>
              <small className="stil">Op de incasso's, o.a. uitgevallen trainingen</small>
            </div>
            <div className="kaart dash-tegel">
              <div className="label">Afdracht verenigingen</div>
              <div className="waarde">{euro(d.afdracht_cent)}</div>
              <small className="stil">
                {euro(d.per_academie.reduce((s, a) => s + a.afdracht_abonnementen_cent, 0))} abonnementen ·{" "}
                {euro(d.per_academie.reduce((s, a) => s + a.afdracht_cycli_cent, 0))} cycli
              </small>
            </div>
          </div>
          {(zonderTarief.length > 0 || berekend.length > 0) && (
            <div className="fin-let">
              {zonderTarief.map((a) => (
                <div key={a.code}>
                  {a.naam}: {a.trainingen_zonder_tarief} trainingen zonder tarief (soort of vorm ontbreekt bij
                  Academies, ook de vorm Cyclus voor cyclusproducten). Die tellen niet mee in de afdracht.
                </div>
              ))}
              {berekend.length > 0 && (
                <div>
                  Trainingen van voor de lessenkalender zijn berekend uit de trainingsdag
                  {` (${berekend.map((a) => a.naam).join(", ")})`}.
                </div>
              )}
            </div>
          )}
          <div className="dash-raster fin-raster">
            <div className="paneel">
              <h2 className="paneel-kop">Ontvangen per maand</h2>
              <p className="stil klein dash-uitleg">Inclusief btw. Klik op een maand om die te kiezen.</p>
              <Staafgrafiek
                naam="Ontvangen"
                reeks={d.per_maand.map((m) => ({
                  sleutel: m.maand,
                  label: maandNaam(m.maand, true),
                  titel: maandNaam(m.maand),
                  waarde: m.ontvangen_cent,
                  regels: [`Afdracht ${euro(m.afdracht_cent)}`],
                }))}
                toon={euro}
                asLabel={euroRond}
                breedte={420}
                gekozen={d.maand}
                kies={setMaand}
                kolommen={[
                  {
                    kop: "Korting",
                    waarde: (s) => euro(d.per_maand.find((m) => m.maand === s.sleutel)?.korting_cent ?? 0),
                  },
                  {
                    kop: "Afdracht",
                    waarde: (s) => euro(d.per_maand.find((m) => m.maand === s.sleutel)?.afdracht_cent ?? 0),
                  },
                ]}
              />
            </div>
            <div className="paneel">
              <h2 className="paneel-kop">Afdracht per vereniging</h2>
              <p className="stil klein dash-uitleg">{maandNaam(d.maand)}</p>
              <div className="tabel-houder">
                <table className="tabel">
                  <thead>
                    <tr>
                      <th>Vereniging</th>
                      <th className="getal">Trainingen</th>
                      <th className="getal">Deelnemers</th>
                      <th className="getal">Abonnementen</th>
                      <th className="getal">Cycli</th>
                      <th className="getal">Afdracht</th>
                    </tr>
                  </thead>
                  <tbody>
                    {d.per_academie.map((a) => (
                      <tr key={a.code}>
                        <td>{a.naam}</td>
                        <td className="getal">{a.trainingen}</td>
                        <td className="getal">{a.abonnees}</td>
                        <td className="getal">{euro(a.afdracht_abonnementen_cent)}</td>
                        <td className="getal">{euro(a.afdracht_cycli_cent)}</td>
                        <td className="getal">{euro(a.afdracht_cent)}</td>
                      </tr>
                    ))}
                    <tr className="fin-totaal">
                      <td>Totaal</td>
                      <td />
                      <td className="getal">{d.per_academie.reduce((s, a) => s + a.abonnees, 0)}</td>
                      <td className="getal">{euro(d.per_academie.reduce((s, a) => s + a.afdracht_abonnementen_cent, 0))}</td>
                      <td className="getal">{euro(d.per_academie.reduce((s, a) => s + a.afdracht_cycli_cent, 0))}</td>
                      <td className="getal">{euro(d.afdracht_cent)}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
          <div className="paneel fin-ontvangen">
            <h2 className="paneel-kop">Ontvangen per academie</h2>
            <div className="tabel-houder">
              <table className="tabel">
                <thead>
                  <tr>
                    <th>Academie</th>
                    <th className="getal">Abonnementen</th>
                    <th className="getal">Losse orders</th>
                    <th className="getal">Ontvangen</th>
                    <th className="getal">Excl. btw</th>
                    <th className="getal">Korting en verrekening</th>
                  </tr>
                </thead>
                <tbody>
                  {d.per_academie.map((a) => (
                    <tr key={a.code}>
                      <td>{a.naam}</td>
                      <td className="getal">{euro(a.abonnementen_cent)}</td>
                      <td className="getal">{euro(a.los_cent)}</td>
                      <td className="getal">{euro(a.ontvangen_cent)}</td>
                      <td className="getal">{euro(Math.round((a.ontvangen_cent * 100) / (100 + d.btw)))}</td>
                      <td className="getal">{euro(a.korting_cent)}</td>
                    </tr>
                  ))}
                  {d.zonder_academie_cent > 0 && (
                    <tr>
                      <td>Zonder academie</td>
                      <td className="getal">{euro(0)}</td>
                      <td className="getal">{euro(d.zonder_academie_cent)}</td>
                      <td className="getal">{euro(d.zonder_academie_cent)}</td>
                      <td className="getal">{euro(Math.round((d.zonder_academie_cent * 100) / (100 + d.btw)))}</td>
                      <td className="getal">{euro(0)}</td>
                    </tr>
                  )}
                  <tr className="fin-totaal">
                    <td>Totaal</td>
                    <td />
                    <td />
                    <td className="getal">{euro(d.ontvangen_cent)}</td>
                    <td className="getal">{euro(d.ontvangen_excl_btw_cent)}</td>
                    <td className="getal">{euro(d.korting_cent)}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}
    </>
  );
}
