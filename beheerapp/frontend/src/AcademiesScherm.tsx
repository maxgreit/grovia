import React, { FormEvent, useCallback, useEffect, useState } from "react";

// Academies en tarieven (GRO-129): links een tegel per academie, rechts de gekozen academie met
// training (dag, tijd, locatie, actief), de tarieven van vandaag als tabel speler/keeper × vorm,
// en de geplande en eerdere tarieven. Alleen een beheerder wijzigt.
type Soort = "speler" | "keeper";
type Vorm = "maand" | "jaar" | "los";
type Tarief = {
  id: number;
  soort: Soort;
  vorm: Vorm;
  bedrag_cent: number;
  afdracht_cent: number;
  geldig_vanaf: string;
  geldt_nu: boolean;
  ingegaan: boolean;
};
type Academie = {
  code: string;
  naam: string;
  trainingsdag: number | null;
  trainingstijd: string | null;
  locatie: string | null;
  actief: boolean;
  tarieven: Tarief[];
};
type Overzicht = {
  academies: Academie[];
  vandaag: string;
  rechten: { wijzigen: boolean };
};
type Actie = (pad: string, methode: string, body?: unknown) => Promise<string | null>;

const DAGEN = ["maandag", "dinsdag", "woensdag", "donderdag", "vrijdag", "zaterdag", "zondag"];
const SOORTEN: Record<Soort, string> = { speler: "Speler", keeper: "Keeper" };
const VORMEN: Record<Vorm, string> = { maand: "Maandabonnement", jaar: "Jaarabonnement", los: "Losse training" };
// Logo's van de academiepagina's op grovia.nl (frontend/public/logos).
const LOGO: Record<string, string> = { KA: "KA", SU: "SU", SVW: "SVW", MM: "MM" };

const EURO = new Intl.NumberFormat("nl-NL", { style: "currency", currency: "EUR" });
const euro = (cent: number) => EURO.format(cent / 100);
const datum = (iso: string) =>
  new Date(`${iso}T12:00:00`).toLocaleDateString("nl-NL", { day: "numeric", month: "short", year: "numeric" });
const morgen = (iso: string) => {
  const d = new Date(`${iso}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + 1);
  return d.toISOString().slice(0, 10);
};
const training = (a: Academie) =>
  a.trainingsdag
    ? `${DAGEN[a.trainingsdag - 1]}${a.trainingstijd ? ` ${a.trainingstijd}` : ""}`
    : "Geen trainingsdag";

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

function Logo({ code, groot }: { code: string; groot?: boolean }) {
  const [mis, setMis] = useState(false);
  return (
    <span className={`aca-logo ${groot ? "groot" : ""}`}>
      {LOGO[code] && !mis ? <img src={`/logos/${LOGO[code]}.png`} alt="" onError={() => setMis(true)} /> : code}
    </span>
  );
}

export default function AcademiesScherm() {
  const [data, setData] = useState<Overzicht | null>(null);
  const [fout, setFout] = useState<string | null>(null);
  const [gekozen, setGekozen] = useState<string | null>(null);

  const laad = useCallback(() => {
    fetch("/api/academies", { credentials: "same-origin" })
      .then(async (a) => (a.ok ? setData((await a.json()) as Overzicht) : setFout(`HTTP ${a.status}`)))
      .catch(() => setFout("niet bereikbaar"));
  }, []);
  useEffect(laad, [laad]);

  const actie: Actie = async (pad, methode, body) => {
    const melding = await stuur(pad, methode, body);
    if (melding) setFout(melding);
    else {
      setFout(null);
      laad();
    }
    return melding;
  };

  if (!data)
    return fout ? <div className="melding">Kon de academies niet laden ({fout}).</div> : <p className="stil">Laden…</p>;

  // Actieve academies eerst; standaard de eerste actieve.
  const academies = [...data.academies].sort((x, y) => Number(y.actief) - Number(x.actief));
  const huidig = academies.find((a) => a.code === gekozen) ?? academies[0];

  return (
    <>
      <div className="kop">
        <h1>Academies</h1>
        <p>Trainingsdag, locatie en de tarieven per training. Een nieuw tarief gaat in op zijn ingangsdatum.</p>
      </div>
      {fout && <div className="melding">{fout}</div>}
      <div className="aca-raster">
        <nav className="aca-lijst" aria-label="Academies">
          {academies.map((a) => (
            <Tegel
              key={a.code}
              academie={a}
              aan={a.code === huidig?.code}
              kies={() => {
                setGekozen(a.code);
                setFout(null);
              }}
            />
          ))}
        </nav>
        {huidig && (
          <Detail
            key={huidig.code}
            academie={huidig}
            wijzigen={data.rechten.wijzigen}
            vandaag={data.vandaag}
            actie={actie}
          />
        )}
      </div>
    </>
  );
}

function Tegel({ academie: a, aan, kies }: { academie: Academie; aan: boolean; kies: () => void }) {
  const prijs = (soort: Soort) => a.tarieven.find((t) => t.geldt_nu && t.soort === soort && t.vorm === "maand");
  const speler = prijs("speler");
  const keeper = prijs("keeper");
  return (
    <button
      type="button"
      className={`aca-tegel ${aan ? "aan" : ""} ${a.actief ? "" : "uit"}`}
      onClick={kies}
      aria-label={a.naam}
      aria-pressed={aan}
    >
      <Logo code={a.code} />
      <span className="aca-tegel-tekst">
        <b>{a.naam}</b>
        <small>{a.actief ? training(a) : "Niet actief"}</small>
        <small className="aca-tegel-prijs">
          {speler || keeper
            ? [speler && `speler ${euro(speler.bedrag_cent)}`, keeper && `keeper ${euro(keeper.bedrag_cent)}`]
                .filter(Boolean)
                .join(" · ")
            : "Nog geen tarief"}
        </small>
      </span>
    </button>
  );
}

function Detail({
  academie: a,
  wijzigen,
  vandaag,
  actie,
}: {
  academie: Academie;
  wijzigen: boolean;
  vandaag: string;
  actie: Actie;
}) {
  const nu = (soort: Soort, vorm: Vorm) => a.tarieven.find((t) => t.geldt_nu && t.soort === soort && t.vorm === vorm);
  const vormen = (Object.keys(VORMEN) as Vorm[]).filter(
    (v) => v !== "los" || a.tarieven.some((t) => t.vorm === "los"),
  );
  const gepland = a.tarieven.filter((t) => !t.ingegaan);
  const eerder = a.tarieven.filter((t) => t.ingegaan && !t.geldt_nu);

  return (
    <section className="aca-detail">
      <header className="aca-kop">
        <Logo code={a.code} groot />
        <div>
          <h2>{a.naam}</h2>
          <span className="stil">
            {a.code} · {training(a)}
            {a.locatie ? ` · ${a.locatie}` : ""}
          </span>
        </div>
        <span className={`badge ${a.actief ? "goed" : ""}`}>{a.actief ? "actief" : "niet actief"}</span>
      </header>

      <div className="aca-blok">
        <h3>Training</h3>
        {wijzigen ? (
          <TrainingFormulier academie={a} actie={actie} />
        ) : (
          <dl className="aca-gegevens">
            <dt>Trainingsdag</dt>
            <dd>{a.trainingsdag ? DAGEN[a.trainingsdag - 1] : "—"}</dd>
            <dt>Tijd</dt>
            <dd>{a.trainingstijd ?? "—"}</dd>
            <dt>Locatie</dt>
            <dd>{a.locatie ?? "—"}</dd>
          </dl>
        )}
      </div>

      <Lessen academie={a} wijzigen={wijzigen} vandaag={vandaag} actie={actie} />

      <div className="aca-blok">
        <h3>Tarieven van vandaag</h3>
        <p className="stil klein">Prijs per training, met daaronder de afdracht aan de club per training.</p>
        <div className="aca-matrix" style={{ "--vormen": vormen.length } as React.CSSProperties}>
          <span />
          {vormen.map((v) => (
            <span key={v} className="aca-matrix-kop">
              {VORMEN[v]}
            </span>
          ))}
          {(Object.keys(SOORTEN) as Soort[]).map((s) => (
            <MatrixRij key={s} soort={s} vormen={vormen} nu={nu} />
          ))}
        </div>
      </div>

      {wijzigen && <NieuwTarief code={a.code} vandaag={vandaag} actie={actie} />}

      {gepland.length > 0 && (
        <div className="aca-blok">
          <h3>Gepland</h3>
          <TariefTabel tarieven={gepland} verwijder={wijzigen ? (t) => actie(`/api/academies/${a.code}/tarieven/${t.id}`, "DELETE") : undefined} />
        </div>
      )}
      {eerder.length > 0 && (
        <details className="aca-blok aca-historie">
          <summary>Eerdere tarieven ({eerder.length})</summary>
          <TariefTabel tarieven={eerder} />
        </details>
      )}
    </section>
  );
}

function MatrixRij({
  soort,
  vormen,
  nu,
}: {
  soort: Soort;
  vormen: Vorm[];
  nu: (s: Soort, v: Vorm) => Tarief | undefined;
}) {
  return (
    <>
      <span className="aca-matrix-soort">{SOORTEN[soort]}</span>
      {vormen.map((v) => {
        const t = nu(soort, v);
        return (
          <span key={v} className={`aca-matrix-cel ${t ? "" : "leeg"}`}>
            {t ? (
              <>
                <b>{euro(t.bedrag_cent)}</b>
                <small>afdracht {euro(t.afdracht_cent)}</small>
                <small>sinds {datum(t.geldig_vanaf)}</small>
              </>
            ) : (
              <small>geen tarief</small>
            )}
          </span>
        );
      })}
    </>
  );
}

function TariefTabel({ tarieven, verwijder }: { tarieven: Tarief[]; verwijder?: (t: Tarief) => void }) {
  return (
    <div className="tabel-houder">
      <table className="tabel">
        <thead>
          <tr>
            <th>Ingang</th>
            <th>Soort</th>
            <th>Vorm</th>
            <th className="getal">Prijs</th>
            <th className="getal">Afdracht</th>
            {verwijder && <th />}
          </tr>
        </thead>
        <tbody>
          {tarieven.map((t) => (
            <tr key={t.id}>
              <td>{datum(t.geldig_vanaf)}</td>
              <td>{SOORTEN[t.soort]}</td>
              <td>{VORMEN[t.vorm]}</td>
              <td className="getal sterk">{euro(t.bedrag_cent)}</td>
              <td className="getal">{euro(t.afdracht_cent)}</td>
              {verwijder && (
                <td className="getal">
                  <button className="knop klein-knop" onClick={() => verwijder(t)}>
                    Verwijderen
                  </button>
                </td>
              )}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function TrainingFormulier({ academie: a, actie }: { academie: Academie; actie: Actie }) {
  const [dag, setDag] = useState(a.trainingsdag ? String(a.trainingsdag) : "");
  const [tijd, setTijd] = useState(a.trainingstijd ?? "");
  const [locatie, setLocatie] = useState(a.locatie ?? "");
  const [actief, setActief] = useState(a.actief);
  const gewijzigd =
    dag !== (a.trainingsdag ? String(a.trainingsdag) : "") ||
    tijd !== (a.trainingstijd ?? "") ||
    locatie.trim() !== (a.locatie ?? "") ||
    actief !== a.actief;

  const opslaan = (e: FormEvent) => {
    e.preventDefault();
    actie(`/api/academies/${a.code}`, "PUT", {
      trainingsdag: dag ? Number(dag) : null,
      trainingstijd: tijd || null,
      locatie: locatie.trim() || null,
      actief,
    });
  };

  return (
    <form className="aca-velden" onSubmit={opslaan}>
      <label>
        Trainingsdag
        <select value={dag} onChange={(e) => setDag(e.target.value)}>
          <option value="">Geen</option>
          {DAGEN.map((d, i) => (
            <option key={d} value={i + 1}>
              {d}
            </option>
          ))}
        </select>
      </label>
      <label>
        Tijd
        <input type="time" value={tijd} onChange={(e) => setTijd(e.target.value)} />
      </label>
      <label className="breed">
        Locatie
        <input value={locatie} maxLength={200} placeholder="Bijv. Sportpark De Wiel" onChange={(e) => setLocatie(e.target.value)} />
      </label>
      <label className="aca-schakel">
        <input type="checkbox" checked={actief} onChange={(e) => setActief(e.target.checked)} />
        Actief (biedt abonnementen aan)
      </label>
      <div className="aca-acties">
        <button className="knop goed" disabled={!gewijzigd}>
          Opslaan
        </button>
      </div>
    </form>
  );
}

function NieuwTarief({ code, vandaag, actie }: { code: string; vandaag: string; actie: Actie }) {
  const [open, setOpen] = useState(false);
  const [soort, setSoort] = useState<Soort>("speler");
  const [vorm, setVorm] = useState<Vorm>("maand");
  const [bedrag, setBedrag] = useState("");
  const [afdracht, setAfdracht] = useState("");
  // Standaard morgen: een tarief dat vandaag ingaat is meteen definitief (niet meer te verwijderen).
  const [vanaf, setVanaf] = useState(() => morgen(vandaag));

  if (!open)
    return (
      <div className="aca-acties">
        <button className="knop goed" onClick={() => setOpen(true)}>
          Nieuw tarief
        </button>
      </div>
    );

  const toevoegen = async (e: FormEvent) => {
    e.preventDefault();
    const melding = await actie(`/api/academies/${code}/tarieven`, "POST", {
      soort,
      vorm,
      bedrag,
      afdracht,
      geldig_vanaf: vanaf,
    });
    if (!melding) {
      setBedrag("");
      setAfdracht("");
      setOpen(false);
    }
  };

  return (
    <form className="aca-blok aca-nieuw" onSubmit={toevoegen}>
      <h3>Nieuw tarief</h3>
      <div className="aca-velden">
        <label>
          Soort
          <select value={soort} onChange={(e) => setSoort(e.target.value as Soort)}>
            {Object.entries(SOORTEN).map(([w, n]) => (
              <option key={w} value={w}>
                {n}
              </option>
            ))}
          </select>
        </label>
        <label>
          Vorm
          <select value={vorm} onChange={(e) => setVorm(e.target.value as Vorm)}>
            {Object.entries(VORMEN).map(([w, n]) => (
              <option key={w} value={w}>
                {n}
              </option>
            ))}
          </select>
        </label>
        <label>
          Prijs per training
          <input inputMode="decimal" required placeholder="12,75" value={bedrag} onChange={(e) => setBedrag(e.target.value)} />
        </label>
        <label>
          Afdracht per training
          <input inputMode="decimal" required placeholder="1,50" value={afdracht} onChange={(e) => setAfdracht(e.target.value)} />
        </label>
        <label>
          Ingangsdatum
          <input type="date" required value={vanaf} onChange={(e) => setVanaf(e.target.value)} />
        </label>
      </div>
      <p className="stil klein">
        Het huidige tarief blijft gelden tot de ingangsdatum. Een tarief dat is ingegaan kan niet meer weg.
      </p>
      <div className="aca-acties">
        <button type="button" className="knop" onClick={() => setOpen(false)}>
          Annuleren
        </button>
        <button className="knop goed">Toevoegen</button>
      </div>
    </form>
  );
}

// --- Lessen (GRO-122): trainingen per maand en lesvrije periodes -------------------

type Maand = { maand: string; aantal: number; uitgevallen: number; datums: string[] };
type Lesvrij = { id: number; academie_code: string | null; van: string; tot: string; omschrijving: string };

const maandNaam = (ym: string) =>
  new Date(`${ym}-15T12:00:00`).toLocaleDateString("nl-NL", { month: "short", year: "2-digit" });
const kort = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString("nl-NL", { day: "numeric", month: "short" });

function Lessen({ academie: a, wijzigen, vandaag, actie }: { academie: Academie; wijzigen: boolean; vandaag: string; actie: Actie }) {
  const [data, setData] = useState<{ maanden: Maand[]; lesvrij: Lesvrij[] } | null>(null);
  const [fout, setFout] = useState(false);
  useEffect(() => {
    fetch(`/api/academies/${a.code}/lessen`, { credentials: "same-origin" })
      .then(async (r) => {
        if (!r.ok) throw new Error(String(r.status));
        setData(await r.json());
        setFout(false);
      })
      .catch(() => setFout(true));
  }, [a]); // a is na elke wijziging een nieuw object: dan opnieuw laden
  if (fout) return <div className="melding">Kon de trainingen niet laden.</div>;
  if (!data) return null;
  const totaal = data.maanden.reduce((som, m) => som + m.aantal, 0);

  return (
    <div className="aca-blok">
      <h3>Trainingen per maand</h3>
      <p className="stil klein">
        {a.trainingsdag && a.actief
          ? `Vanaf vandaag ${totaal} trainingen tot het einde van het seizoen. De incasso is het aantal × de prijs.`
          : "Geen trainingen: stel een trainingsdag in en zet de academie op actief."}
      </p>
      <div className="aca-maanden">
        {data.maanden.map((m) => (
          <div key={m.maand} className={`aca-maand ${m.aantal ? "" : "leeg"}`} title={m.datums.map(kort).join(", ")}>
            <span>{maandNaam(m.maand)}</span>
            <b>{m.aantal}</b>
            {m.aantal === 0 && <small className="stil">geen training</small>}
            {m.uitgevallen > 0 && <small>{m.uitgevallen} uitgevallen</small>}
          </div>
        ))}
      </div>

      <h3 className="aca-tussenkop">Lesvrije periodes</h3>
      {data.lesvrij.length ? (
        <ul className="aca-vrij">
          {data.lesvrij.map((p) => (
            <li key={p.id}>
              <span>
                <b>{p.omschrijving}</b> {kort(p.van)} t/m {kort(p.tot)}
                <span className={`badge ${p.academie_code ? "" : "wacht"}`}>
                  {p.academie_code ? "deze academie" : "alle academies"}
                </span>
              </span>
              {wijzigen && p.tot >= vandaag && (
                <button className="knop klein-knop" onClick={() => actie(`/api/lesvrij/${p.id}`, "DELETE")}>
                  Verwijderen
                </button>
              )}
            </li>
          ))}
        </ul>
      ) : (
        <p className="stil klein">Nog geen lesvrije periodes.</p>
      )}
      {wijzigen && <NieuweLesvrij code={a.code} vandaag={vandaag} actie={actie} />}
    </div>
  );
}

function NieuweLesvrij({ code, vandaag, actie }: { code: string; vandaag: string; actie: Actie }) {
  const [open, setOpen] = useState(false);
  const [omschrijving, setOmschrijving] = useState("");
  const [van, setVan] = useState(vandaag);
  const [tot, setTot] = useState(vandaag);
  const [alle, setAlle] = useState(true);

  if (!open)
    return (
      <div className="aca-acties">
        <button className="knop" onClick={() => setOpen(true)}>
          Lesvrije periode toevoegen
        </button>
      </div>
    );

  const toevoegen = async (e: FormEvent) => {
    e.preventDefault();
    const melding = await actie("/api/lesvrij", "POST", { academie_code: alle ? null : code, van, tot, omschrijving });
    if (!melding) {
      setOmschrijving("");
      setOpen(false);
    }
  };

  return (
    <form className="aca-nieuw" onSubmit={toevoegen}>
      <div className="aca-velden">
        <label className="breed">
          Omschrijving
          <input required maxLength={100} placeholder="Bijv. Kerstvakantie" value={omschrijving} onChange={(e) => setOmschrijving(e.target.value)} />
        </label>
        <label>
          Van
          <input type="date" required value={van} onChange={(e) => setVan(e.target.value)} />
        </label>
        <label>
          Tot en met
          <input type="date" required min={van} value={tot} onChange={(e) => setTot(e.target.value)} />
        </label>
        <label className="aca-schakel">
          <input type="checkbox" checked={alle} onChange={(e) => setAlle(e.target.checked)} />
          Voor alle academies (zoals een schoolvakantie)
        </label>
        <div className="aca-acties">
          <button type="button" className="knop" onClick={() => setOpen(false)}>
            Annuleren
          </button>
          <button className="knop goed">Toevoegen</button>
        </div>
      </div>
    </form>
  );
}
