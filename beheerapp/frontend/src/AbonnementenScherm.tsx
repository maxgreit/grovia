import { useCallback, useEffect, useState } from "react";
import { metTest } from "./testmodus";

// Abonnementen en deelnemers (GRO-120). De gegevens komen uit WooCommerce via de koppeling (GRO-117).
// Pauzeren en hervatten maken of korten een goedgekeurde pauze in, net als bij een aanvraag van de ouder
// (GRO-112); WordPress neemt die binnen een uur over.

type Status = "pending" | "active" | "on-hold" | "pending-cancel" | "cancelled" | "expired";
type Rij = {
  id: number;
  woo_abonnement_id: number | null;
  kind: string;
  ouder: string;
  kinderen_op_account: number;
  academie_code: string;
  soort: "speler" | "keeper";
  vorm: "maand" | "jaar";
  status: Status;
  gepauzeerd_tot: string | null;
  volgende_betaling_op: string | null;
  eind_op: string | null;
  laatste_bedrag_cent: number | null;
  laatste_korting_cent: number | null;
};
type Lijst = { tellers: Record<"alle" | Status, number>; afgekapt: boolean; abonnementen: Rij[] };
type Tijdregel = {
  moment: string;
  soort: "gebeurtenis" | "betaling" | "pauze";
  titel: string;
  toon: string;
  bedrag_cent?: number;
  korting_cent?: number;
  status?: string;
  woo_order_id?: number;
  van?: string;
  tot?: string;
  reden?: string;
};
type Periode = { id: number; van: string; tot: string };
type Detail = {
  id: number;
  woo_abonnement_id: number | null;
  status: Status;
  academie_code: string;
  soort: string;
  vorm: string;
  start_op: string;
  volgende_betaling_op: string | null;
  eind_op: string | null;
  kind: { id: number; naam: string; geboortedatum: string | null; club: string | null; team: string | null };
  ouder: { naam: string; email: string; telefoon: string | null };
  ook_op_account: { id: number; kind: string; academie_code: string; status: Status }[];
  pauze: { loopt: Periode | null; gepland: Periode | null };
  tijdlijn: Tijdregel[];
  rechten: { pauzeren: boolean; hervatten: boolean };
};
type Deelnemer = {
  kind_id: number;
  kind: string;
  ouder: string;
  geboortejaar: number | null;
  club: string | null;
  team: string | null;
  abonnementen: { id: number; academie_code: string; soort: string; status: Status }[];
  laatste_inschrijving: { academie_code: string | null; inschrijving: string | null; product: string; besteld_op: string; status: string } | null;
};

const STATUS: Record<Status, { label: string; klasse: string }> = {
  active: { label: "Actief", klasse: "goed" },
  "on-hold": { label: "Wacht op betaling", klasse: "wacht" },
  "pending-cancel": { label: "Opgezegd", klasse: "bezig" },
  cancelled: { label: "Geannuleerd", klasse: "fout" },
  expired: { label: "Afgelopen", klasse: "" },
  pending: { label: "Nog niet betaald", klasse: "wacht" },
};
const TABS: ("alle" | Status)[] = ["alle", "active", "on-hold", "pending-cancel", "cancelled", "expired", "pending"];
const ACADEMIES: [string, string][] = [
  ["", "Alle academies"],
  ["KA", "Kolping"],
  ["SU", "Schagen United"],
  ["SVW", "SVW'27"],
];
const ORDERSTATUS: Record<string, string> = {
  completed: "betaald",
  processing: "betaald",
  pending: "wacht op betaling",
  "on-hold": "wacht op betaling",
  failed: "mislukt",
  cancelled: "geannuleerd",
  refunded: "terugbetaald",
  "checkout-draft": "niet afgerond",
};
const REDENEN = { blessure: "Langdurige blessure", omstandigheden: "Bijzondere omstandigheden", anders: "Anders" };

const euro = (cent: number) => (cent / 100).toLocaleString("nl-NL", { style: "currency", currency: "EUR" });
const datum = (iso: string, jaar = true) =>
  new Date(`${iso.slice(0, 10)}T12:00:00`).toLocaleDateString("nl-NL", {
    day: "numeric",
    month: "short",
    ...(jaar ? { year: "numeric" } : {}),
  });
const vandaagIso = () => new Date().toLocaleDateString("sv-SE");

function Badge({ status, tot }: { status: Status; tot?: string | null }) {
  if (tot && status === "active") return <span className="badge wacht">Gepauzeerd t/m {datum(tot, false)}</span>;
  const s = STATUS[status];
  return <span className={`badge ${s.klasse}`}>{s.label}</span>;
}

async function foutTekst(a: Response): Promise<string> {
  try {
    const d = await a.json();
    return typeof d.detail === "string" ? d.detail : "Controleer de invoer.";
  } catch {
    return `Fout ${a.status}`;
  }
}

function idUitAdres(): number | null {
  const m = /^#abonnementen\/(\d+)$/.exec(window.location.hash);
  return m ? Number(m[1]) : null;
}

export default function AbonnementenScherm() {
  const [weergave, setWeergave] = useState<"abonnementen" | "deelnemers">("abonnementen");
  const [academie, setAcademie] = useState("");
  const [q, setQ] = useState("");
  const [gekozen, setGekozen] = useState<number | null>(idUitAdres);

  // Een link als #abonnementen/12 (vanaf het dashboard) opent dat abonnement.
  useEffect(() => {
    const opWissel = () => {
      const id = idUitAdres();
      if (id !== null) setGekozen(id);
    };
    window.addEventListener("hashchange", opWissel);
    return () => window.removeEventListener("hashchange", opWissel);
  }, []);
  const sluit = () => {
    setGekozen(null);
    if (idUitAdres() !== null) history.replaceState(null, "", "#abonnementen");
  };

  return (
    <>
      <div className="kop">
        <h1>Abonnementen en deelnemers</h1>
        <p>
          Uit WooCommerce, bijgewerkt bij elke wijziging en elke nacht. Eén abonnement per kind; een ouder kan meer
          kinderen op één account hebben.
        </p>
      </div>
      <div className="balk">
        <div className="tabs">
          <button className={weergave === "abonnementen" ? "aan" : ""} onClick={() => setWeergave("abonnementen")}>
            Abonnementen
          </button>
          <button className={weergave === "deelnemers" ? "aan" : ""} onClick={() => setWeergave("deelnemers")}>
            Deelnemers
          </button>
        </div>
        <div className="knoppen">
          <input
            className="zoek"
            placeholder={weergave === "abonnementen" ? "Zoek op kind, ouder of #nummer" : "Zoek op kind of ouder"}
            value={q}
            onChange={(e) => setQ(e.target.value)}
          />
          <select className="keuze" value={academie} onChange={(e) => setAcademie(e.target.value)}>
            {ACADEMIES.map(([code, naam]) => (
              <option key={code} value={code}>
                {naam}
              </option>
            ))}
          </select>
        </div>
      </div>
      {weergave === "abonnementen" ? (
        <Abonnementen academie={academie} q={q} kies={setGekozen} />
      ) : (
        <Deelnemers academie={academie} q={q} kies={setGekozen} />
      )}
      {gekozen !== null && <AbonnementDetail id={gekozen} sluit={sluit} kies={setGekozen} />}
    </>
  );
}

function useVertraagd(waarde: string, ms = 250) {
  const [v, setV] = useState(waarde);
  useEffect(() => {
    const t = setTimeout(() => setV(waarde), ms);
    return () => clearTimeout(t);
  }, [waarde, ms]);
  return v;
}

function Abonnementen({ academie, q, kies }: { academie: string; q: string; kies: (id: number) => void }) {
  const [status, setStatus] = useState<"alle" | Status>("alle");
  const [data, setData] = useState<Lijst | null>(null);
  const [fout, setFout] = useState<string | null>(null);
  const zoek = useVertraagd(q);

  useEffect(() => {
    const p = new URLSearchParams();
    if (academie) p.set("academie", academie);
    if (status !== "alle") p.set("status", status);
    if (zoek.trim()) p.set("q", zoek.trim());
    fetch(metTest(`/api/abonnementen?${p}`), { credentials: "same-origin" })
      .then(async (a) => (a.ok ? (setData((await a.json()) as Lijst), setFout(null)) : setFout(`HTTP ${a.status}`)))
      .catch(() => setFout("niet bereikbaar"));
  }, [academie, status, zoek]);

  if (!data) return fout ? <div className="melding">Kon de abonnementen niet laden ({fout}).</div> : <p className="stil">Laden…</p>;
  return (
    <>
      <div className="tabs tabs-groot">
        {TABS.map((t) => (
          <button key={t} className={status === t ? "aan" : ""} onClick={() => setStatus(t)}>
            {t === "alle" ? "Alle" : STATUS[t].label}
            <span className={`teller ${t === "on-hold" && data.tellers[t] ? "let" : ""}`}>{data.tellers[t]}</span>
          </button>
        ))}
      </div>
      <div className="tabel-houder">
        <table className="tabel">
          <thead>
            <tr>
              <th>#</th>
              <th>Kind</th>
              <th>Academie</th>
              <th>Soort</th>
              <th>Status</th>
              <th>Volgende incasso</th>
              <th className="getal">Laatste bedrag</th>
            </tr>
          </thead>
          <tbody>
            {data.abonnementen.map((a) => (
              <tr key={a.id} className="klikbaar" onClick={() => kies(a.id)}>
                <td className="stil">{a.woo_abonnement_id ?? "—"}</td>
                <td>
                  <span className="sterk">{a.kind}</span>
                  <div className="stil klein">
                    {a.ouder}
                    {a.kinderen_op_account > 1 ? ` · ${a.kinderen_op_account} kinderen` : ""}
                  </div>
                </td>
                <td>{a.academie_code}</td>
                <td>
                  {a.soort}
                  {a.vorm === "jaar" ? " · jaar" : ""}
                </td>
                <td>
                  <Badge status={a.status} tot={a.gepauzeerd_tot} />
                </td>
                <td>
                  {a.status === "active" && a.volgende_betaling_op ? (
                    datum(a.volgende_betaling_op)
                  ) : a.eind_op ? (
                    <span className="stil">loopt t/m {datum(a.eind_op)}</span>
                  ) : (
                    <span className="stil">—</span>
                  )}
                </td>
                <td className="getal">
                  {a.laatste_bedrag_cent !== null ? euro(a.laatste_bedrag_cent) : "—"}
                  {!!a.laatste_korting_cent && <div className="klein goed-tekst">−{euro(a.laatste_korting_cent)} uitval</div>}
                </td>
              </tr>
            ))}
            {!data.abonnementen.length && (
              <tr>
                <td colSpan={7} className="stil leeg">
                  Geen abonnementen gevonden.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
      {data.afgekapt && <p className="stil klein">De eerste 500 getoond; zoek of filter om de rest te zien.</p>}
    </>
  );
}

function Deelnemers({ academie, q, kies }: { academie: string; q: string; kies: (id: number) => void }) {
  const [data, setData] = useState<{ deelnemers: Deelnemer[]; afgekapt: boolean } | null>(null);
  const [fout, setFout] = useState<string | null>(null);
  const zoek = useVertraagd(q);

  useEffect(() => {
    const p = new URLSearchParams();
    if (academie) p.set("academie", academie);
    if (zoek.trim()) p.set("q", zoek.trim());
    fetch(metTest(`/api/deelnemers?${p}`), { credentials: "same-origin" })
      .then(async (a) => (a.ok ? (setData(await a.json()), setFout(null)) : setFout(`HTTP ${a.status}`)))
      .catch(() => setFout("niet bereikbaar"));
  }, [academie, zoek]);

  if (!data) return fout ? <div className="melding">Kon de deelnemers niet laden ({fout}).</div> : <p className="stil">Laden…</p>;
  return (
    <>
      <div className="tabel-houder" style={{ marginTop: 10 }}>
        <table className="tabel">
          <thead>
            <tr>
              <th>Kind</th>
              <th>Geboortejaar</th>
              <th>Club / team</th>
              <th>Abonnement</th>
              <th>Laatste losse inschrijving</th>
            </tr>
          </thead>
          <tbody>
            {data.deelnemers.map((d) => (
              <tr key={d.kind_id}>
                <td>
                  <span className="sterk">{d.kind}</span>
                  <div className="stil klein">{d.ouder}</div>
                </td>
                <td>{d.geboortejaar ?? "—"}</td>
                <td>{[d.club, d.team].filter(Boolean).join(" · ") || <span className="stil">—</span>}</td>
                <td>
                  {d.abonnementen.length ? (
                    d.abonnementen.map((a) => (
                      <button key={a.id} className="knop klein-knop" onClick={() => kies(a.id)} style={{ marginRight: 4 }}>
                        {a.academie_code} {a.soort} · {STATUS[a.status].label}
                      </button>
                    ))
                  ) : (
                    <span className="stil">—</span>
                  )}
                </td>
                <td>
                  {d.laatste_inschrijving ? (
                    <>
                      {d.laatste_inschrijving.academie_code ?? ""} {d.laatste_inschrijving.inschrijving ?? d.laatste_inschrijving.product}
                      <span className="stil"> · {datum(d.laatste_inschrijving.besteld_op)}</span>
                    </>
                  ) : (
                    <span className="stil">—</span>
                  )}
                </td>
              </tr>
            ))}
            {!data.deelnemers.length && (
              <tr>
                <td colSpan={5} className="stil leeg">
                  Geen deelnemers gevonden.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
      {data.afgekapt && <p className="stil klein">De eerste 500 getoond; zoek of filter om de rest te zien.</p>}
    </>
  );
}

function AbonnementDetail({ id, sluit, kies }: { id: number; sluit: () => void; kies: (id: number) => void }) {
  const [d, setD] = useState<Detail | null>(null);
  const [fout, setFout] = useState<string | null>(null);
  const [pauzeOpen, setPauzeOpen] = useState(false);
  const [van, setVan] = useState(vandaagIso());
  const [weken, setWeken] = useState(4);
  const [reden, setReden] = useState<keyof typeof REDENEN>("blessure");
  const [toelichting, setToelichting] = useState("");

  const laad = useCallback(() => {
    setD(null);
    fetch(`/api/abonnementen/${id}`, { credentials: "same-origin" })
      .then(async (a) => (a.ok ? setD((await a.json()) as Detail) : setFout(`HTTP ${a.status}`)))
      .catch(() => setFout("niet bereikbaar"));
  }, [id]);
  useEffect(laad, [laad]);
  useEffect(() => {
    const esc = (e: KeyboardEvent) => e.key === "Escape" && sluit();
    window.addEventListener("keydown", esc);
    return () => window.removeEventListener("keydown", esc);
  }, [sluit]);

  const actie = async (pad: string, body?: unknown) => {
    const a = await fetch(`/api/abonnementen/${id}/${pad}`, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: body ? JSON.stringify(body) : undefined,
    });
    if (a.ok) {
      setD((await a.json()) as Detail);
      setFout(null);
      setPauzeOpen(false);
    } else setFout(await foutTekst(a));
  };

  const pauze = d?.pauze.loopt ?? d?.pauze.gepland;
  return (
    <div className="lade-achter" onClick={sluit}>
      <aside className="lade" onClick={(e) => e.stopPropagation()} aria-label="Abonnement">
        <div className="lade-kop">
          <div>
            <h2>{d ? d.kind.naam : "Abonnement"}</h2>
            {d && (
              <p className="stil">
                Abonnement #{d.woo_abonnement_id} · {d.academie_code} · {d.soort} · {d.vorm}abonnement
              </p>
            )}
          </div>
          <button className="knop" onClick={sluit} aria-label="Sluiten">
            ×
          </button>
        </div>
        {fout && <div className="melding">{fout}</div>}
        {!d ? (
          !fout && <p className="stil">Laden…</p>
        ) : (
          <div className="lade-inhoud">
            <div>
              <Badge status={d.status} tot={d.pauze.loopt?.tot} />
              {d.pauze.gepland && (
                <span className="stil klein">
                  {" "}
                  Pauze gepland: {datum(d.pauze.gepland.van)} t/m {datum(d.pauze.gepland.tot)}
                </span>
              )}
            </div>
            <dl className="aca-gegevens">
              <dt>Ouder</dt>
              <dd>{d.ouder.naam || "—"}</dd>
              <dt>E-mail</dt>
              <dd>{d.ouder.email}</dd>
              <dt>Telefoon</dt>
              <dd>{d.ouder.telefoon ?? "—"}</dd>
              <dt>Geboortedatum</dt>
              <dd>{d.kind.geboortedatum ? datum(d.kind.geboortedatum) : "—"}</dd>
              <dt>Club / team</dt>
              <dd>{[d.kind.club, d.kind.team].filter(Boolean).join(" · ") || "—"}</dd>
              <dt>Gestart</dt>
              <dd>{datum(d.start_op)}</dd>
              <dt>Volgende incasso</dt>
              <dd>{d.status === "active" && d.volgende_betaling_op ? datum(d.volgende_betaling_op) : "—"}</dd>
              {d.eind_op && (
                <>
                  <dt>Loopt t/m</dt>
                  <dd>{datum(d.eind_op)}</dd>
                </>
              )}
            </dl>

            {(d.rechten.pauzeren || d.rechten.hervatten) && (
              <div className="knoppen" style={{ justifyContent: "flex-start" }}>
                {d.rechten.pauzeren && (
                  <button className="knop" onClick={() => setPauzeOpen(!pauzeOpen)}>
                    Pauzeren
                  </button>
                )}
                {d.rechten.hervatten && pauze && (
                  <button className="knop goed" onClick={() => actie("hervat")}>
                    {d.pauze.loopt ? "Vandaag hervatten" : "Geplande pauze intrekken"}
                  </button>
                )}
              </div>
            )}
            {pauzeOpen && (
              <div className="aca-nieuw">
                <div className="aca-velden">
                  <label>
                    Vanaf
                    <input type="date" value={van} min={vandaagIso()} onChange={(e) => setVan(e.target.value)} />
                  </label>
                  <label>
                    Weken (1–13)
                    <input type="number" min={1} max={13} value={weken} onChange={(e) => setWeken(Number(e.target.value))} />
                  </label>
                  <label>
                    Reden
                    <select value={reden} onChange={(e) => setReden(e.target.value as keyof typeof REDENEN)}>
                      {Object.entries(REDENEN).map(([k, v]) => (
                        <option key={k} value={k}>
                          {v}
                        </option>
                      ))}
                    </select>
                  </label>
                  <label className="breed">
                    Toelichting (optioneel)
                    <input value={toelichting} maxLength={1000} onChange={(e) => setToelichting(e.target.value)} />
                  </label>
                  <div className="aca-acties">
                    <span className="stil klein" style={{ marginRight: "auto" }}>
                      Geen incasso voor de trainingen in de pauze. Het abonnement loopt daarna vanzelf door.
                    </span>
                    <button className="knop" onClick={() => setPauzeOpen(false)}>
                      Annuleren
                    </button>
                    <button className="knop goed" onClick={() => actie("pauze", { van, weken, reden, toelichting })}>
                      Pauze vastleggen
                    </button>
                  </div>
                </div>
              </div>
            )}

            {d.ook_op_account.length > 0 && (
              <div>
                <h3 className="sub">Ook op dit account</h3>
                {d.ook_op_account.map((b) => (
                  <button key={b.id} className="lade-rij" onClick={() => kies(b.id)}>
                    <span>
                      {b.kind} <span className="stil">· {b.academie_code}</span>
                    </span>
                    <Badge status={b.status} />
                  </button>
                ))}
              </div>
            )}

            <div>
              <h3 className="sub">Tijdlijn</h3>
              <ul className="tijdlijn">
                {d.tijdlijn.map((r, i) => (
                  <li key={i} className={`t-${r.toon}`}>
                    <b>{r.titel}</b>
                    {r.soort === "betaling" && (
                      <>
                        {" "}
                        {euro(r.bedrag_cent ?? 0)}
                        {!!r.korting_cent && <span className="goed-tekst"> (−{euro(r.korting_cent)} uitval)</span>}
                        <span className="stil">
                          {" "}
                          · order #{r.woo_order_id} · {ORDERSTATUS[r.status ?? ""] ?? r.status}
                        </span>
                      </>
                    )}
                    {r.soort === "pauze" && (
                      <span className="stil">
                        {" "}
                        {datum(r.van!)} t/m {datum(r.tot!)} · {REDENEN[r.reden as keyof typeof REDENEN] ?? r.reden}
                      </span>
                    )}
                    <small>{datum(r.moment)}</small>
                  </li>
                ))}
                {!d.tijdlijn.length && <li className="stil">Nog niets gebeurd.</li>}
              </ul>
            </div>
          </div>
        )}
      </aside>
    </div>
  );
}
