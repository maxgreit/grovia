import { FormEvent, useCallback, useEffect, useState } from "react";

// Academies en tarieven (GRO-129): trainingsdag, tijd, locatie en actief per academie, en per
// soort en abonnementsvorm een prijs en afdracht per training met een ingangsdatum.
type Tarief = {
  id: number;
  soort: "speler" | "keeper";
  vorm: "maand" | "jaar" | "los";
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

const DAGEN = ["maandag", "dinsdag", "woensdag", "donderdag", "vrijdag", "zaterdag", "zondag"];
const VORMEN: Record<Tarief["vorm"], string> = {
  maand: "Maandabonnement",
  jaar: "Jaarabonnement",
  los: "Losse training",
};
const EURO = new Intl.NumberFormat("nl-NL", { style: "currency", currency: "EUR" });
const euro = (cent: number) => EURO.format(cent / 100);
const morgen = (iso: string) => {
  const d = new Date(`${iso}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + 1);
  return d.toISOString().slice(0, 10);
};
const datum = (iso: string) =>
  new Date(`${iso}T12:00:00`).toLocaleDateString("nl-NL", { day: "numeric", month: "short", year: "numeric" });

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

type Actie = (pad: string, methode: string, body?: unknown) => Promise<string | null>;

export default function AcademiesScherm() {
  const [data, setData] = useState<Overzicht | null>(null);
  const [fout, setFout] = useState<string | null>(null);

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
    return fout ? (
      <div className="melding">Kon de academies niet laden ({fout}).</div>
    ) : (
      <p className="stil">Laden…</p>
    );

  return (
    <>
      <div className="kop">
        <h1>Academies</h1>
        <p>
          Trainingsdag, tijd en locatie per academie, en de prijs en afdracht per training. Een nieuw
          tarief gaat in op zijn ingangsdatum; eerdere tarieven blijven bewaard.
        </p>
      </div>
      {fout && <div className="melding">{fout}</div>}
      {data.academies.map((a) => (
        <AcademieKaart key={a.code} academie={a} wijzigen={data.rechten.wijzigen} vandaag={data.vandaag} actie={actie} />
      ))}
    </>
  );
}

function AcademieKaart({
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
  const [dag, setDag] = useState(a.trainingsdag ? String(a.trainingsdag) : "");
  const [tijd, setTijd] = useState(a.trainingstijd ?? "");
  const [locatie, setLocatie] = useState(a.locatie ?? "");
  const [actief, setActief] = useState(a.actief);
  const gewijzigd =
    dag !== (a.trainingsdag ? String(a.trainingsdag) : "") ||
    tijd !== (a.trainingstijd ?? "") ||
    locatie !== (a.locatie ?? "") ||
    actief !== a.actief;

  const opslaan = (e: FormEvent) => {
    e.preventDefault();
    actie(`/api/academies/${a.code}`, "PUT", {
      trainingsdag: dag ? Number(dag) : null,
      trainingstijd: tijd || null,
      locatie: locatie || null,
      actief,
    });
  };

  const nu = a.tarieven.filter((t) => t.geldt_nu);
  return (
    <section className="project">
      <div className="project-kop">
        <h2>
          <span className="stil">{a.code}</span> {a.naam}
          <span className={`badge ${a.actief ? "goed" : ""}`} style={{ margin: "0 0 0 8px" }}>
            {a.actief ? "actief" : "niet actief"}
          </span>
        </h2>
        <span className="stil">
          {a.trainingsdag ? DAGEN[a.trainingsdag - 1] : "geen trainingsdag"}
          {a.trainingstijd ? ` ${a.trainingstijd}` : ""}
          {a.locatie ? ` · ${a.locatie}` : ""}
        </span>
      </div>

      {wijzigen && (
        <form className="formulier" onSubmit={opslaan}>
          <select className="keuze" value={dag} onChange={(e) => setDag(e.target.value)} aria-label="Trainingsdag">
            <option value="">Geen trainingsdag</option>
            {DAGEN.map((d, i) => (
              <option key={d} value={i + 1}>
                {d}
              </option>
            ))}
          </select>
          <input className="kort" type="time" value={tijd} onChange={(e) => setTijd(e.target.value)} aria-label="Tijd" />
          <input
            placeholder="Locatie"
            value={locatie}
            maxLength={200}
            onChange={(e) => setLocatie(e.target.value)}
            aria-label="Locatie"
          />
          <label className="keuze">
            <input type="checkbox" checked={actief} onChange={(e) => setActief(e.target.checked)} /> actief
          </label>
          <button className="knop goed" disabled={!gewijzigd}>
            Opslaan
          </button>
        </form>
      )}

      <h3 className="sub">Tarieven per training</h3>
      <div className="cijfers">
        {nu.length ? (
          nu.map((t) => (
            <span key={t.id}>
              Vandaag {t.soort}, {VORMEN[t.vorm].toLowerCase()}: <b>{euro(t.bedrag_cent)}</b> (afdracht{" "}
              {euro(t.afdracht_cent)})
            </span>
          ))
        ) : (
          <span>Er geldt vandaag nog geen tarief.</span>
        )}
      </div>
      <div className="tabel-houder">
        <table className="tabel">
          <thead>
            <tr>
              <th>Soort</th>
              <th>Vorm</th>
              <th className="getal">Prijs per training</th>
              <th className="getal">Afdracht per training</th>
              <th>Ingangsdatum</th>
              <th></th>
              {wijzigen && <th></th>}
            </tr>
          </thead>
          <tbody>
            {a.tarieven.map((t) => (
              <tr key={t.id}>
                <td className="sterk">{t.soort}</td>
                <td>{VORMEN[t.vorm]}</td>
                <td className="getal">{euro(t.bedrag_cent)}</td>
                <td className="getal">{euro(t.afdracht_cent)}</td>
                <td>{datum(t.geldig_vanaf)}</td>
                <td>
                  {t.geldt_nu ? (
                    <span className="badge goed">geldt nu</span>
                  ) : t.ingegaan ? (
                    <span className="badge">vervallen</span>
                  ) : (
                    <span className="badge wacht">gepland</span>
                  )}
                </td>
                {wijzigen && (
                  <td>
                    {!t.ingegaan && (
                      <div className="knoppen">
                        <button
                          className="knop klein-knop"
                          onClick={() => actie(`/api/academies/${a.code}/tarieven/${t.id}`, "DELETE")}
                        >
                          Verwijderen
                        </button>
                      </div>
                    )}
                  </td>
                )}
              </tr>
            ))}
            {!a.tarieven.length && (
              <tr>
                <td colSpan={wijzigen ? 7 : 6} className="stil">
                  Nog geen tarieven.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
      {wijzigen && <NieuwTarief code={a.code} vandaag={vandaag} actie={actie} />}
    </section>
  );
}

function NieuwTarief({ code, vandaag, actie }: { code: string; vandaag: string; actie: Actie }) {
  const [soort, setSoort] = useState<Tarief["soort"]>("speler");
  const [vorm, setVorm] = useState<Tarief["vorm"]>("maand");
  const [bedrag, setBedrag] = useState("");
  const [afdracht, setAfdracht] = useState("");
  // Standaard morgen: een tarief dat vandaag ingaat is meteen definitief (niet meer te verwijderen).
  const [vanaf, setVanaf] = useState(() => morgen(vandaag));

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
    }
  };

  return (
    <form className="formulier" onSubmit={toevoegen}>
      <select className="keuze" value={soort} onChange={(e) => setSoort(e.target.value as Tarief["soort"])} aria-label="Soort">
        <option value="speler">speler</option>
        <option value="keeper">keeper</option>
      </select>
      <select className="keuze" value={vorm} onChange={(e) => setVorm(e.target.value as Tarief["vorm"])} aria-label="Vorm">
        {Object.entries(VORMEN).map(([waarde, naam]) => (
          <option key={waarde} value={waarde}>
            {naam}
          </option>
        ))}
      </select>
      <input
        className="kort"
        placeholder="Prijs, bijv. 12,75"
        inputMode="decimal"
        required
        value={bedrag}
        onChange={(e) => setBedrag(e.target.value)}
        aria-label="Prijs per training in euro"
      />
      <input
        className="kort"
        placeholder="Afdracht, bijv. 1,50"
        inputMode="decimal"
        required
        value={afdracht}
        onChange={(e) => setAfdracht(e.target.value)}
        aria-label="Afdracht per training in euro"
      />
      <input className="kort" type="date" required value={vanaf} onChange={(e) => setVanaf(e.target.value)} aria-label="Ingangsdatum" />
      <button className="knop goed">Tarief toevoegen</button>
    </form>
  );
}
