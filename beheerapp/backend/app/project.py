"""
Projectpagina (GRO-130): voortgang van project 1 en 2, uren, meerwerk en facturen.

Afspraak met Grovia (HANDOFF, 19 november): werkelijke uren tegen een uurtarief, met een
maximum per project; uren boven het maximum zijn voor Max. Geaccordeerd meerwerk verhoogt
het maximum. Facturen zijn € 750 per maand over beide projecten samen.

Rechten:
- iedereen met een rol ziet alles;
- alleen adressen in GROVIA_PROJECTBEHEER boeken uren, wijzigen onderdelen en uurtarief,
  maken meerwerk aan en registreren facturen;
- Grovia (rol beheerder, niet in projectbeheer) accordeert meerwerk en de uren daarop.
  Zo keurt niemand zijn eigen meerwerk goed.
"""
from datetime import UTC, date, datetime
from decimal import Decimal, InvalidOperation
from typing import Annotated, Any, Literal

from fastapi import APIRouter, Depends, HTTPException, Request, status
from pydantic import AfterValidator, BaseModel, BeforeValidator, Field, StringConstraints
from sqlalchemy import select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from .beveiliging import huidige_gebruiker, vereis_interne_sleutel
from .modellen import Factuur, Gebruiker, Meerwerk, Project, ProjectOnderdeel, Urenregel

# --- invoer ------------------------------------------------------------------------


def _euro_naar_cent(waarde: Any) -> Any:
    """'750', '350,00', '1.085,50' of 75.5 -> centen. Negatief of onleesbaar: fout."""
    if isinstance(waarde, bool):
        raise ValueError("geen bedrag")
    if isinstance(waarde, str):
        tekst = waarde.strip().replace("€", "").replace(" ", "")
        if "," in tekst:
            tekst = tekst.replace(".", "").replace(",", ".")
        waarde = tekst
    try:
        bedrag = Decimal(str(waarde))
    except InvalidOperation:
        raise ValueError("geen bedrag") from None
    if bedrag < 0:
        raise ValueError("bedrag mag niet negatief zijn")
    return int((bedrag * 100).quantize(Decimal("1")))


def _kwartieren(minuten: int) -> int:
    if minuten <= 0 or minuten % 15:
        raise ValueError("uren in kwartieren (15, 30, 45, 60, …)")
    return minuten


Bedrag = Annotated[int, BeforeValidator(_euro_naar_cent)]
Minuten = Annotated[int, AfterValidator(_kwartieren)]
Tekst = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=500)]
Ticket = Annotated[str | None, StringConstraints(strip_whitespace=True, max_length=20)]


class UrenIn(BaseModel):
    project_id: int
    datum: date
    minuten: Minuten
    omschrijving: Tekst
    meerwerk_id: int | None = None
    ticket: Ticket = None


class InternUrenIn(BaseModel):
    project_nummer: int
    datum: date
    minuten: Minuten
    omschrijving: Tekst
    meerwerk_id: int | None = None
    ticket: Ticket = None


class UrenWijziging(BaseModel):
    datum: date
    minuten: Minuten
    omschrijving: Tekst
    ticket: Ticket = None
    # Optioneel: verplaatsen. Weggelaten = ongewijzigd; meerwerk_id null = terug naar de scope.
    project_id: int | None = None
    meerwerk_id: int | None = None


class InternUrenWijziging(UrenWijziging):
    project_nummer: int | None = None


class MeerwerkWijziging(BaseModel):
    titel: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]
    omschrijving: Annotated[str | None, StringConstraints(strip_whitespace=True, max_length=2000)] = None
    geschat_minuten: Minuten


class InternMeerwerkIn(MeerwerkWijziging):
    project_nummer: int


class OnderdeelIn(BaseModel):
    status: Literal["open", "bezig", "klaar"]


class ProjectIn(BaseModel):
    uurtarief: Bedrag


class MeerwerkIn(BaseModel):
    project_id: int
    titel: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]
    omschrijving: Annotated[str | None, StringConstraints(strip_whitespace=True, max_length=2000)] = None
    geschat_minuten: Minuten


class BesluitIn(BaseModel):
    akkoord: bool


class FactuurIn(BaseModel):
    nummer: Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=50)]
    datum: date
    bedrag: Bedrag
    minuten: Annotated[int, Field(ge=0)]
    project_id: int | None = None


# --- rechten -------------------------------------------------------------------------


def _is_projectbeheer(request: Request, gebruiker: Gebruiker) -> bool:
    return gebruiker.email in request.app.state.instellingen.projectbeheer_emails


def _mag_akkoorderen(request: Request, gebruiker: Gebruiker) -> bool:
    return gebruiker.rol == "beheerder" and not _is_projectbeheer(request, gebruiker)


def vereis_projectbeheer(request: Request, gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> Gebruiker:
    if not _is_projectbeheer(request, gebruiker):
        raise HTTPException(status.HTTP_403_FORBIDDEN, "alleen projectbeheer")
    return gebruiker


def vereis_akkoorderen(request: Request, gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> Gebruiker:
    if not _mag_akkoorderen(request, gebruiker):
        raise HTTPException(status.HTTP_403_FORBIDDEN, "akkoord alleen door Grovia (beheerder)")
    return gebruiker


# --- berekening --------------------------------------------------------------------


def _nu() -> datetime:
    return datetime.now(UTC).replace(tzinfo=None)


def _cent(minuten: int, uurtarief_cent: int) -> int:
    return round(minuten * uurtarief_cent / 60)


def _telt_mee(regel: Urenregel) -> bool:
    return regel.akkoord_status in (None, "akkoord")


def _project_cijfers(project: Project, regels: list[Urenregel]) -> dict:
    extra = sum(m.geschat_minuten for m in project.meerwerk if m.status in ("akkoord", "klaar"))
    maximum = project.basis_minuten + extra
    eigen = [r for r in regels if r.project_id == project.id]
    geboekt = sum(r.minuten for r in eigen if _telt_mee(r))
    ter_akkoord = sum(r.minuten for r in eigen if r.akkoord_status == "ter_akkoord")
    factureerbaar = min(geboekt, maximum)
    return {
        "basis_minuten": project.basis_minuten,
        "maximum_minuten": maximum,
        "geboekt_minuten": geboekt,
        "ter_akkoord_minuten": ter_akkoord,
        "factureerbaar_minuten": factureerbaar,
        "factureerbaar_cent": _cent(factureerbaar, project.uurtarief_cent),
        "boven_maximum_minuten": max(0, geboekt - maximum),
        "resterend_minuten": max(0, maximum - geboekt),
    }


def _iso(waarde: date | datetime | None) -> str | None:
    return waarde.isoformat() if waarde else None


def _overzicht(s: Session, request: Request, gebruiker: Gebruiker) -> dict:
    beheer = _is_projectbeheer(request, gebruiker)
    # Verborgen projecten ziet alleen projectbeheer; de totalen gaan altijd over wat Grovia ziet.
    projecten = [p for p in s.scalars(select(Project).order_by(Project.nummer)) if p.zichtbaar or beheer]
    ids = {p.id for p in projecten}
    regels = [
        r for r in s.scalars(select(Urenregel).order_by(Urenregel.datum.desc(), Urenregel.id.desc()))
        if r.project_id in ids
    ]
    facturen = [
        f for f in s.scalars(select(Factuur).order_by(Factuur.datum.desc(), Factuur.id.desc()))
        if f.project_id is None or f.project_id in ids
    ]

    uit = []
    for p in projecten:
        uit.append({
            "id": p.id,
            "nummer": p.nummer,
            "naam": p.naam,
            "zichtbaar": p.zichtbaar,
            "uurtarief_cent": p.uurtarief_cent,
            **_project_cijfers(p, regels),
            "onderdelen": [
                {"id": o.id, "code": o.code, "omschrijving": o.omschrijving, "status": o.status}
                for o in p.onderdelen
            ],
            "meerwerk": [
                {
                    "id": m.id, "titel": m.titel, "omschrijving": m.omschrijving,
                    "geschat_minuten": m.geschat_minuten, "status": m.status,
                    "besloten_door": m.besloten_door, "besloten_op": _iso(m.besloten_op),
                    "geboekt_minuten": sum(
                        r.minuten for r in regels if r.meerwerk_id == m.id and _telt_mee(r)
                    ),
                }
                for m in p.meerwerk
            ],
        })

    gefactureerd_cent = sum(f.bedrag_cent for f in facturen)
    zichtbaar = [p for p in uit if p["zichtbaar"]]
    factureerbaar_cent = sum(p["factureerbaar_cent"] for p in zichtbaar)
    return {
        "projecten": uit,
        "totaal": {
            "maximum_minuten": sum(p["maximum_minuten"] for p in zichtbaar),
            "geboekt_minuten": sum(p["geboekt_minuten"] for p in zichtbaar),
            "ter_akkoord_minuten": sum(p["ter_akkoord_minuten"] for p in zichtbaar),
            "resterend_minuten": sum(p["resterend_minuten"] for p in zichtbaar),
            "boven_maximum_minuten": sum(p["boven_maximum_minuten"] for p in zichtbaar),
            "factureerbaar_cent": factureerbaar_cent,
            "gefactureerd_cent": gefactureerd_cent,
            "gefactureerd_minuten": sum(f.minuten for f in facturen),
            # Negatief betekent: meer gefactureerd dan tot nu toe gewerkt (vaste maandtermijn).
            "nog_te_factureren_cent": factureerbaar_cent - gefactureerd_cent,
        },
        "urenregels": [
            {
                "id": r.id, "project_id": r.project_id, "meerwerk_id": r.meerwerk_id,
                "datum": r.datum.isoformat(), "minuten": r.minuten, "omschrijving": r.omschrijving,
                "ticket": r.ticket, "akkoord_status": r.akkoord_status,
                "besloten_door": r.besloten_door, "besloten_op": _iso(r.besloten_op),
            }
            for r in regels
        ],
        "facturen": [
            {
                "id": f.id, "nummer": f.nummer, "datum": f.datum.isoformat(), "project_id": f.project_id,
                "bedrag_cent": f.bedrag_cent, "minuten": f.minuten,
            }
            for f in facturen
        ],
        "rechten": {
            "projectbeheer": beheer,
            "akkoorderen": _mag_akkoorderen(request, gebruiker),
        },
    }


# --- opslaan ---------------------------------------------------------------------------


def _haal(s: Session, model, sleutel):
    rij = s.get(model, sleutel)
    if rij is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "niet gevonden")
    return rij


def _boek(s: Session, project_id: int, invoer: UrenIn | InternUrenIn) -> Urenregel:
    _haal(s, Project, project_id)
    akkoord_status = None
    if invoer.meerwerk_id is not None:
        meerwerk = _haal(s, Meerwerk, invoer.meerwerk_id)
        if meerwerk.project_id != project_id:
            raise HTTPException(status.HTTP_422_UNPROCESSABLE_ENTITY, "meerwerk hoort bij een ander project")
        if meerwerk.status == "afgewezen":
            raise HTTPException(status.HTTP_409_CONFLICT, "dit meerwerk is afgewezen")
        akkoord_status = "ter_akkoord"
    regel = Urenregel(
        project_id=project_id, meerwerk_id=invoer.meerwerk_id, datum=invoer.datum,
        minuten=invoer.minuten, omschrijving=invoer.omschrijving, ticket=invoer.ticket,
        akkoord_status=akkoord_status,
    )
    s.add(regel)
    s.commit()
    return regel


def _wijzig_uren(s: Session, regel_id: int, invoer: UrenWijziging) -> Urenregel:
    regel = _haal(s, Urenregel, regel_id)
    if regel.akkoord_status == "akkoord":
        raise HTTPException(status.HTTP_409_CONFLICT, "geaccordeerde uren blijven staan")
    gezet = invoer.model_fields_set
    if "project_id" in gezet and invoer.project_id is not None and invoer.project_id != regel.project_id:
        _haal(s, Project, invoer.project_id)
        regel.project_id = invoer.project_id
        if "meerwerk_id" not in gezet:
            regel.meerwerk_id, regel.akkoord_status = None, None
    if "meerwerk_id" in gezet:
        if invoer.meerwerk_id is None:
            regel.meerwerk_id, regel.akkoord_status = None, None
        else:
            meerwerk = _haal(s, Meerwerk, invoer.meerwerk_id)
            if meerwerk.project_id != regel.project_id:
                raise HTTPException(
                    status.HTTP_422_UNPROCESSABLE_ENTITY, "meerwerk hoort bij een ander project"
                )
            if meerwerk.status == "afgewezen":
                raise HTTPException(status.HTTP_409_CONFLICT, "dit meerwerk is afgewezen")
            if regel.meerwerk_id != meerwerk.id:
                regel.meerwerk_id, regel.akkoord_status = meerwerk.id, "ter_akkoord"
                regel.besloten_door = regel.besloten_op = None
    regel.datum, regel.minuten = invoer.datum, invoer.minuten
    regel.omschrijving, regel.ticket = invoer.omschrijving, invoer.ticket
    s.commit()
    return regel


def _nieuw_meerwerk(s: Session, project_id: int, invoer: MeerwerkWijziging) -> Meerwerk:
    meerwerk = Meerwerk(
        project_id=project_id, titel=invoer.titel, omschrijving=invoer.omschrijving,
        geschat_minuten=invoer.geschat_minuten, status="voorgesteld",
    )
    s.add(meerwerk)
    s.commit()
    return meerwerk


def maak_project_router() -> APIRouter:
    router = APIRouter(prefix="/project")

    def sessie(request: Request):
        with request.app.state.sessiefabriek() as s:
            yield s

    @router.get("")
    def overzicht(request: Request, s: Session = Depends(sessie),
                  gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> dict:
        return _overzicht(s, request, gebruiker)

    @router.put("/{project_id}", dependencies=[Depends(vereis_projectbeheer)])
    def wijzig_project(project_id: int, invoer: ProjectIn, s: Session = Depends(sessie)) -> dict:
        project = _haal(s, Project, project_id)
        project.uurtarief_cent = invoer.uurtarief
        s.commit()
        return {"id": project.id}

    @router.put("/onderdelen/{onderdeel_id}", dependencies=[Depends(vereis_projectbeheer)])
    def wijzig_onderdeel(onderdeel_id: int, invoer: OnderdeelIn, s: Session = Depends(sessie)) -> dict:
        onderdeel = _haal(s, ProjectOnderdeel, onderdeel_id)
        onderdeel.status = invoer.status
        s.commit()
        return {"id": onderdeel.id}

    @router.post("/uren", dependencies=[Depends(vereis_projectbeheer)])
    def boek_uren(invoer: UrenIn, s: Session = Depends(sessie)) -> dict:
        return {"id": _boek(s, invoer.project_id, invoer).id}

    @router.put("/uren/{regel_id}", dependencies=[Depends(vereis_projectbeheer)])
    def wijzig_uren(regel_id: int, invoer: UrenWijziging, s: Session = Depends(sessie)) -> dict:
        return {"id": _wijzig_uren(s, regel_id, invoer).id}

    @router.delete("/uren/{regel_id}", dependencies=[Depends(vereis_projectbeheer)])
    def verwijder_uren(regel_id: int, s: Session = Depends(sessie)) -> dict:
        regel = _haal(s, Urenregel, regel_id)
        if regel.akkoord_status == "akkoord":
            raise HTTPException(status.HTTP_409_CONFLICT, "geaccordeerde uren blijven staan")
        s.delete(regel)
        s.commit()
        return {"verwijderd": regel_id}

    @router.post("/uren/{regel_id}/besluit")
    def besluit_uren(regel_id: int, invoer: BesluitIn, s: Session = Depends(sessie),
                     gebruiker: Gebruiker = Depends(vereis_akkoorderen)) -> dict:
        regel = _haal(s, Urenregel, regel_id)
        if regel.akkoord_status != "ter_akkoord":
            raise HTTPException(status.HTTP_409_CONFLICT, "deze uren vragen geen akkoord")
        regel.akkoord_status = "akkoord" if invoer.akkoord else "afgewezen"
        regel.besloten_door, regel.besloten_op = gebruiker.email, _nu()
        s.commit()
        return {"id": regel.id, "akkoord_status": regel.akkoord_status}

    @router.post("/meerwerk", dependencies=[Depends(vereis_projectbeheer)])
    def nieuw_meerwerk(invoer: MeerwerkIn, s: Session = Depends(sessie)) -> dict:
        _haal(s, Project, invoer.project_id)
        return {"id": _nieuw_meerwerk(s, invoer.project_id, invoer).id}

    @router.put("/meerwerk/{meerwerk_id}", dependencies=[Depends(vereis_projectbeheer)])
    def wijzig_meerwerk(meerwerk_id: int, invoer: MeerwerkWijziging, s: Session = Depends(sessie)) -> dict:
        meerwerk = _haal(s, Meerwerk, meerwerk_id)
        if meerwerk.status != "voorgesteld":
            raise HTTPException(status.HTTP_409_CONFLICT, "na een besluit ligt het meerwerk vast")
        meerwerk.titel, meerwerk.omschrijving = invoer.titel, invoer.omschrijving
        meerwerk.geschat_minuten = invoer.geschat_minuten
        s.commit()
        return {"id": meerwerk.id}

    @router.post("/meerwerk/{meerwerk_id}/besluit")
    def besluit_meerwerk(meerwerk_id: int, invoer: BesluitIn, s: Session = Depends(sessie),
                         gebruiker: Gebruiker = Depends(vereis_akkoorderen)) -> dict:
        meerwerk = _haal(s, Meerwerk, meerwerk_id)
        if meerwerk.status != "voorgesteld":
            raise HTTPException(status.HTTP_409_CONFLICT, "over dit meerwerk is al besloten")
        meerwerk.status = "akkoord" if invoer.akkoord else "afgewezen"
        meerwerk.besloten_door, meerwerk.besloten_op = gebruiker.email, _nu()
        s.commit()
        return {"id": meerwerk.id, "status": meerwerk.status}

    @router.put("/meerwerk/{meerwerk_id}/klaar", dependencies=[Depends(vereis_projectbeheer)])
    def meerwerk_klaar(meerwerk_id: int, s: Session = Depends(sessie)) -> dict:
        meerwerk = _haal(s, Meerwerk, meerwerk_id)
        if meerwerk.status != "akkoord":
            raise HTTPException(status.HTTP_409_CONFLICT, "alleen geaccordeerd meerwerk kan klaar")
        meerwerk.status = "klaar"
        s.commit()
        return {"id": meerwerk.id, "status": meerwerk.status}

    @router.post("/facturen", dependencies=[Depends(vereis_projectbeheer)])
    def nieuwe_factuur(invoer: FactuurIn, s: Session = Depends(sessie)) -> dict:
        if invoer.project_id is not None:
            _haal(s, Project, invoer.project_id)
        factuur = Factuur(
            nummer=invoer.nummer, datum=invoer.datum, project_id=invoer.project_id,
            bedrag_cent=invoer.bedrag, minuten=invoer.minuten,
        )
        s.add(factuur)
        try:
            s.commit()
        except IntegrityError:
            s.rollback()
            raise HTTPException(status.HTTP_409_CONFLICT, "factuurnummer bestaat al") from None
        return {"id": factuur.id}

    return router


def maak_intern_uren_router() -> APIRouter:
    """Voor de agent, na akkoord van Max en met de interne sleutel: uren boeken, inzien en
    corrigeren, en meerwerk voorstellen. Accorderen blijft voorbehouden aan Grovia in de app."""
    router = APIRouter(prefix="/intern", dependencies=[Depends(vereis_interne_sleutel)])

    def sessie(request: Request):
        with request.app.state.sessiefabriek() as s:
            yield s

    def project_op_nummer(s: Session, nummer: int) -> Project:
        project = s.scalar(select(Project).where(Project.nummer == nummer))
        if project is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "project niet gevonden")
        return project

    @router.post("/uren")
    def intern_uren(invoer: InternUrenIn, s: Session = Depends(sessie)) -> dict:
        return {"id": _boek(s, project_op_nummer(s, invoer.project_nummer).id, invoer).id}

    @router.get("/uren")
    def intern_uren_lijst(s: Session = Depends(sessie)) -> dict:
        nummers = {p.id: p.nummer for p in s.scalars(select(Project))}
        regels = s.scalars(select(Urenregel).order_by(Urenregel.datum, Urenregel.id))
        return {"urenregels": [
            {"id": r.id, "project_nummer": nummers[r.project_id], "meerwerk_id": r.meerwerk_id,
             "datum": r.datum.isoformat(), "minuten": r.minuten, "omschrijving": r.omschrijving,
             "ticket": r.ticket, "akkoord_status": r.akkoord_status}
            for r in regels
        ]}

    @router.put("/uren/{regel_id}")
    def intern_wijzig_uren(
        regel_id: int, invoer: InternUrenWijziging, s: Session = Depends(sessie)
    ) -> dict:
        if invoer.project_nummer is not None:
            invoer.project_id = project_op_nummer(s, invoer.project_nummer).id
        return {"id": _wijzig_uren(s, regel_id, invoer).id}

    @router.post("/meerwerk")
    def intern_meerwerk(invoer: InternMeerwerkIn, s: Session = Depends(sessie)) -> dict:
        project = project_op_nummer(s, invoer.project_nummer)
        return {"id": _nieuw_meerwerk(s, project.id, invoer).id}

    return router
