"""Beheercommando's voor de commandoregel.

    python -m app.beheer gebruiker-toevoegen max@voorbeeld.nl "Max" beheerder
    python -m app.beheer gebruiker-uitzetten berry@voorbeeld.nl

Gebruikt dezelfde database-instellingen als de app (GROVIA_*).
"""
import argparse
import sys

from sqlalchemy import Engine, select
from sqlalchemy.orm import Session

from .database import maak_engine
from .instellingen import haal_instellingen
from .modellen import ROLLEN, Gebruiker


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


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(prog="python -m app.beheer")
    sub = parser.add_subparsers(dest="commando", required=True)
    toevoegen = sub.add_parser("gebruiker-toevoegen")
    toevoegen.add_argument("email")
    toevoegen.add_argument("naam")
    toevoegen.add_argument("rol", choices=ROLLEN)
    uitzetten = sub.add_parser("gebruiker-uitzetten")
    uitzetten.add_argument("email")
    args = parser.parse_args(argv)

    engine = maak_engine(haal_instellingen())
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
