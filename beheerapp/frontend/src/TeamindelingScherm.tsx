import { useCallback, useEffect, useState } from "react";

// Teamindeling (GRO-114, GRO-137): voor de eerstvolgende training (of een gekozen datum) iedereen die
// kan komen, per segment gerangschikt op de Ixly-score met een groepsvoorstel. Een beheerder past de
// groep aan; die blijft staan. Daarnaast de cyclusperiodes per academie en de rekeninstellingen.
type Rij = {
  kind_id: number;
  naam: string;
  geboortedatum: string | null;
  club: string | null;
  team: string | null;
  soort: string;
  bronnen: string[];
  totaalscore: number | null;
  ranking: number | null;
  voorstel: string;
  groep: string;
  reden: string | null;
};
type Indeling = {
  academie_code: string;
  datum: string;
  seizoen: string;
  eerstvolgende: boolean;
  segmenten: { sleutel: string; naam: string; rijen: Rij[] }[];
  zonder_indeling: Rij[];
  zonder_kind: number[];
  meldingen: string[];
  rechten: { wijzigen: boolean };
};
type Cyclus = { id: number; seizoen: string; code: string; van: string; tot: string };
type Grens = { academie_code: string | null; soort: "speler" | "keeper"; geboortejaar: number };
type Segment = { academie_code: string; leeftijd: "jong" | "oud"; soort: "speler" | "keeper"; aantal: number | null; namen: string | null };
type Instellingen = { wegingen: Record<string, number>; grenzen: Grens[]; groepsnamen: string[]; segmenten: Segment[] };
type Tab = "indeling" | "cycli" | "instellingen";

const ACADEMIES: Record<string, string> = { KA: "Kolping", SU: "Schagen United", SVW: "SVW'27" };
const datum = (iso: string) =>
  new Date(`${iso}T12:00:00`).toLocaleDateString("nl-NL", { weekday: "long", day: "numeric", month: "long", year: "numeric" });
const kort = (iso: string | null) =>
  iso ? new Date(`${iso}T12:00:00`).toLocaleDateString("nl-NL", { day: "numeric", month: "short", year: "numeric" }) : "—";
const bron = (b: string) =>
  b.startsWith("abonnement:") ? (b.endsWith("jaar") ? "Jaarabonnement" : "Maandabonnement") : b.replace("inschrijving:", "");

async function stuur(pad: string, methode: string, body?: unknown): Promise<string | null> {
  const a = await fetch(pad, {
    method: methode,
    credentials: "same-origin",
    headers: body ? { "Content-Type": "application/json" } : undefined,
    body: body ? JSON.stringify(body) : undefined,
  });
  if (a.ok) return null;
  try {
    const d = await a.json();
    return typeof d.detail === "string" ? d.detail : "Controleer de invoer.";
  } catch {
    return `Fout ${a.status}`;
  }
}

export default function TeamindelingScherm({ beheerder }: { beheerder: boolean }) {
  const [academie, setAcademie] = useState("KA");
  const [gekozen, setGekozen] = useState<string>("");
  const [tab, setTab] = useState<Tab>("indeling");
  const [data, setData] = useState<Indeling | null>(null);
  const [fout, setFout] = useState<string | null>(null);

  const laad = useCallback(() => {
    setData(null);
    const query = gekozen ? `?datum=${gekozen}` : "";
    fetch(`/api/teamindeling/${academie}${query}`, { credentials: "same-origin" })
      .then(async (a) => {
        if (a.ok) {
          setData((await a.json()) as Indeling);
          setFout(null);
        } else {
          const d = await a.json().catch(() => ({}));
          setFout(typeof d.detail === "string" ? d.detail : `HTTP ${a.status}`);
        }
      })
      .catch(() => setFout("niet bereikbaar"));
  }, [academie, gekozen]);
  useEffect(laad, [laad]);

  const zetGroep = async (rij: Rij, groep: string) => {
    if (!data) return;
    const f = await stuur(`/api/teamindeling/${academie}/groep`, "PUT", { seizoen: data.seizoen, kind_id: rij.kind_id, groep });
    if (f) setFout(f);
    else laad();
  };

  // Elke groep die ergens voorgesteld wordt, kan ook in een ander segment gekozen worden.
  const alleGroepen = Array.from(
    new Set(data?.segmenten.flatMap((sg) => sg.rijen.flatMap((r) => [r.voorstel, r.groep])).filter(Boolean) ?? []),
  );

  return (
    <>
      <div className="kop">
        <h1>Teamindeling</h1>
        <p>
          Iedereen die bij de training kan zijn: een lopend jaar- of maandabonnement zonder pauze, of een betaald
          cyclusproduct of seizoenkaart. Gerangschikt op de Ixly-score, met een voorstel per groep. Een groep die je
          aanpast, blijft staan.
        </p>
      </div>

      <div className="balk">
        <div className="tabs">
          {Object.entries(ACADEMIES).map(([code, naam]) => (
            <button key={code} className={academie === code ? "aan" : ""} onClick={() => setAcademie(code)}>
              {naam}
            </button>
          ))}
        </div>
        <div className="tabs">
          {(["indeling", "cycli", "instellingen"] as Tab[]).map((t) => (
            <button key={t} className={tab === t ? "aan" : ""} onClick={() => setTab(t)}>
              {t === "indeling" ? "Indeling" : t === "cycli" ? "Cycli" : "Instellingen"}
            </button>
          ))}
        </div>
      </div>

      {fout && <div className="melding">{fout}</div>}

      {tab === "cycli" ? (
        <Cycli academie={academie} wijzigen={beheerder} />
      ) : tab === "instellingen" ? (
        <InstellingenBlok wijzigen={beheerder} />
      ) : (
        <>
          <div className="balk">
            <div>
              {data ? (
                <span className="sterk">
                  {data.eerstvolgende ? "Eerstvolgende training: " : "Training: "}
                  {datum(data.datum)} <span className="stil">· seizoen {data.seizoen}</span>
                </span>
              ) : (
                !fout && <span className="stil">Laden…</span>
              )}
            </div>
            <div className="knoppen">
              <input className="keuze" type="date" value={gekozen} onChange={(e) => setGekozen(e.target.value)} />
              {gekozen && (
                <button className="knop" onClick={() => setGekozen("")}>
                  Eerstvolgende
                </button>
              )}
              {data && (
                <a className="knop" href={`/api/teamindeling/${academie}/export?datum=${data.datum}`}>
                  Exporteer voor trainers
                </a>
              )}
            </div>
          </div>

          {data?.meldingen.map((m) => (
            <div key={m} className="melding">
              {m}
            </div>
          ))}

          {data?.segmenten.map((segment) => (
            <section key={segment.sleutel}>
              <h2 className="sectie">
                {segment.naam} <span className="stil">({segment.rijen.length})</span>
              </h2>
              {segment.rijen.length ? (
                <Tabel rijen={segment.rijen} groepen={alleGroepen} wijzigen={data.rechten.wijzigen} zetGroep={zetGroep} />
              ) : (
                <p className="stil">Niemand in dit segment.</p>
              )}
            </section>
          ))}

          {data && (
            <>
              <h2 className="sectie">
                Zonder indeling <span className="stil">({data.zonder_indeling.length})</span>
              </h2>
              {data.zonder_indeling.length ? (
                <Tabel rijen={data.zonder_indeling} groepen={[]} wijzigen={false} zetGroep={zetGroep} metReden />
              ) : (
                <p className="stil">Iedereen is ingedeeld.</p>
              )}
              {data.zonder_kind.length > 0 && (
                <p className="stil">
                  Betaalde orders zonder bekend kind (nog koppelen): {data.zonder_kind.join(", ")}
                </p>
              )}
            </>
          )}
        </>
      )}
    </>
  );
}

function Tabel({
  rijen,
  groepen,
  wijzigen,
  zetGroep,
  metReden,
}: {
  rijen: Rij[];
  groepen: string[];
  wijzigen: boolean;
  zetGroep: (rij: Rij, groep: string) => void;
  metReden?: boolean;
}) {
  return (
    <div className="tabel-houder">
      <table className="tabel">
        <thead>
          <tr>
            {!metReden && <th className="getal">#</th>}
            <th>Kind</th>
            <th>Geboren</th>
            <th>Club en team</th>
            <th>Via</th>
            <th className="getal">Score</th>
            {metReden ? (
              <th>Reden</th>
            ) : (
              <>
                <th>Voorstel</th>
                <th>Groep</th>
              </>
            )}
          </tr>
        </thead>
        <tbody>
          {rijen.map((r) => (
            <tr key={r.kind_id}>
              {!metReden && <td className="getal">{r.ranking}</td>}
              <td className="sterk">{r.naam}</td>
              <td>{kort(r.geboortedatum)}</td>
              <td>{[r.club, r.team].filter(Boolean).join(" · ") || <span className="stil">—</span>}</td>
              <td className="stil">{r.bronnen.map(bron).join(", ")}</td>
              <td className="getal">{r.totaalscore ?? "—"}</td>
              {metReden ? (
                <td>{r.reden}</td>
              ) : (
                <>
                  <td>{r.voorstel}</td>
                  <td>
                    {wijzigen ? (
                      <select className="keuze" value={r.groep} onChange={(e) => zetGroep(r, e.target.value)}>
                        <option value="">Volgt voorstel</option>
                        {groepen.map((g) => (
                          <option key={g} value={g}>
                            {g}
                          </option>
                        ))}
                      </select>
                    ) : (
                      r.groep || <span className="stil">volgt voorstel</span>
                    )}
                  </td>
                </>
              )}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function Cycli({ academie, wijzigen }: { academie: string; wijzigen: boolean }) {
  const [cycli, setCycli] = useState<Cyclus[] | null>(null);
  const [fout, setFout] = useState<string | null>(null);
  const [nieuw, setNieuw] = useState({ seizoen: "", code: "C1", van: "", tot: "" });

  const laad = useCallback(() => {
    fetch(`/api/teamindeling/${academie}/cycli`, { credentials: "same-origin" })
      .then(async (a) => (a.ok ? setCycli((await a.json()) as Cyclus[]) : setFout(`HTTP ${a.status}`)))
      .catch(() => setFout("niet bereikbaar"));
  }, [academie]);
  useEffect(laad, [laad]);

  const voegToe = async () => {
    const f = await stuur(`/api/teamindeling/${academie}/cycli`, "POST", nieuw);
    setFout(f);
    if (!f) laad();
  };
  const verwijder = async (id: number) => {
    const f = await stuur(`/api/teamindeling/${academie}/cycli/${id}`, "DELETE");
    setFout(f);
    if (!f) laad();
  };

  return (
    <>
      <p className="stil">
        Per seizoen de periode van elke cyclus. Een cyclusproduct telt voor de trainingen in zijn cyclus, een
        seizoenkaart voor het hele seizoen.
      </p>
      {fout && <div className="melding">{fout}</div>}
      {cycli?.length ? (
        <div className="tabel-houder">
          <table className="tabel">
            <thead>
              <tr>
                <th>Seizoen</th>
                <th>Cyclus</th>
                <th>Van</th>
                <th>Tot en met</th>
                {wijzigen && <th />}
              </tr>
            </thead>
            <tbody>
              {cycli.map((c) => (
                <tr key={c.id}>
                  <td>{c.seizoen}</td>
                  <td className="sterk">{c.code}</td>
                  <td>{kort(c.van)}</td>
                  <td>{kort(c.tot)}</td>
                  {wijzigen && (
                    <td className="knoppen">
                      <button className="knop" onClick={() => verwijder(c.id)}>
                        Verwijder
                      </button>
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        cycli && <p className="stil">Nog geen cycli ingevuld.</p>
      )}
      {wijzigen && (
        <div className="formulier">
          <input placeholder="Seizoen, bijv. 2627" value={nieuw.seizoen} onChange={(e) => setNieuw({ ...nieuw, seizoen: e.target.value })} />
          <select value={nieuw.code} onChange={(e) => setNieuw({ ...nieuw, code: e.target.value })}>
            {["C1", "C2", "C3", "C4"].map((c) => (
              <option key={c}>{c}</option>
            ))}
          </select>
          <input type="date" value={nieuw.van} onChange={(e) => setNieuw({ ...nieuw, van: e.target.value })} />
          <input type="date" value={nieuw.tot} onChange={(e) => setNieuw({ ...nieuw, tot: e.target.value })} />
          <button className="knop goed" onClick={voegToe}>
            Toevoegen
          </button>
        </div>
      )}
    </>
  );
}

function InstellingenBlok({ wijzigen }: { wijzigen: boolean }) {
  const [inst, setInst] = useState<Instellingen | null>(null);
  const [tekst, setTekst] = useState({ grenzen: "", groepsnamen: "", segmenten: "" });
  const [fout, setFout] = useState<string | null>(null);
  const [opgeslagen, setOpgeslagen] = useState(false);

  const vul = (i: Instellingen) => {
    setInst(i);
    setTekst({
      grenzen: i.grenzen.map((g) => `${g.academie_code ?? "*"} ${g.soort} ${g.geboortejaar}`).join("\n"),
      groepsnamen: i.groepsnamen.join(", "),
      segmenten: i.segmenten.map((s) => `${s.academie_code} ${s.leeftijd} ${s.soort} ${s.namen ?? s.aantal ?? ""}`).join("\n"),
    });
  };
  useEffect(() => {
    fetch("/api/teamindeling/instellingen", { credentials: "same-origin" })
      .then(async (a) => (a.ok ? vul((await a.json()) as Instellingen) : setFout(`HTTP ${a.status}`)))
      .catch(() => setFout("niet bereikbaar"));
  }, []);

  const bewaar = async () => {
    if (!inst) return;
    const regels = (t: string) => t.split("\n").map((r) => r.trim().split(/\s+/)).filter((r) => r[0]);
    const body = {
      wegingen: inst.wegingen,
      grenzen: regels(tekst.grenzen).map(([a, soort, jaar]) => ({
        academie_code: a === "*" ? null : a,
        soort,
        geboortejaar: Number(jaar),
      })),
      groepsnamen: tekst.groepsnamen.split(",").map((n) => n.trim()).filter(Boolean),
      segmenten: regels(tekst.segmenten).map(([a, leeftijd, soort, ...rest]) => {
        const waarde = rest.join(" ");
        return /^\d+$/.test(waarde)
          ? { academie_code: a, leeftijd, soort, aantal: Number(waarde), namen: null }
          : { academie_code: a, leeftijd, soort, aantal: null, namen: waarde || null };
      }),
    };
    const a = await fetch("/api/teamindeling/instellingen", {
      method: "PUT",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    });
    if (a.ok) {
      vul((await a.json()) as Instellingen);
      setFout(null);
      setOpgeslagen(true);
    } else {
      const d = await a.json().catch(() => ({}));
      setFout(typeof d.detail === "string" ? d.detail : "Controleer de invoer.");
      setOpgeslagen(false);
    }
  };

  if (!inst) return fout ? <div className="melding">{fout}</div> : <p className="stil">Laden…</p>;

  return (
    <>
      {fout && <div className="melding">{fout}</div>}
      <h2 className="sectie">Wegingen</h2>
      <p className="stil">Gewicht per Ixly-schaal in de totaalscore; 0 telt niet mee.</p>
      <div className="formulier">
        {Object.entries(inst.wegingen).map(([kolom, gewicht]) => (
          <label key={kolom} className="stil">
            {kolom}{" "}
            <input
              className="keuze"
              type="number"
              step="0.1"
              min="0"
              disabled={!wijzigen}
              value={gewicht}
              onChange={(e) => setInst({ ...inst, wegingen: { ...inst.wegingen, [kolom]: Number(e.target.value) } })}
            />
          </label>
        ))}
      </div>
      <h2 className="sectie">Geboortejaargrens</h2>
      <p className="stil">Per regel: academie (of * voor alle), soort, geboortejaar vanaf waar een kind jong is. Bijv. "* speler 2016".</p>
      <textarea className="keuze" rows={4} cols={40} disabled={!wijzigen} value={tekst.grenzen} onChange={(e) => setTekst({ ...tekst, grenzen: e.target.value })} />
      <h2 className="sectie">Groepsnamen</h2>
      <p className="stil">Van sterk naar zwak, gescheiden door komma's.</p>
      <input className="keuze" size={40} disabled={!wijzigen} value={tekst.groepsnamen} onChange={(e) => setTekst({ ...tekst, groepsnamen: e.target.value })} />
      <h2 className="sectie">Groepen per segment</h2>
      <p className="stil">Per regel: academie, jong of oud, speler of keeper, en een aantal of eigen namen. Bijv. "KA jong speler 3" of "SU oud keeper C2a,C2b".</p>
      <textarea className="keuze" rows={5} cols={40} disabled={!wijzigen} value={tekst.segmenten} onChange={(e) => setTekst({ ...tekst, segmenten: e.target.value })} />
      {wijzigen && (
        <div className="knoppen" style={{ justifyContent: "flex-start", marginTop: 12 }}>
          <button className="knop goed" onClick={bewaar}>
            Opslaan
          </button>
          {opgeslagen && <span className="stil">Opgeslagen.</span>}
        </div>
      )}
    </>
  );
}
