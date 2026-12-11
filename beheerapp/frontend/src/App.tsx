import { useEffect, useState } from "react";
import AbonnementenScherm from "./AbonnementenScherm";
import AcademiesScherm from "./AcademiesScherm";
import DashboardScherm from "./DashboardScherm";
import FinancieelScherm from "./FinancieelScherm";
import IxlyScherm from "./IxlyScherm";
import PauzesScherm from "./PauzesScherm";
import ProjectScherm from "./ProjectScherm";
import TeamindelingScherm from "./TeamindelingScherm";
import { TESTMODUS, zetTestmodus } from "./testmodus";

type Ik = { email: string; naam: string; rol: string; voorproef: boolean };
type Scherm =
  | "start"
  | "dashboard"
  | "financieel"
  | "ixly"
  | "project"
  | "academies"
  | "pauzes"
  | "teamindeling"
  | "abonnementen";

function schermUitAdres(): Scherm {
  // #abonnementen/12 opent abonnement 12 in het scherm Abonnementen (links vanaf het dashboard).
  const hash = window.location.hash.slice(1).split("/")[0];
  return hash === "dashboard" ||
    hash === "financieel" ||
    hash === "ixly" ||
    hash === "project" ||
    hash === "academies" ||
    hash === "pauzes" ||
    hash === "teamindeling" ||
    hash === "abonnementen"
    ? hash
    : "start";
}
type Health = { status: string; database: "ok" | "fout" };

// De onderdelen uit de mock-up; ze komen er in latere tickets bij.
const MENU: { naam: string; scherm?: Scherm; later?: string }[] = [
  { naam: "Start", scherm: "start" },
  // Tegels, abonnementen per maand en Aandacht nodig (GRO-119); voor iedereen met een rol.
  { naam: "Dashboard", scherm: "dashboard" },
  // Abonnementen en deelnemers uit WooCommerce (GRO-120); iedereen ziet, beheerder pauzeert.
  { naam: "Abonnementen", scherm: "abonnementen" },
  // De lessen per academie (GRO-122) staan in het scherm Academies.
  // Ontvangen, verrekend en afdracht per academie per maand, met export (GRO-123); voor iedereen met een rol.
  { naam: "Financieel", scherm: "financieel" },
  // Trainingsdag, locatie en tarieven per academie (GRO-129); iedereen ziet, beheerder wijzigt.
  { naam: "Academies", scherm: "academies" },
  // Pauzeaanvragen van ouders (GRO-112).
  { naam: "Pauzes", scherm: "pauzes" },
  // Teamindeling voor de eerstvolgende training (GRO-114); iedereen ziet, beheerder wijzigt.
  { naam: "Teamindeling", scherm: "teamindeling" },
  // Voortgang, uren en facturen van het werk voor Grovia (GRO-130); voor iedereen met een rol.
  { naam: "Project", scherm: "project" },
];

async function haal<T>(pad: string): Promise<{ status: number; data?: T }> {
  const antwoord = await fetch(pad, { credentials: "same-origin" });
  return {
    status: antwoord.status,
    data: antwoord.ok ? ((await antwoord.json()) as T) : undefined,
  };
}

export default function App() {
  const [ik, setIk] = useState<Ik | null>(null);
  const [ikStatus, setIkStatus] = useState<number | null>(null);
  const [health, setHealth] = useState<Health | null>(null);
  const [scherm, setScherm] = useState<Scherm>(schermUitAdres);

  useEffect(() => {
    const opWissel = () => setScherm(schermUitAdres());
    window.addEventListener("hashchange", opWissel);
    return () => window.removeEventListener("hashchange", opWissel);
  }, []);

  // Onderdelen in voorproef staan alleen in het menu voor wie ze mag zien (GRO-128).
  const menu = ik?.voorproef
    ? [
        ...MENU.slice(0, 1),
        { naam: "Ixly", scherm: "ixly" as Scherm, voorproef: true },
        ...MENU.slice(1),
      ]
    : MENU;
  const toonScherm: Scherm =
    scherm === "ixly" && ik?.voorproef
      ? "ixly"
      : (scherm === "dashboard" ||
          scherm === "financieel" ||
          scherm === "project" ||
          scherm === "academies" ||
          scherm === "pauzes" ||
          scherm === "teamindeling" ||
          scherm === "abonnementen") &&
        ik
        ? scherm
        : "start";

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
        {menu.map((item) =>
          item.scherm ? (
            <a
              key={item.naam}
              href={item.scherm === "start" ? "#" : `#${item.scherm}`}
              className={`menu-item ${toonScherm === item.scherm ? "aan" : ""}`}
            >
              {item.naam}
              {"voorproef" in item && <small>voorproef</small>}
            </a>
          ) : (
            <div key={item.naam} className="menu-item later">
              {item.naam}
              {item.later && <small>{item.later}</small>}
            </div>
          ),
        )}
        {ik && (
          // GRO-144: alleen de gegevens van test.grovia.nl tonen, in plaats van alleen de echte.
          <label className="testschakelaar">
            <input
              type="checkbox"
              checked={TESTMODUS}
              onChange={(e) => zetTestmodus(e.target.checked)}
            />
            Toon testgegevens
          </label>
        )}
        <div className="voet">
          {ik ? <>Ingelogd als {ik.naam} · </> : null}
          <a href="/.auth/logout">Uitloggen</a>
        </div>
      </aside>

      <main className="werk">
        {TESTMODUS && (
          <div className="testbalk">
            Je ziet alleen testgegevens van test.grovia.nl. Deze tellen niet mee
            in de echte cijfers.{" "}
            <button type="button" onClick={() => zetTestmodus(false)}>
              Terug naar echte gegevens
            </button>
          </div>
        )}
        {toonScherm === "dashboard" ? (
          <DashboardScherm />
        ) : toonScherm === "financieel" ? (
          <FinancieelScherm />
        ) : toonScherm === "ixly" ? (
          <IxlyScherm />
        ) : toonScherm === "project" ? (
          <ProjectScherm />
        ) : toonScherm === "academies" ? (
          <AcademiesScherm />
        ) : toonScherm === "pauzes" ? (
          <PauzesScherm />
        ) : toonScherm === "abonnementen" ? (
          <AbonnementenScherm />
        ) : toonScherm === "teamindeling" ? (
          <TeamindelingScherm beheerder={ik?.rol === "beheerder"} />
        ) : (
          <>
            <div className="kop">
              <h1>Welkom{ik ? `, ${ik.naam}` : ""}</h1>
              <p>
                De basis van de beheerapp staat. De onderdelen links komen er
                stap voor stap bij.
              </p>
            </div>

            {ikStatus === 403 && (
              <div className="melding">
                Je bent ingelogd, maar hebt nog geen toegang. Vraag Max om je
                een rol te geven.
              </div>
            )}
            {ikStatus === 401 && (
              <div className="melding">Je bent niet ingelogd.</div>
            )}

            <div className="kaarten">
              <div className="kaart">
                <div className="label">Ingelogd als</div>
                <div className="waarde">{ik ? ik.email : "—"}</div>
                {ik && <span className="badge">{ik.rol}</span>}
              </div>
              <div className="kaart">
                <div className="label">Database</div>
                <div className="waarde">
                  {health
                    ? health.database === "ok"
                      ? "Bereikbaar"
                      : "Niet bereikbaar"
                    : "…"}
                </div>
                {health && (
                  <span
                    className={`badge ${health.database === "ok" ? "goed" : "fout"}`}
                  >
                    {health.database}
                  </span>
                )}
              </div>
            </div>
          </>
        )}
      </main>
    </div>
  );
}
