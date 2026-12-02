"""Beheercommando's voor de commandoregel.

    python -m app.beheer gebruiker-toevoegen max@voorbeeld.nl "Max" beheerder
    python -m app.beheer gebruiker-uitzetten berry@voorbeeld.nl
    python -m app.beheer startdata 2627

Gebruikt dezelfde database-instellingen als de app (GROVIA_*).
"""
import argparse
import re
import sys
from datetime import date

from sqlalchemy import Engine, select
from sqlalchemy.orm import Session

from .database import maak_engine
from .instellingen import haal_instellingen
from .modellen import ROLLEN, Academie, Gebruiker, Periode

# De academies van nu (codes zoals in de Sheet en de Functions). Trainingsdag, tijd en
# locatie vult Grovia zelf in de app in; die staan hier bewust niet.
ACADEMIES = {
    "KA": "Kolping Academie",
    "SU": "Schagen United Academie",
    "SVW": "SVW'27 Academie",
    "MM": "MiniMove",
}
# Zomerstop: in deze maanden geen incasso (aan te passen per seizoen in de app, GRO-122).
ZOMERMAANDEN = (7, 8)


def zet_gebruiker(engine: Engine, email: str, naam: str, rol: str) -> str:
    """Voegt een gebruiker toe, of werkt naam en rol bij en zet hem actief.

    Geeft 'toegevoegd' of 'bijgewerkt'.
    """
    if rol not in ROLLEN:
        raise ValueError(f"onbekende rol {rol!r}; kies uit {', '.join(ROLLEN)}")
    email = email.strip().lower()
    with Session(engine) as sessie:
        gebruiker = sessie.scalar(select(Gebruiker).where(Gebruiker.email == email))
        if gebruiker is None:
            sessie.add(Gebruiker(email=email, naam=naam, rol=rol, actief=True))
            uitkomst = "toegevoegd"
        else:
            gebruiker.naam, gebruiker.rol, gebruiker.actief = naam, rol, True
            uitkomst = "bijgewerkt"
        sessie.commit()
    return uitkomst


def zet_uit(engine: Engine, email: str) -> bool:
    with Session(engine) as sessie:
        gebruiker = sessie.scalar(select(Gebruiker).where(Gebruiker.email == email.strip().lower()))
        if gebruiker is None:
            return False
        gebruiker.actief = False
        sessie.commit()
    return True


def zet_startdata(engine: Engine, seizoen: str) -> dict:
    """Academies en de twaalf maanden van een seizoen ('2627' = augustus 2026 t/m juli 2027).

    Idempotent: wat er al staat, blijft ongewijzigd. Geeft het aantal nieuwe rijen.
    """
    if not re.fullmatch(r"\d{4}", seizoen) or int(seizoen[2:]) != (int(seizoen[:2]) + 1) % 100:
        raise ValueError(f"seizoen {seizoen!r} is geen vorm als '2627'")
    beginjaar = 2000 + int(seizoen[:2])
    maanden = [date(beginjaar + (m < 8), m, 1) for m in (*range(8, 13), *range(1, 8))]

    nieuw = {"academies": 0, "maanden": 0}
    with Session(engine) as sessie:
        for code, naam in ACADEMIES.items():
            if sessie.get(Academie, code) is None:
                sessie.add(Academie(code=code, naam=naam, actief=True))
                nieuw["academies"] += 1
        bestaand = set(sessie.scalars(select(Periode.maand).where(Periode.maand.in_(maanden))))
        for maand in maanden:
            if maand not in bestaand:
                sessie.add(Periode(seizoen=seizoen, maand=maand, factureren=maand.month not in ZOMERMAANDEN))
                nieuw["maanden"] += 1
        sessie.commit()
    return nieuw


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(prog="python -m app.beheer")
    sub = parser.add_subparsers(dest="commando", required=True)
    toevoegen = sub.add_parser("gebruiker-toevoegen")
    toevoegen.add_argument("email")
    toevoegen.add_argument("naam")
    toevoegen.add_argument("rol", choices=ROLLEN)
    uitzetten = sub.add_parser("gebruiker-uitzetten")
    uitzetten.add_argument("email")
    startdata = sub.add_parser("startdata", help="academies en de maanden van een seizoen")
    startdata.add_argument("seizoen", help="bijv. 2627")
    args = parser.parse_args(argv)

    engine = maak_engine(haal_instellingen())
    if args.commando == "startdata":
        uitkomst = zet_startdata(engine, args.seizoen)
        a, m = uitkomst["academies"], uitkomst["maanden"]
        print(f"seizoen {args.seizoen}: {a} academies, {m} maanden nieuw")
        return 0
    if args.commando == "gebruiker-toevoegen":
        print(f"{args.email}: {zet_gebruiker(engine, args.email, args.naam, args.rol)}")
        return 0
    if zet_uit(engine, args.email):
        print(f"{args.email}: uitgezet")
        return 0
    print(f"{args.email}: niet gevonden", file=sys.stderr)
    return 1


if __name__ == "__main__":
    sys.exit(main())
