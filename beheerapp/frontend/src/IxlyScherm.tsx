import { useEffect, useMemo, useState } from "react";

// Ixly-overzicht (GRO-128): alleen-lezen kopie van wat de Functions en de Sheet-import aanleveren.
type Taak = { naam: string; status: string | null };
type Aanmelding = {
  order_id: number;
  naam: string | null;
  school_code: string | null;
  af: boolean;
  afgerond_op: string | null;
  aangemaakt_op: string | null;
  heeft_score: boolean;
  taken: Taak[];
};
type Score = {
  id: number;
  order_id: number | null;
  seizoen: string | null;
  naam_slug: string | null;
  naam: string | null;
  bron: string;
  opgehaald_op: string | null;
  levels_voltooid: number | null;
  levels_perfect: number | null;
  schalen: Record<string, number | null>;
};
type Overzicht = {
  tellingen: { aanmeldingen: number; af: number; scores: number; scores_per_bron: Record<string, number> };
  aanmeldingen: Aanmelding[];
  scores: Score[];
};

const SCHALEN: [string, string][] = [
  ["blocks_planning", "Planning"],
  ["blocks_flexibiliteit", "Flexibiliteit"],
  ["rally_prestatie", "Prestatie"],
  ["rally_kwaliteit", "Kwaliteit"],
  ["rally_reactiesnelheid", "Reactie"],
  ["rally_consistentie", "Consistentie"],
  ["rally_volgehouden_aandacht", "Aandacht"],
  ["rally_respons_inhibitie", "Inhibitie"],
  ["rally_reactie_op_fouten", "Na fouten"],
];

const AFGEROND = new Set(["completed", "finished"]);

function datum(iso: string | null): string {
  if (!iso) return "—";
  const [j, m, d] = iso.slice(0, 10).split("-");
  return `${Number(d)}-${Number(m)}-${j}`;
}

// 1-10-schaal: hoe hoger, hoe groener; laag krijgt een zachte oranje tint.
function schaalStijl(waarde: number | null): React.CSSProperties {
  if (waarde == null) return {};
  const t = Math.min(Math.max((waarde - 1) / 9, 0), 1);
  return t >= 0.5
    ? { background: `rgba(63,125,32,${(t - 0.5) * 0.5})` }
    : { background: `rgba(255,92,0,${(0.5 - t) * 0.4})` };
}

export default function IxlyScherm() {
  const [data, setData] = useState<Overzicht | null>(null);
  const [fout, setFout] = useState<string | null>(null);
  const [tab, setTab] = useState<"aanmeldingen" | "scores">("scores");
  const [zoek, setZoek] = useState("");

  useEffect(() => {
    fetch("/api/ixly/overzicht", { credentials: "same-origin" })
      .then(async (a) => (a.ok ? setData((await a.json()) as Overzicht) : setFout(`HTTP ${a.status}`)))
      .catch(() => setFout("niet bereikbaar"));
  }, []);

  const term = zoek.trim().toLowerCase();
  const aanmeldingen = useMemo(
    () =>
      (data?.aanmeldingen ?? []).filter(
        (a) =>
          !term ||
          String(a.order_id).includes(term) ||
          (a.naam ?? "").toLowerCase().includes(term) ||
          (a.school_code ?? "").toLowerCase().includes(term),
      ),
    [data, term],
  );
  const scores = useMemo(
    () =>
      (data?.scores ?? []).filter(
        (s) =>
          !term ||
          (s.naam ?? "").toLowerCase().includes(term) ||
          (s.naam_slug ?? "").includes(term) ||
          String(s.order_id ?? "").includes(term) ||
          (s.seizoen ?? "").includes(term) ||
          s.bron.includes(term),
      ),
    [data, term],
  );

  if (fout) return <div className="melding">Het Ixly-overzicht kon niet geladen worden ({fout}).</div>;
  if (!data) return <p className="stil">Laden…</p>;

  const t = data.tellingen;
  return (
    <>
      <div className="kop">
        <h1>
          Ixly <span className="badge voorproef">voorproef</span>
        </h1>
        <p>Kopie van de Ixly-gegevens uit de Functions en de Sheet. De Sheet blijft voorlopig de bron.</p>
      </div>

      <div className="kaarten">
        <div className="kaart">
          <div className="label">Aanmeldingen</div>
          <div className="waarde">{t.aanmeldingen}</div>
        </div>
        <div className="kaart">
          <div className="label">Games afgerond</div>
          <div className="waarde">
            {t.af} <small className="stil">van {t.aanmeldingen}</small>
          </div>
        </div>
        <div className="kaart">
          <div className="label">Scores</div>
          <div className="waarde">{t.scores}</div>
          {Object.entries(t.scores_per_bron).map(([bron, n]) => (
            <span key={bron} className="badge" style={{ marginRight: 6 }}>
              {bron} {n}
            </span>
          ))}
        </div>
      </div>

      <div className="balk">
        <div className="tabs">
          <button className={tab === "scores" ? "aan" : ""} onClick={() => setTab("scores")}>
            Scores
          </button>
          <button className={tab === "aanmeldingen" ? "aan" : ""} onClick={() => setTab("aanmeldingen")}>
            Aanmeldingen
          </button>
        </div>
        <input
          className="zoek"
          placeholder={tab === "scores" ? "Zoek op naam, order, seizoen of bron" : "Zoek op naam, order of school"}
          value={zoek}
          onChange={(e) => setZoek(e.target.value)}
        />
      </div>

      {tab === "scores" ? (
        <div className="tabel-houder">
          <table className="tabel">
            <thead>
              <tr>
                <th>Kind</th>
                <th>Seizoen</th>
                <th>Bron</th>
                {SCHALEN.map(([, kop]) => (
                  <th key={kop} className="getal">
                    {kop}
                  </th>
                ))}
                <th className="getal">Levels</th>
                <th>Datum</th>
              </tr>
            </thead>
            <tbody>
              {scores.map((s) => (
                <tr key={s.id}>
                  <td>
                    <span className="sterk">{s.naam ?? `#${s.order_id}`}</span>
                    {s.order_id != null && s.naam && <small className="stil"> #{s.order_id}</small>}
                  </td>
                  <td>{s.seizoen ?? "—"}</td>
                  <td>
                    <span className={`badge ${s.bron === "api" ? "goed" : ""}`}>{s.bron}</span>
                  </td>
                  {SCHALEN.map(([sleutel]) => (
                    <td key={sleutel} className="getal" style={schaalStijl(s.schalen[sleutel])}>
                      {s.schalen[sleutel] == null ? "" : s.schalen[sleutel]!.toFixed(1)}
                    </td>
                  ))}
                  <td className="getal">
                    {s.levels_voltooid == null ? "" : `${s.levels_voltooid} / ${s.levels_perfect ?? "–"}`}
                  </td>
                  <td>{datum(s.opgehaald_op)}</td>
                </tr>
              ))}
              {scores.length === 0 && (
                <tr>
                  <td colSpan={SCHALEN.length + 5} className="stil">
                    Geen scores gevonden.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      ) : (
        <div className="tabel-houder">
          <table className="tabel">
            <thead>
              <tr>
                <th>Kind</th>
                <th>Order</th>
                <th>School</th>
                <th>Games</th>
                <th>Af</th>
                <th>Score</th>
                <th>Aangemeld</th>
              </tr>
            </thead>
            <tbody>
              {aanmeldingen.map((a) => (
                <tr key={a.order_id}>
                  <td className="sterk">{a.naam ?? <span className="stil">onbekend</span>}</td>
                  <td>#{a.order_id}</td>
                  <td>{a.school_code ?? "—"}</td>
                  <td>
                    {a.taken.map((taak) => (
                      <span
                        key={taak.naam}
                        className={`badge ${AFGEROND.has(taak.status ?? "") ? "goed" : ""}`}
                        style={{ marginRight: 6 }}
                        title={taak.status ?? "onbekend"}
                      >
                        {taak.naam.replace(" Game", "")}
                      </span>
                    ))}
                  </td>
                  <td>{a.af ? datum(a.afgerond_op) : <span className="stil">nog niet</span>}</td>
                  <td>{a.heeft_score ? "ja" : <span className="stil">nee</span>}</td>
                  <td>{datum(a.aangemaakt_op)}</td>
                </tr>
              ))}
              {aanmeldingen.length === 0 && (
                <tr>
                  <td colSpan={7} className="stil">
                    Nog geen aanmeldingen gespiegeld. Ze komen binnen vanaf de eerstvolgende aanmelding of statusronde.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}
    </>
  );
}
