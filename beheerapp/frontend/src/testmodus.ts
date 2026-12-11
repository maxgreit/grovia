// Testgegevens (GRO-144): wat van test.grovia.nl komt, staat in de beheerapp met een testvlag. Standaard
// tonen de schermen alleen echte gegevens; met de schakelaar in het menu alleen testgegevens, nooit door
// elkaar. De keuze geldt per browser.
const SLEUTEL = "grovia-testgegevens";

export const TESTMODUS = window.localStorage.getItem(SLEUTEL) === "1";

/** Voegt test=true toe aan een API-pad als de schakelaar aan staat. */
export function metTest(pad: string): string {
  if (!TESTMODUS) return pad;
  return `${pad}${pad.includes("?") ? "&" : "?"}test=true`;
}

export function zetTestmodus(aan: boolean): void {
  if (aan) window.localStorage.setItem(SLEUTEL, "1");
  else window.localStorage.removeItem(SLEUTEL);
  window.location.reload(); // alle schermen opnieuw laden met de nieuwe keuze
}
