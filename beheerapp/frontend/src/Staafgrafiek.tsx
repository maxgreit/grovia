import { useState } from "react";

// Staafgrafiek met één reeks (dashboard GRO-119, financieel GRO-123): hover toont de waarde,
// "Toon als tabel" geeft dezelfde cijfers als tabel. Optioneel is een staaf te kiezen.

export type Staaf = {
  sleutel: string;
  label: string; // onder de staaf, kort
  titel: string; // in de tooltip en de tabel
  waarde: number;
  regels?: string[]; // extra regels in de tooltip
};

// Een ronde stap (1, 2, 5, 10, 20, ...) voor ongeveer drie hulplijnen.
function rondeStap(max: number): number {
  const ruw = Math.max(1, max / 3);
  const macht = Math.pow(10, Math.floor(Math.log10(ruw)));
  return ([1, 2, 5, 10].find((f) => f * macht >= ruw) ?? 10) * macht;
}

export default function Staafgrafiek({
  reeks,
  naam,
  toon = (v) => String(v),
  asLabel = toon,
  gekozen,
  kies,
  kolommen,
  breedte: B = 560,
}: {
  reeks: Staaf[];
  naam: string;
  toon?: (v: number) => string;
  asLabel?: (v: number) => string;
  gekozen?: string;
  kies?: (sleutel: string) => void;
  kolommen?: { kop: string; waarde: (s: Staaf) => string }[];
  breedte?: number; // breedte van het tekenvlak; smaller = grotere letters in een smalle kolom
}) {
  const [hover, setHover] = useState<number | null>(null);
  const [tabel, setTabel] = useState(false);
  const max = Math.max(1, ...reeks.map((m) => m.waarde));
  const stap = rondeStap(max);
  const top = stap * Math.ceil(max / stap);
  const H = 200, links = 48, onder = 22, boven = 8;
  const kolom = (B - links) / reeks.length;
  const y = (v: number) => boven + (H - boven - onder) * (1 - v / top);
  if (tabel)
    return (
      <>
        <table className="tabel dash-tabel">
          <thead>
            <tr>
              <th>Maand</th>
              <th className="getal">{naam}</th>
              {kolommen?.map((k) => (
                <th key={k.kop} className="getal">
                  {k.kop}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {reeks.map((m) => (
              <tr key={m.sleutel}>
                <td>{m.titel}</td>
                <td className="getal">{toon(m.waarde)}</td>
                {kolommen?.map((k) => (
                  <td key={k.kop} className="getal">
                    {k.waarde(m)}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
        <button className="knop dash-wissel" onClick={() => setTabel(false)}>
          Toon grafiek
        </button>
      </>
    );
  const h = hover !== null ? reeks[hover] : null;
  return (
    <div className="dash-grafiek">
      <svg viewBox={`0 0 ${B} ${H}`} role="img" aria-label={naam}>
        {Array.from({ length: Math.round(top / stap) + 1 }, (_, i) => i * stap).map((v) => (
          <g key={v}>
            <line x1={links} x2={B} y1={y(v)} y2={y(v)} className="dash-lijn" />
            <text x={links - 6} y={y(v) + 4} textAnchor="end" className="dash-as">
              {asLabel(v)}
            </text>
          </g>
        ))}
        {reeks.map((m, i) => {
          const x = links + i * kolom + kolom * 0.2;
          const w = kolom * 0.6;
          const hoog = Math.max(0, H - onder - y(m.waarde));
          const r = Math.min(4, w / 2, hoog);
          const aan = hover === i || gekozen === m.sleutel;
          return (
            <g
              key={m.sleutel}
              onMouseEnter={() => setHover(i)}
              onMouseLeave={() => setHover(null)}
              onClick={kies ? () => kies(m.sleutel) : undefined}
              style={kies ? { cursor: "pointer" } : undefined}
            >
              <rect x={links + i * kolom} y={boven} width={kolom} height={H - boven} fill="transparent" />
              {hoog > 0 && (
                <path
                  className={`dash-staaf ${aan ? "aan" : ""}`}
                  d={`M${x},${H - onder} V${y(m.waarde) + r} q0,-${r} ${r},-${r} H${x + w - r} q${r},0 ${r},${r} V${H - onder} Z`}
                />
              )}
              <text
                x={links + i * kolom + kolom / 2}
                y={H - 6}
                textAnchor="middle"
                className={`dash-as ${gekozen === m.sleutel ? "dash-as-aan" : ""}`}
              >
                {m.label}
              </text>
            </g>
          );
        })}
      </svg>
      {h && hover !== null && (
        <div
          className="dash-tip"
          style={{ left: `${((links + (hover + 0.5) * kolom) / B) * 100}%`, top: `${(y(h.waarde) / H) * 100}%` }}
        >
          <b>{h.titel}</b>
          <span>{toon(h.waarde)}</span>
          {h.regels?.map((r) => <span key={r}>{r}</span>)}
        </div>
      )}
      <button className="knop dash-wissel" onClick={() => setTabel(true)}>
        Toon als tabel
      </button>
    </div>
  );
}
