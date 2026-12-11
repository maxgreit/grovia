"""Beheercommando's voor de commandoregel.

    python -m app.beheer gebruiker-toevoegen max@voorbeeld.nl "Max" beheerder
    python -m app.beheer gebruiker-uitzetten berry@voorbeeld.nl
    python -m app.beheer startdata 2627
    python -m app.beheer projectdata
    python -m app.beheer verwijder-testdata        # toont alleen de aantallen
    python -m app.beheer verwijder-testdata --ja   # verwijdert ze

Gebruikt dezelfde database-instellingen als de app (GROVIA_*).
"""
import argparse
import re
import sys
from datetime import date

from sqlalchemy import Engine, delete, func, select, true
from sqlalchemy.orm import Session

from .database import maak_engine
from .instellingen import haal_instellingen
from .modellen import (
    ROLLEN,
    Abonnement,
    AbonnementGebeurtenis,
    Academie,
    Betaling,
    Gebruiker,
    IndelingGroep,
    Inschrijving,
    Kind,
    Ouder,
    Pauze,
    Periode,
    Project,
    ProjectOnderdeel,
)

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
        sessie.flush()
        # Lessen voor de nieuwe maanden (GRO-122), voor academies met een trainingsdag.
        from .academies import vandaag
        from .lessen import werk_lessen_bij

        for academie in sessie.scalars(select(Academie)):
            werk_lessen_bij(sessie, academie, vandaag())
        sessie.commit()
    return nieuw


# Afspraak met Grovia (HANDOFF, 19 november; ADR-023): werkelijke uren tegen € 70 per uur
# met een maximum per project. Scope uit het voorstel (deck), 1.1–1.15 en 2.1–2.8.
PROJECTEN = {
    1: ("Abonnementen verkopen", 36, [
        "Abonnementen voor spelers en keepers bij SVW, Kolping en Schagen, met een betaling per vier weken.",
        "De eerste betaling gaat via iDEAL. Daarmee geeft de ouder toestemming voor de incasso via Mollie.",
        "Elk kind een eigen abonnement en incasso, ook bij twee kinderen in één bestelling.",
        "Een minimale looptijd. Daarna per periode opzegbaar.",
        "Mislukt een incasso, dan krijgt de ouder bericht en zien jullie het in WooCommerce.",
        "Voor een abonnement is een account verplicht. Voor andere producten verandert er niets.",
        "Per kind één profiel: naam, geboortedatum, vereniging en team. Bij het afsluiten kiest de ouder "
        "het kind uit die profielen.",
        "Een ouder ziet en wijzigt alleen de eigen kinderen.",
        "Een overzicht met per kind het abonnement, de status en de volgende incasso. "
        "Op telefoon en computer.",
        "Een pagina per kind met het profiel, het abonnement en de betalingen.",
        "Pauzeren met een reden en een einddatum. Daarna start het abonnement vanzelf weer, zonder incasso "
        "tijdens de pauze.",
        "Opzeggen door de ouder zelf, met de laatste datum duidelijk in beeld.",
        "Een nieuw abonnement start de groepsapp en, waar dat geldt, Ixly en de Action Type-test.",
        "Een verlenging start die niet opnieuw. Wie dit seizoen al een testuitnodiging kreeg, "
        "krijgt geen tweede.",
        "Abonnees komen in de deelnemerslijst en, bij Kolping en Schagen, in de teamindeling "
        "van de lopende cyclus.",
    ]),
    2: ("De beheerapp", 39, [
        "Een database op Azure met een vast profiel per kind, en de abonnementen, lessen en betalingen.",
        "Een koppeling met WooCommerce: wijzigingen staan er meteen in, met elke nacht een controle.",
        "Inloggen met tweestapsverificatie en rollen. Alleen beheerders komen erin.",
        "Een dashboard met wat aandacht nodig heeft, zoals mislukte incasso's en pauzes die aflopen.",
        "Abonnementen en deelnemers: zoeken, filteren en per abonnement de geschiedenis. Pauzeren en "
        "hervatten kan ook vanuit beheer.",
        "Lessen per academie. Valt een les uit, dan komt de korting één keer op de volgende incasso. "
        "Zonder volgende incasso komt een abonnement op een lijst.",
        "Een zomerstop of vakantie per academie: de betaaldatum van alle lopende abonnementen schuift op.",
        "Financieel: ontvangen, verrekend en afdracht per academie en per periode, met een export.",
    ]),
}
UURTARIEF_CENT = 7000
# Werk dat al gedaan is voor een later project; verborgen voor Grovia tot dat project er is.
VERBORGEN_PROJECTEN = {3: "Overgang Sheet naar Beheer App"}


def zet_projectdata(engine: Engine) -> dict:
    """Beide projecten met maximum en uurtarief, en hun scope-onderdelen. Idempotent."""
    nieuw = {"projecten": 0, "onderdelen": 0}
    with Session(engine) as sessie:
        for nummer, (naam, maximum_uren, onderdelen) in PROJECTEN.items():
            project = sessie.scalar(select(Project).where(Project.nummer == nummer))
            if project is None:
                project = Project(nummer=nummer, naam=naam, basis_minuten=maximum_uren * 60,
                                  uurtarief_cent=UURTARIEF_CENT)
                sessie.add(project)
                sessie.flush()
                nieuw["projecten"] += 1
            bestaand = set(sessie.scalars(
                select(ProjectOnderdeel.code).where(ProjectOnderdeel.project_id == project.id)
            ))
            for volgorde, omschrijving in enumerate(onderdelen, start=1):
                code = f"{nummer}.{volgorde}"
                if code not in bestaand:
                    sessie.add(ProjectOnderdeel(project_id=project.id, code=code, volgorde=volgorde,
                                                omschrijving=omschrijving, status="open"))
                    nieuw["onderdelen"] += 1
        for nummer, naam in VERBORGEN_PROJECTEN.items():
            if sessie.scalar(select(Project).where(Project.nummer == nummer)) is None:
                sessie.add(Project(nummer=nummer, naam=naam, basis_minuten=0,
                                   uurtarief_cent=UURTARIEF_CENT, zichtbaar=False))
                nieuw["projecten"] += 1
        sessie.commit()
    return nieuw


def _testrijen() -> list[tuple[str, object, object]]:
    """(tabel, model, voorwaarde) in de volgorde waarin ze weg kunnen (eerst wat ernaar verwijst)."""
    test_abonnementen = select(Abonnement.id).where(Abonnement.test == true())
    test_kinderen = select(Kind.id).where(Kind.test == true())
    return [
        ("abonnement_gebeurtenis", AbonnementGebeurtenis,
         AbonnementGebeurtenis.abonnement_id.in_(test_abonnementen)),
        ("betaling", Betaling, Betaling.test == true()),
        ("pauze", Pauze, Pauze.test == true()),
        ("inschrijving", Inschrijving, Inschrijving.test == true()),
        ("abonnement", Abonnement, Abonnement.test == true()),
        ("indeling_groep", IndelingGroep, IndelingGroep.kind_id.in_(test_kinderen)),
        ("kind", Kind, Kind.test == true()),
        ("ouder", Ouder, Ouder.test == true()),
    ]


def verwijder_testdata(engine: Engine, uitvoeren: bool) -> dict[str, int]:
    """Telt de gegevens van test.grovia.nl (GRO-144) en verwijdert ze als `uitvoeren`.

    Alleen rijen met de testvlag, en wat daar direct aan vastzit (gebeurtenissen van testabonnementen,
    handmatige groepen van testkinderen). Eén transactie: lukt één stap niet, dan blijft alles staan.
    """
    with Session(engine) as sessie:
        aantallen = {
            naam: sessie.scalar(select(func.count()).select_from(model).where(voorwaarde)) or 0
            for naam, model, voorwaarde in _testrijen()
        }
        if uitvoeren:
            for _naam, model, voorwaarde in _testrijen():
                sessie.execute(delete(model).where(voorwaarde).execution_options(synchronize_session=False))
            sessie.commit()
    return aantallen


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
    sub.add_parser("projectdata", help="projecten 1 en 2 met hun scope-onderdelen")
    testdata = sub.add_parser("verwijder-testdata", help="gegevens van test.grovia.nl tellen en verwijderen")
    testdata.add_argument("--ja", action="store_true", help="echt verwijderen (zonder: alleen tellen)")
    args = parser.parse_args(argv)

    engine = maak_engine(haal_instellingen())
    if args.commando == "verwijder-testdata":
        aantallen = verwijder_testdata(engine, uitvoeren=args.ja)
        for naam, aantal in aantallen.items():
            print(f"{naam}: {aantal}")
        if args.ja:
            print(f"verwijderd: {sum(aantallen.values())} rijen")
        else:
            print("niets verwijderd; draai opnieuw met --ja om deze rijen te verwijderen")
        return 0
    if args.commando == "projectdata":
        uitkomst = zet_projectdata(engine)
        print(f"projecten: {uitkomst['projecten']} nieuw, onderdelen: {uitkomst['onderdelen']} nieuw")
        return 0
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
