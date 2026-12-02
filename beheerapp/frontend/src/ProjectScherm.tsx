import { FormEvent, useCallback, useEffect, useState } from "react";

// Projectpagina (GRO-130): voortgang, uren, meerwerk en facturen van project 1 en 2.
type Onderdeel = {
  id: number;
  code: string;
  omschrijving: string;
  status: "open" | "bezig" | "klaar";
};
type Meerwerk = {
  id: number;
  titel: string;
  omschrijving: string | null;
  geschat_minuten: number;
  status: "voorgesteld" | "akkoord" | "afgewezen" | "klaar";
  besloten_door: string | null;
  besloten_op: string | null;
  geboekt_minuten: number;
};
type Project = {
  id: number;
  nummer: number;
  naam: string;
  uurtarief_cent: number;
  basis_minuten: number;
  maximum_minuten: number;
  geboekt_minuten: number;
  ter_akkoord_minuten: number;
  factureerbaar_minuten: number;
  factureerbaar_cent: number;
  boven_maximum_minuten: number;
  resterend_minuten: number;
  onderdelen: Onderdeel[];
  meerwerk: Meerwerk[];
};
type Urenregel = {
  id: number;
  project_id: number;
  meerwerk_id: number | null;
  datum: string;
  minuten: number;
  omschrijving: string;
  ticket: string | null;
  akkoord_status: "ter_akkoord" | "akkoord" | "afgewezen" | null;
  besloten_door: string | null;
};
type Factuur = {
  id: number;
  nummer: string;
  datum: string;
  project_id: number | null;
  bedrag_cent: number;
  minuten: number;
};
type Overzicht = {
  projecten: Project[];
  totaal: {
    maximum_minuten: number;
    geboekt_minuten: number;
    ter_akkoord_minuten: number;
    resterend_minuten: number;
    boven_maximum_minuten: number;
    factureerbaar_cent: number;
    gefactureerd_cent: number;
    gefactureerd_minuten: number;
    nog_te_factureren_cent: number;
  };
  urenregels: Urenregel[];
  facturen: Factuur[];
  rechten: { projectbeheer: boolean; akkoorderen: boolean };
};

const EURO = new Intl.NumberFormat("nl-NL", {
  style: "currency",
  currency: "EUR",
});
const euro = (cent: number) => EURO.format(cent / 100);
const uur = (minuten: number) =>
  `${(minuten / 60).toLocaleString("nl-NL", { maximumFractionDigits: 2 })} u`;
const datum = (iso: string | null) => {
  if (!iso) return "—";
  const [j, m, d] = iso.slice(0, 10).split("-");
  return `${Number(d)}-${Number(m)}-${j}`;
};
const vandaag = () => new Date().toISOString().slice(0, 10);
// "1,5" of "1:30" uur -> minuten
function naarMinuten(tekst: string): number {
  const t = tekst.trim();
  if (t.includes(":")) {
    const [u, m] = t.split(":");
    return Number(u) * 60 + Number(m);
  }
  return Math.round(Number(t.replace(",", ".")) * 60);
}

const alsUren = (minuten: number) => String(minuten / 60).replace(".", ",");

async function stuur(
  pad: string,
  methode: string,
  body?: unknown,
): Promise<string | null> {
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

const STATUS_TEKST: Record<string, string> = {
  open: "open",
  bezig: "bezig",
  klaar: "klaar",
  voorgesteld: "voorgesteld",
  akkoord: "akkoord",
  afgewezen: "afgewezen",
  ter_akkoord: "ter akkoord",
};
const STATUS_KLASSE: Record<string, string> = {
  klaar: "goed",
  akkoord: "goed",
  bezig: "bezig",
  voorgesteld: "wacht",
  ter_akkoord: "wacht",
  afgewezen: "fout",
};

function Status({ s }: { s: string }) {
  return (
    <span className={`badge ${STATUS_KLASSE[s] ?? ""}`}>
      {STATUS_TEKST[s] ?? s}
    </span>
  );
}

function Balk({ p }: { p: Project }) {
  const max = Math.max(p.maximum_minuten, p.geboekt_minuten, 1);
  const binnen = Math.min(p.geboekt_minuten, p.maximum_minuten);
  return (
    <div
      className="balk-houder"
      title={`${uur(p.geboekt_minuten)} van ${uur(p.maximum_minuten)}`}
    >
      <div className="balk-vul" style={{ width: `${(binnen / max) * 100}%` }} />
      {p.boven_maximum_minuten > 0 && (
        <div
          className="balk-boven"
          style={{ width: `${(p.boven_maximum_minuten / max) * 100}%` }}
        />
      )}
      {p.ter_akkoord_minuten > 0 && (
        <div
          className="balk-wacht"
          style={{ width: `${(p.ter_akkoord_minuten / max) * 100}%` }}
        />
      )}
    </div>
  );
}

export default function ProjectScherm() {
  const [data, setData] = useState<Overzicht | null>(null);
  const [fout, setFout] = useState<string | null>(null);
  const [bewerk, setBewerk] = useState<number | null>(null);

  const laad = useCallback(() => {
    fetch("/api/project", { credentials: "same-origin" })
      .then(async (a) =>
        a.ok
          ? setData((await a.json()) as Overzicht)
          : setFout(`HTTP ${a.status}`),
      )
      .catch(() => setFout("niet bereikbaar"));
  }, []);
  useEffect(laad, [laad]);

  const actie = async (pad: string, methode: string, body?: unknown) => {
    const melding = await stuur(pad, methode, body);
    if (melding) setFout(melding);
    else {
      setFout(null);
      laad();
    }
    return melding;
  };

  if (!data)
    return fout ? (
      <div className="melding">Kon het project niet laden ({fout}).</div>
    ) : (
      <p className="stil">Laden…</p>
    );

  const { totaal: t, rechten } = data;
  const naamProject = (id: number | null) =>
    data.projecten.find((p) => p.id === id)?.naam ?? "Beide projecten";
  const titelMeerwerk = (id: number | null) =>
    data.projecten.flatMap((p) => p.meerwerk).find((m) => m.id === id)?.titel;

  return (
    <>
      <div className="kop">
        <h1>Project</h1>
        <p>
          Voortgang, uren en facturen van het werk voor Grovia. Bedragen excl.
          btw.
        </p>
      </div>
      {fout && <div className="melding">{fout}</div>}

      <div className="kaarten">
        <div className="kaart">
          <div className="label">Geboekt</div>
          <div className="waarde">
            {uur(t.geboekt_minuten)}{" "}
            <small className="stil">van {uur(t.maximum_minuten)}</small>
          </div>
          {t.ter_akkoord_minuten > 0 && (
            <span className="badge wacht">
              {uur(t.ter_akkoord_minuten)} ter akkoord
            </span>
          )}
        </div>
        <div className="kaart">
          <div className="label">Gefactureerd</div>
          <div className="waarde">{euro(t.gefactureerd_cent)}</div>
          <span className="badge">{uur(t.gefactureerd_minuten)} gedekt</span>
        </div>
        <div className="kaart">
          <div className="label">
            {t.nog_te_factureren_cent >= 0
              ? "Nog te factureren"
              : "Vooruit gefactureerd"}
          </div>
          <div className="waarde">
            {euro(Math.abs(t.nog_te_factureren_cent))}
          </div>
          <span className="badge">
            resterend tot maximum {uur(t.resterend_minuten)}
          </span>
        </div>
      </div>

      {data.projecten.map((p) => (
        <ProjectBlok key={p.id} p={p} rechten={rechten} actie={actie} />
      ))}

      <h2 className="sectie">Uren</h2>
      {rechten.projectbeheer && (
        <UrenFormulier projecten={data.projecten} actie={actie} />
      )}
      <div className="tabel-houder">
        <table className="tabel">
          <thead>
            <tr>
              <th>Datum</th>
              <th>Project</th>
              <th>Omschrijving</th>
              <th>Ticket</th>
              <th className="getal">Uren</th>
              <th>Akkoord</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {data.urenregels.map((r) =>
              bewerk === r.id ? (
                <UrenBewerken
                  key={r.id}
                  regel={r}
                  sluit={() => setBewerk(null)}
                  actie={actie}
                />
              ) : (
                <tr key={r.id}>
                  <td>{datum(r.datum)}</td>
                  <td>
                    {naamProject(r.project_id)}
                    {r.meerwerk_id && (
                      <small className="stil">
                        {" "}
                        · meerwerk: {titelMeerwerk(r.meerwerk_id)}
                      </small>
                    )}
                  </td>
                  <td className="tekst">{r.omschrijving}</td>
                  <td>{r.ticket ?? ""}</td>
                  <td className="getal">{uur(r.minuten)}</td>
                  <td>
                    {r.akkoord_status ? (
                      <Status s={r.akkoord_status} />
                    ) : (
                      <span className="stil">binnen scope</span>
                    )}
                  </td>
                  <td className="knoppen">
                    {rechten.akkoorderen &&
                      r.akkoord_status === "ter_akkoord" && (
                        <>
                          <button
                            className="knop goed"
                            onClick={() =>
                              actie(
                                `/api/project/uren/${r.id}/besluit`,
                                "POST",
                                {
                                  akkoord: true,
                                },
                              )
                            }
                          >
                            Akkoord
                          </button>
                          <button
                            className="knop"
                            onClick={() =>
                              actie(
                                `/api/project/uren/${r.id}/besluit`,
                                "POST",
                                {
                                  akkoord: false,
                                },
                              )
                            }
                          >
                            Afwijzen
                          </button>
                        </>
                      )}
                    {rechten.projectbeheer &&
                      r.akkoord_status !== "akkoord" && (
                        <>
                          <button
                            className="knop"
                            onClick={() => setBewerk(r.id)}
                          >
                            Wijzigen
                          </button>
                          <button
                            className="knop"
                            onClick={() =>
                              actie(`/api/project/uren/${r.id}`, "DELETE")
                            }
                          >
                            Verwijderen
                          </button>
                        </>
                      )}
                  </td>
                </tr>
              ),
            )}
            {data.urenregels.length === 0 && (
              <tr>
                <td colSpan={7} className="stil">
                  Nog geen uren geboekt.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      <h2 className="sectie">Facturen</h2>
      {rechten.projectbeheer && (
        <FactuurFormulier projecten={data.projecten} actie={actie} />
      )}
      <div className="tabel-houder">
        <table className="tabel">
          <thead>
            <tr>
              <th>Nummer</th>
              <th>Datum</th>
              <th>Project</th>
              <th className="getal">Bedrag</th>
              <th className="getal">Gedekt</th>
            </tr>
          </thead>
          <tbody>
            {data.facturen.map((f) => (
              <tr key={f.id}>
                <td className="sterk">{f.nummer}</td>
                <td>{datum(f.datum)}</td>
                <td>{naamProject(f.project_id)}</td>
                <td className="getal">{euro(f.bedrag_cent)}</td>
                <td className="getal">{uur(f.minuten)}</td>
              </tr>
            ))}
            {data.facturen.length === 0 && (
              <tr>
                <td colSpan={5} className="stil">
                  Nog geen facturen geregistreerd.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </>
  );
}

type Actie = (
  pad: string,
  methode: string,
  body?: unknown,
) => Promise<string | null>;

function ProjectBlok({
  p,
  rechten,
  actie,
}: {
  p: Project;
  rechten: Overzicht["rechten"];
  actie: Actie;
}) {
  const klaar = p.onderdelen.filter((o) => o.status === "klaar").length;
  const [nieuw, setNieuw] = useState({ titel: "", omschrijving: "", uren: "" });
  const [bewerkMw, setBewerkMw] = useState<number | null>(null);

  const voegToe = async (e: FormEvent) => {
    e.preventDefault();
    const melding = await actie("/api/project/meerwerk", "POST", {
      project_id: p.id,
      titel: nieuw.titel,
      omschrijving: nieuw.omschrijving || null,
      geschat_minuten: naarMinuten(nieuw.uren),
    });
    if (!melding) setNieuw({ titel: "", omschrijving: "", uren: "" });
  };

  return (
    <section className="project">
      <div className="project-kop">
        <h2>
          {p.nummer} · {p.naam}
        </h2>
        <span className="stil">
          {klaar} van {p.onderdelen.length} onderdelen klaar ·{" "}
          {euro(p.uurtarief_cent)} per uur
        </span>
      </div>
      <Balk p={p} />
      <div className="cijfers">
        <span>
          Geboekt <b>{uur(p.geboekt_minuten)}</b>
        </span>
        <span>
          Maximum <b>{uur(p.maximum_minuten)}</b>
          {p.maximum_minuten > p.basis_minuten && (
            <small className="stil"> (incl. meerwerk)</small>
          )}
        </span>
        <span>
          Resterend <b>{uur(p.resterend_minuten)}</b>
        </span>
        <span>
          Factureerbaar <b>{euro(p.factureerbaar_cent)}</b>
        </span>
        {p.boven_maximum_minuten > 0 && (
          <span>
            Boven maximum <b>{uur(p.boven_maximum_minuten)}</b>{" "}
            <small className="stil">(niet gefactureerd)</small>
          </span>
        )}
      </div>

      <div className="tabel-houder">
        <table className="tabel">
          <tbody>
            {p.onderdelen.map((o) => (
              <tr key={o.id}>
                <td className="sterk">{o.code}</td>
                <td className="tekst">{o.omschrijving}</td>
                <td>
                  {rechten.projectbeheer ? (
                    <select
                      className={`keuze ${STATUS_KLASSE[o.status] ?? ""}`}
                      value={o.status}
                      onChange={(e) =>
                        actie(`/api/project/onderdelen/${o.id}`, "PUT", {
                          status: e.target.value,
                        })
                      }
                    >
                      <option value="open">open</option>
                      <option value="bezig">bezig</option>
                      <option value="klaar">klaar</option>
                    </select>
                  ) : (
                    <Status s={o.status} />
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <h3 className="sub">Meerwerk</h3>
      {p.meerwerk.length === 0 && <p className="stil">Geen meerwerk.</p>}
      {p.meerwerk.map((m) =>
        bewerkMw === m.id ? (
          <MeerwerkBewerken
            key={m.id}
            m={m}
            sluit={() => setBewerkMw(null)}
            actie={actie}
          />
        ) : (
          <div key={m.id} className="meerwerk">
            <div>
              <div className="sterk">{m.titel}</div>
              {m.omschrijving && <div className="stil">{m.omschrijving}</div>}
              <div className="stil">
                geschat {uur(m.geschat_minuten)} · geboekt{" "}
                {uur(m.geboekt_minuten)}
                {m.besloten_door &&
                  ` · ${m.status === "afgewezen" ? "afgewezen" : "akkoord"} door ${m.besloten_door} op ${datum(m.besloten_op)}`}
              </div>
            </div>
            <div className="knoppen">
              <Status s={m.status} />
              {rechten.akkoorderen && m.status === "voorgesteld" && (
                <>
                  <button
                    className="knop goed"
                    onClick={() =>
                      actie(`/api/project/meerwerk/${m.id}/besluit`, "POST", {
                        akkoord: true,
                      })
                    }
                  >
                    Akkoord
                  </button>
                  <button
                    className="knop"
                    onClick={() =>
                      actie(`/api/project/meerwerk/${m.id}/besluit`, "POST", {
                        akkoord: false,
                      })
                    }
                  >
                    Afwijzen
                  </button>
                </>
              )}
              {rechten.projectbeheer && m.status === "voorgesteld" && (
                <button className="knop" onClick={() => setBewerkMw(m.id)}>
                  Wijzigen
                </button>
              )}
              {rechten.projectbeheer && m.status === "akkoord" && (
                <button
                  className="knop"
                  onClick={() =>
                    actie(`/api/project/meerwerk/${m.id}/klaar`, "PUT")
                  }
                >
                  Klaar
                </button>
              )}
            </div>
          </div>
        ),
      )}
      {rechten.projectbeheer && (
        <form className="formulier" onSubmit={voegToe}>
          <input
            required
            placeholder="Meerwerk, bijv. Academies en tarieven"
            value={nieuw.titel}
            onChange={(e) => setNieuw({ ...nieuw, titel: e.target.value })}
          />
          <input
            placeholder="Toelichting (optioneel)"
            value={nieuw.omschrijving}
            onChange={(e) =>
              setNieuw({ ...nieuw, omschrijving: e.target.value })
            }
          />
          <input
            required
            className="kort"
            placeholder="Uren, bijv. 4"
            value={nieuw.uren}
            onChange={(e) => setNieuw({ ...nieuw, uren: e.target.value })}
          />
          <button className="knop goed" type="submit">
            Voorstellen
          </button>
        </form>
      )}
    </section>
  );
}

function UrenFormulier({
  projecten,
  actie,
}: {
  projecten: Project[];
  actie: Actie;
}) {
  const [f, setF] = useState({
    project_id: projecten[0]?.id ?? 0,
    meerwerk_id: "",
    datum: vandaag(),
    uren: "",
    omschrijving: "",
    ticket: "",
  });
  const project = projecten.find((p) => p.id === Number(f.project_id));
  const meerwerk = (project?.meerwerk ?? []).filter(
    (m) => m.status === "akkoord" || m.status === "klaar",
  );

  const boek = async (e: FormEvent) => {
    e.preventDefault();
    const melding = await actie("/api/project/uren", "POST", {
      project_id: Number(f.project_id),
      meerwerk_id: f.meerwerk_id ? Number(f.meerwerk_id) : null,
      datum: f.datum,
      minuten: naarMinuten(f.uren),
      omschrijving: f.omschrijving,
      ticket: f.ticket || null,
    });
    if (!melding) setF({ ...f, uren: "", omschrijving: "", ticket: "" });
  };

  return (
    <form className="formulier" onSubmit={boek}>
      <select
        value={f.project_id}
        onChange={(e) =>
          setF({ ...f, project_id: Number(e.target.value), meerwerk_id: "" })
        }
      >
        {projecten.map((p) => (
          <option key={p.id} value={p.id}>
            {p.nummer} · {p.naam}
          </option>
        ))}
      </select>
      <select
        value={f.meerwerk_id}
        onChange={(e) => setF({ ...f, meerwerk_id: e.target.value })}
      >
        <option value="">Binnen de scope</option>
        {meerwerk.map((m) => (
          <option key={m.id} value={m.id}>
            Meerwerk: {m.titel}
          </option>
        ))}
      </select>
      <input
        type="date"
        required
        value={f.datum}
        onChange={(e) => setF({ ...f, datum: e.target.value })}
      />
      <input
        required
        className="kort"
        placeholder="Uren, bijv. 1,5"
        value={f.uren}
        onChange={(e) => setF({ ...f, uren: e.target.value })}
      />
      <input
        required
        placeholder="Omschrijving"
        value={f.omschrijving}
        onChange={(e) => setF({ ...f, omschrijving: e.target.value })}
      />
      <input
        className="kort"
        placeholder="Ticket"
        value={f.ticket}
        onChange={(e) => setF({ ...f, ticket: e.target.value })}
      />
      <button className="knop goed" type="submit">
        Boeken
      </button>
    </form>
  );
}

function FactuurFormulier({
  projecten,
  actie,
}: {
  projecten: Project[];
  actie: Actie;
}) {
  const [f, setF] = useState({
    nummer: "",
    datum: vandaag(),
    bedrag: "",
    uren: "",
    project_id: "",
  });

  const registreer = async (e: FormEvent) => {
    e.preventDefault();
    const melding = await actie("/api/project/facturen", "POST", {
      nummer: f.nummer,
      datum: f.datum,
      bedrag: f.bedrag,
      minuten: naarMinuten(f.uren || "0"),
      project_id: f.project_id ? Number(f.project_id) : null,
    });
    if (!melding) setF({ ...f, nummer: "", bedrag: "", uren: "" });
  };

  return (
    <form className="formulier" onSubmit={registreer}>
      <input
        required
        className="kort"
        placeholder="Nummer"
        value={f.nummer}
        onChange={(e) => setF({ ...f, nummer: e.target.value })}
      />
      <input
        type="date"
        required
        value={f.datum}
        onChange={(e) => setF({ ...f, datum: e.target.value })}
      />
      <input
        required
        className="kort"
        placeholder="Bedrag, bijv. 750"
        value={f.bedrag}
        onChange={(e) => setF({ ...f, bedrag: e.target.value })}
      />
      <input
        required
        className="kort"
        placeholder="Gedekte uren"
        value={f.uren}
        onChange={(e) => setF({ ...f, uren: e.target.value })}
      />
      <select
        value={f.project_id}
        onChange={(e) => setF({ ...f, project_id: e.target.value })}
      >
        <option value="">Beide projecten</option>
        {projecten.map((p) => (
          <option key={p.id} value={p.id}>
            {p.nummer} · {p.naam}
          </option>
        ))}
      </select>
      <button className="knop goed" type="submit">
        Registreren
      </button>
    </form>
  );
}

function UrenBewerken({
  regel,
  sluit,
  actie,
}: {
  regel: Urenregel;
  sluit: () => void;
  actie: Actie;
}) {
  const [f, setF] = useState({
    datum: regel.datum,
    uren: alsUren(regel.minuten),
    omschrijving: regel.omschrijving,
    ticket: regel.ticket ?? "",
  });
  const bewaar = async (e: FormEvent) => {
    e.preventDefault();
    const melding = await actie(`/api/project/uren/${regel.id}`, "PUT", {
      datum: f.datum,
      minuten: naarMinuten(f.uren),
      omschrijving: f.omschrijving,
      ticket: f.ticket || null,
    });
    if (!melding) sluit();
  };
  return (
    <tr>
      <td colSpan={7}>
        <form className="formulier" onSubmit={bewaar}>
          <input
            type="date"
            required
            value={f.datum}
            onChange={(e) => setF({ ...f, datum: e.target.value })}
          />
          <input
            required
            className="kort"
            value={f.uren}
            onChange={(e) => setF({ ...f, uren: e.target.value })}
          />
          <input
            required
            value={f.omschrijving}
            onChange={(e) => setF({ ...f, omschrijving: e.target.value })}
          />
          <input
            className="kort"
            placeholder="Ticket"
            value={f.ticket}
            onChange={(e) => setF({ ...f, ticket: e.target.value })}
          />
          <button className="knop goed" type="submit">
            Opslaan
          </button>
          <button className="knop" type="button" onClick={sluit}>
            Annuleren
          </button>
        </form>
      </td>
    </tr>
  );
}

function MeerwerkBewerken({
  m,
  sluit,
  actie,
}: {
  m: Meerwerk;
  sluit: () => void;
  actie: Actie;
}) {
  const [f, setF] = useState({
    titel: m.titel,
    omschrijving: m.omschrijving ?? "",
    uren: alsUren(m.geschat_minuten),
  });
  const bewaar = async (e: FormEvent) => {
    e.preventDefault();
    const melding = await actie(`/api/project/meerwerk/${m.id}`, "PUT", {
      titel: f.titel,
      omschrijving: f.omschrijving || null,
      geschat_minuten: naarMinuten(f.uren),
    });
    if (!melding) sluit();
  };
  return (
    <form className="formulier meerwerk" onSubmit={bewaar}>
      <input
        required
        value={f.titel}
        onChange={(e) => setF({ ...f, titel: e.target.value })}
      />
      <input
        placeholder="Toelichting"
        value={f.omschrijving}
        onChange={(e) => setF({ ...f, omschrijving: e.target.value })}
      />
      <input
        required
        className="kort"
        value={f.uren}
        onChange={(e) => setF({ ...f, uren: e.target.value })}
      />
      <button className="knop goed" type="submit">
        Opslaan
      </button>
      <button className="knop" type="button" onClick={sluit}>
        Annuleren
      </button>
    </form>
  );
}
