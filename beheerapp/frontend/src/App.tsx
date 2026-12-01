import { useEffect, useState } from "react";

type Ik = { email: string; naam: string; rol: string };
type Health = { status: string; database: "ok" | "fout" };

// De onderdelen uit de mock-up; ze komen er in latere tickets bij.
const MENU = [
  { naam: "Start", aan: true },
  { naam: "Dashboard", later: "GRO-119" },
  { naam: "Abonnementen", later: "GRO-120" },
  { naam: "Trainingen", later: "GRO-121" },
  { naam: "Financieel", later: "GRO-122" },
];

async function haal<T>(pad: string): Promise<{ status: number; data?: T }> {
  const antwoord = await fetch(pad, { credentials: "same-origin" });
  return { status: antwoord.status, data: antwoord.ok ? ((await antwoord.json()) as T) : undefined };
}

export default function App() {
  const [ik, setIk] = useState<Ik | null>(null);
  const [ikStatus, setIkStatus] = useState<number | null>(null);
  const [health, setHealth] = useState<Health | null>(null);

  useEffect(() => {
    haal<Ik>("/api/ik").then(({ status, data }) => {
      setIkStatus(status);
      if (data) setIk(data);
    });
    haal<Health>("/api/health").then(({ data }) => setHealth(data ?? null));
  }, []);

  return (
    <div className="app">
      <aside className="zij">
        <div className="merk">
          <img src="/logogroviawit-600x445.webp" alt="Grovia" />
          <span>
            Beheer<small>intern.grovia.nl</small>
          </span>
        </div>
        {MENU.map((item) => (
          <div key={item.naam} className={`menu-item ${item.aan ? "aan" : "later"}`}>
            {item.naam}
            {item.later && <small>{item.later}</small>}
          </div>
        ))}
        <div className="voet">
          {ik ? <>Ingelogd als {ik.naam} · </> : null}
          <a href="/.auth/logout">Uitloggen</a>
        </div>
      </aside>

      <main className="werk">
        <div className="kop">
          <h1>Welkom{ik ? `, ${ik.naam}` : ""}</h1>
          <p>De basis van de beheerapp staat. De onderdelen links komen er stap voor stap bij.</p>
        </div>

        {ikStatus === 403 && (
          <div className="melding">Je bent ingelogd, maar hebt nog geen toegang. Vraag Max om je een rol te geven.</div>
        )}
        {ikStatus === 401 && <div className="melding">Je bent niet ingelogd.</div>}

        <div className="kaarten">
          <div className="kaart">
            <div className="label">Ingelogd als</div>
            <div className="waarde">{ik ? ik.email : "—"}</div>
            {ik && <span className="badge">{ik.rol}</span>}
          </div>
          <div className="kaart">
            <div className="label">Database</div>
            <div className="waarde">{health ? (health.database === "ok" ? "Bereikbaar" : "Niet bereikbaar") : "…"}</div>
            {health && (
              <span className={`badge ${health.database === "ok" ? "goed" : "fout"}`}>{health.database}</span>
            )}
          </div>
        </div>
      </main>
    </div>
  );
}
