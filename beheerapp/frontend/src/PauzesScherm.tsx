import { useCallback, useEffect, useState } from "react";
import { metTest } from "./testmodus";

// Pauzeaanvragen (GRO-112): de ouder vraagt aan in Mijn account, Grovia beslist hier.
type Pauze = {
  id: number;
  woo_abonnement_id: number;
  academie_code: string;
  kind_naam: string;
  ouder_email: string;
  reden: "blessure" | "omstandigheden" | "anders";
  toelichting: string | null;
  van: string;
  weken: number;
  tot: string;
  status: "aangevraagd" | "goedgekeurd" | "afgewezen";
  besluit_toelichting: string | null;
  aangevraagd_op: string | null;
  besloten_op: string | null;
  besloten_door: string | null;
};
type Overzicht = { open: Pauze[]; besloten: Pauze[]; rechten: { beslissen: boolean } };

const REDEN: Record<Pauze["reden"], string> = {
  blessure: "Langdurige blessure",
  omstandigheden: "Bijzondere omstandigheden",
  anders: "Anders",
};
const datum = (iso: string) =>
  new Date(`${iso.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL", { weekday: "short", day: "numeric", month: "short", year: "numeric" });
const totVan = (van: string, weken: number) => {
  const d = new Date(`${van}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + 7 * weken - 1);
  return d.toISOString().slice(0, 10);
};

export default function PauzesScherm() {
  const [data, setData] = useState<Overzicht | null>(null);
  const [fout, setFout] = useState<string | null>(null);

  const laad = useCallback(() => {
    fetch(metTest("/api/pauzes"), { credentials: "same-origin" })
      .then(async (a) => (a.ok ? setData((await a.json()) as Overzicht) : setFout(`HTTP ${a.status}`)))
      .catch(() => setFout("niet bereikbaar"));
  }, []);
  useEffect(laad, [laad]);

  const beslis = async (id: number, body: unknown) => {
    const a = await fetch(`/api/pauzes/${id}`, {
      method: "PUT",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    });
    if (a.ok) {
      setFout(null);
      laad();
    } else {
      try {
        const d = await a.json();
        setFout(typeof d.detail === "string" ? d.detail : "Controleer de invoer.");
      } catch {
        setFout(`Fout ${a.status}`);
      }
    }
  };

  if (!data) return fout ? <div className="melding">Kon de pauzes niet laden ({fout}).</div> : <p className="stil">Laden…</p>;

  return (
    <>
      <div className="kop">
        <h1>Pauzes</h1>
        <p>
          Aanvragen van ouders. Tijdens een goedgekeurde pauze tellen de trainingen van dat abonnement niet mee; in een
          al betaalde maand gaan ze van de volgende incasso af. WordPress neemt het besluit binnen een uur over.
        </p>
      </div>
      {fout && <div className="melding">{fout}</div>}

      <h2 className="sectie">Open aanvragen {data.open.length > 0 && <span className="badge wacht">{data.open.length}</span>}</h2>
      {data.open.length ? (
        <div className="pauze-lijst">
          {data.open.map((p) => (
            <Aanvraag key={p.id} pauze={p} beslissen={data.rechten.beslissen} beslis={beslis} />
          ))}
        </div>
      ) : (
        <p className="stil">Geen open aanvragen.</p>
      )}

      <h2 className="sectie">Besloten</h2>
      {data.besloten.length ? (
        <div className="tabel-houder">
          <table className="tabel">
            <thead>
              <tr>
                <th>Kind</th>
                <th>Academie</th>
                <th>Periode</th>
                <th>Reden</th>
                <th>Besluit</th>
                <th>Door</th>
              </tr>
            </thead>
            <tbody>
              {data.besloten.map((p) => (
                <tr key={p.id}>
                  <td className="sterk">{p.kind_naam}</td>
                  <td>{p.academie_code}</td>
                  <td>
                    {datum(p.van)} t/m {datum(p.tot)} <span className="stil">({p.weken} wk)</span>
                  </td>
                  <td>{REDEN[p.reden]}</td>
                  <td>
                    <span className={`badge ${p.status === "goedgekeurd" ? "goed" : "fout"}`}>{p.status}</span>
                    {p.besluit_toelichting && <span className="stil"> {p.besluit_toelichting}</span>}
                  </td>
                  <td className="stil">{p.besloten_door}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <p className="stil">Nog geen besluiten.</p>
      )}
    </>
  );
}

function Aanvraag({
  pauze: p,
  beslissen,
  beslis,
}: {
  pauze: Pauze;
  beslissen: boolean;
  beslis: (id: number, body: unknown) => Promise<void>;
}) {
  const [van, setVan] = useState(p.van);
  const [weken, setWeken] = useState(p.weken);
  const [toelichting, setToelichting] = useState("");
  const aangepast = van !== p.van || weken !== p.weken;

  return (
    <div className="pauze-kaart">
      <div className="pauze-kop">
        <div>
          <b>{p.kind_naam}</b>
          <span className="stil">
            {" "}
            · {p.academie_code} · abonnement #{p.woo_abonnement_id} · {p.ouder_email}
          </span>
        </div>
        <span className="badge wacht">aangevraagd</span>
      </div>
      <div className="pauze-feiten">
        <div>
          <span>Reden</span>
          <b>{REDEN[p.reden]}</b>
          {p.toelichting && <small>{p.toelichting}</small>}
        </div>
        <div>
          <span>Gevraagd</span>
          <b>
            {datum(p.van)} t/m {datum(p.tot)}
          </b>
          <small>{p.weken} weken</small>
        </div>
        <div>
          <span>Aangevraagd op</span>
          <b>{p.aangevraagd_op ? datum(p.aangevraagd_op) : "—"}</b>
        </div>
      </div>
      {beslissen && (
        <div className="aca-velden">
          <label>
            Vanaf
            <input type="date" value={van} onChange={(e) => setVan(e.target.value)} />
          </label>
          <label>
            Weken (1–13)
            <input type="number" min={1} max={13} value={weken} onChange={(e) => setWeken(Number(e.target.value))} />
          </label>
          <label className="breed">
            Toelichting voor de ouder (optioneel)
            <input value={toelichting} maxLength={500} onChange={(e) => setToelichting(e.target.value)} />
          </label>
          <div className="aca-acties">
            <span className="stil klein" style={{ marginRight: "auto" }}>
              {aangepast ? `Wordt: ${datum(van)} t/m ${datum(totVan(van, weken))}` : ""}
            </span>
            <button className="knop" onClick={() => beslis(p.id, { besluit: "afgewezen", toelichting })}>
              Afwijzen
            </button>
            <button
              className="knop goed"
              onClick={() =>
                beslis(p.id, { besluit: "goedgekeurd", toelichting, ...(aangepast ? { van, weken } : {}) })
              }
            >
              Goedkeuren
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
