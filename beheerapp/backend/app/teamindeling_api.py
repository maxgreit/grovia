"""
Pagina Teamindeling (GRO-137): de indeling voor een training, handmatige groepen, cyclusperiodes,
instellingen en een export voor trainers.

Rechten: iedereen met een rol ziet de indeling, alleen een beheerder wijzigt. De export bevat bewust
geen ouder-e-mailadressen en geen bedragen (zoals de teamwerkboeken uit de Sheet).
"""
import csv
import io
from datetime import date
from typing import Annotated, Literal

from fastapi import APIRouter, Depends, HTTPException, Query, status
from fastapi.responses import Response
from pydantic import BaseModel, Field, StringConstraints, model_validator
from sqlalchemy import delete, select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session

from . import academies
from .beveiliging import huidige_gebruiker, vereis_rol
from .database import haal_sessie
from .modellen import (
    Academie,
    Cyclus,
    Gebruiker,
    IndelingGrens,
    IndelingGroepsnaam,
    IndelingSegment,
    IndelingWeging,
    Kind,
)
from .teamindeling import GEWOGEN_KOLOMMEN, Indeling, bereken_indeling, bewaar_groep, eerstvolgende_training

SEGMENTEN = ("jong|speler", "oud|speler", "jong|keeper", "oud|keeper")
SEGMENTNAAM = {
    "jong|speler": "Jong voetbal",
    "oud|speler": "Oud voetbal",
    "jong|keeper": "Jong keeper",
    "oud|keeper": "Oud keeper",
}
Tekst = Annotated[str, StringConstraints(strip_whitespace=True, max_length=50)]


class GroepIn(BaseModel):
    seizoen: Annotated[str, StringConstraints(strip_whitespace=True, min_length=4, max_length=10)]
    kind_id: int
    groep: Tekst  # leeg = terug naar het voorstel


class CyclusIn(BaseModel):
    seizoen: Annotated[str, StringConstraints(strip_whitespace=True, pattern=r"^\d{4}$")]
    code: Literal["C1", "C2", "C3", "C4"]
    van: date
    tot: date

    @model_validator(mode="after")
    def _volgorde(self) -> "CyclusIn":
        if self.tot < self.van:
            raise ValueError("de einddatum ligt voor de begindatum")
        return self


class GrensIn(BaseModel):
    academie_code: str | None = None
    soort: Literal["speler", "keeper"]
    geboortejaar: Annotated[int, Field(ge=1990, le=2100)]


class SegmentIn(BaseModel):
    academie_code: str
    leeftijd: Literal["jong", "oud"]
    soort: Literal["speler", "keeper"]
    aantal: Annotated[int | None, Field(ge=0, le=20)] = None
    namen: Annotated[str | None, StringConstraints(strip_whitespace=True, max_length=200)] = None


class InstellingenIn(BaseModel):
    wegingen: dict[str, Annotated[float, Field(ge=0, le=100)]]
    grenzen: list[GrensIn]
    groepsnamen: list[Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=50)]]
    segmenten: list[SegmentIn]

    @model_validator(mode="after")
    def _bekende_kolommen(self) -> "InstellingenIn":
        onbekend = set(self.wegingen) - set(GEWOGEN_KOLOMMEN)
        if onbekend:
            raise ValueError(f"onbekende kolom: {', '.join(sorted(onbekend))}")
        return self


def _rij(rij: dict) -> dict:
    return {
        "kind_id": rij["kind_id"],
        "naam": rij["naam"],
        "geboortedatum": rij["geboortedatum"].isoformat() if rij["geboortedatum"] else None,
        "club": rij["club"],
        "team": rij["team"],
        "soort": rij["soort"],
        "bronnen": rij["bronnen"],
        "totaalscore": rij["totaalscore"],
        "ranking": rij.get("ranking"),
        "voorstel": rij.get("voorstel", ""),
        "groep": rij["groep"],
        "reden": rij.get("reden"),
    }


def _indeling(indeling: Indeling) -> dict:
    return {
        "academie_code": indeling.academie_code,
        "datum": indeling.datum.isoformat(),
        "seizoen": indeling.seizoen,
        "segmenten": [
            {"sleutel": sleutel, "naam": SEGMENTNAAM[sleutel],
             "rijen": [_rij(r) for r in indeling.segmenten.get(sleutel, [])]}
            for sleutel in SEGMENTEN
        ],
        "zonder_indeling": [_rij(r) for r in indeling.zonder_indeling],
        "zonder_kind": indeling.zonder_kind,
        "meldingen": indeling.meldingen,
    }


def _academie(s: Session, code: str) -> Academie:
    academie = s.get(Academie, code)
    if academie is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "academie bestaat niet")
    return academie


def _datum_of_eerstvolgende(s: Session, code: str, datum: date | None) -> date:
    if datum is not None:
        return datum
    training = eerstvolgende_training(s, code, academies.vandaag())
    if training is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "geen komende training in de lessenkalender")
    return training


def _cycli(s: Session, code: str) -> list[dict]:
    return [
        {"id": c.id, "seizoen": c.seizoen, "code": c.code, "van": c.van.isoformat(), "tot": c.tot.isoformat()}
        for c in s.scalars(select(Cyclus).where(Cyclus.academie_code == code)
                           .order_by(Cyclus.seizoen.desc(), Cyclus.code))
    ]


def _instellingen(s: Session) -> dict:
    wegingen = {w.kolom: w.gewicht for w in s.scalars(select(IndelingWeging))}
    return {
        "wegingen": {kolom: wegingen.get(kolom, 0.0) for kolom in GEWOGEN_KOLOMMEN},
        "grenzen": [
            {"academie_code": g.academie_code, "soort": g.soort, "geboortejaar": g.geboortejaar}
            for g in s.scalars(
                select(IndelingGrens).order_by(IndelingGrens.academie_code, IndelingGrens.soort))
        ],
        "groepsnamen": [
            g.naam for g in s.scalars(select(IndelingGroepsnaam).order_by(IndelingGroepsnaam.volgorde))],
        "segmenten": [
            {"academie_code": g.academie_code, "leeftijd": g.leeftijd, "soort": g.soort,
             "aantal": g.aantal, "namen": g.namen}
            for g in s.scalars(select(IndelingSegment).order_by(
                IndelingSegment.academie_code, IndelingSegment.soort, IndelingSegment.leeftijd))
        ],
    }


def maak_teamindeling_router() -> APIRouter:
    router = APIRouter(prefix="/teamindeling", tags=["teamindeling"])
    beheerder = [Depends(vereis_rol("beheerder"))]

    @router.get("/instellingen")
    def instellingen(s: Session = Depends(haal_sessie),
                     _gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> dict:
        return _instellingen(s)

    @router.put("/instellingen", dependencies=beheerder)
    def zet_instellingen(invoer: InstellingenIn, s: Session = Depends(haal_sessie)) -> dict:
        """Vervangt alle instellingen in één keer, zoals het Config-tabblad."""
        for model in (IndelingWeging, IndelingGrens, IndelingGroepsnaam, IndelingSegment):
            s.execute(delete(model))
        s.add_all(IndelingWeging(kolom=k, gewicht=g) for k, g in invoer.wegingen.items())
        s.add_all(IndelingGrens(academie_code=g.academie_code or None, soort=g.soort,
                                geboortejaar=g.geboortejaar) for g in invoer.grenzen)
        s.add_all(IndelingGroepsnaam(volgorde=i, naam=n) for i, n in enumerate(invoer.groepsnamen, start=1))
        s.add_all(IndelingSegment(academie_code=g.academie_code, leeftijd=g.leeftijd, soort=g.soort,
                                  aantal=g.aantal or None, namen=g.namen or None) for g in invoer.segmenten)
        try:
            s.commit()
        except IntegrityError:
            s.rollback()
            raise HTTPException(
                status.HTTP_409_CONFLICT,
                "een grens of segment staat er dubbel in, of een academie bestaat niet",
            ) from None
        return _instellingen(s)

    @router.get("/{code}")
    def indeling(code: str, datum: date | None = Query(default=None), s: Session = Depends(haal_sessie),
                 gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> dict:
        _academie(s, code)
        training = _datum_of_eerstvolgende(s, code, datum)
        uit = _indeling(bereken_indeling(s, code, training))
        uit["eerstvolgende"] = datum is None
        uit["rechten"] = {"wijzigen": gebruiker.rol == "beheerder"}
        return uit

    @router.put("/{code}/groep")
    def zet_groep(code: str, invoer: GroepIn, s: Session = Depends(haal_sessie),
                  gebruiker: Gebruiker = Depends(vereis_rol("beheerder"))) -> dict:
        _academie(s, code)
        if s.get(Kind, invoer.kind_id) is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "kind bestaat niet")
        bewaar_groep(s, code, invoer.seizoen, invoer.kind_id, invoer.groep, gebruiker.email)
        s.commit()
        return {"kind_id": invoer.kind_id, "groep": invoer.groep}

    @router.get("/{code}/export")
    def export(code: str, datum: date | None = Query(default=None), s: Session = Depends(haal_sessie),
               _gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> Response:
        _academie(s, code)
        training = _datum_of_eerstvolgende(s, code, datum)
        data = _indeling(bereken_indeling(s, code, training))
        buffer = io.StringIO()
        schrijver = csv.writer(buffer, delimiter=";")
        schrijver.writerow(["segment", "ranking", "naam", "geboortedatum", "club", "team", "totaalscore",
                            "voorstel", "groep", "reden"])
        for segment in data["segmenten"]:
            for r in segment["rijen"]:
                schrijver.writerow([segment["naam"], r["ranking"], r["naam"], r["geboortedatum"] or "",
                                    r["club"] or "", r["team"] or "", r["totaalscore"], r["voorstel"],
                                    r["groep"] or r["voorstel"], ""])
        for r in data["zonder_indeling"]:
            schrijver.writerow(["Zonder indeling", "", r["naam"], r["geboortedatum"] or "", r["club"] or "",
                                r["team"] or "", r["totaalscore"] or "", "", r["groep"], r["reden"]])
        naam = f"teamindeling-{code}-{training.isoformat()}.csv"
        return Response(
            content="﻿" + buffer.getvalue(),  # BOM: Excel opent het dan als UTF-8
            media_type="text/csv; charset=utf-8",
            headers={"Content-Disposition": f'attachment; filename="{naam}"'},
        )

    @router.get("/{code}/cycli")
    def cycli(code: str, s: Session = Depends(haal_sessie),
              _gebruiker: Gebruiker = Depends(huidige_gebruiker)) -> list[dict]:
        _academie(s, code)
        return _cycli(s, code)

    @router.post("/{code}/cycli", dependencies=beheerder, status_code=status.HTTP_201_CREATED)
    def nieuwe_cyclus(code: str, invoer: CyclusIn, s: Session = Depends(haal_sessie)) -> list[dict]:
        _academie(s, code)
        overlap = s.scalar(select(Cyclus.code).where(
            Cyclus.academie_code == code, Cyclus.van <= invoer.tot, Cyclus.tot >= invoer.van).limit(1))
        if overlap:
            raise HTTPException(status.HTTP_409_CONFLICT, f"de periode overlapt met {overlap}")
        s.add(Cyclus(academie_code=code, seizoen=invoer.seizoen, code=invoer.code,
                     van=invoer.van, tot=invoer.tot))
        try:
            s.commit()
        except IntegrityError:
            s.rollback()
            raise HTTPException(status.HTTP_409_CONFLICT,
                                f"{invoer.code} van seizoen {invoer.seizoen} staat er al") from None
        return _cycli(s, code)

    @router.delete("/{code}/cycli/{cyclus_id}", dependencies=beheerder)
    def verwijder_cyclus(code: str, cyclus_id: int, s: Session = Depends(haal_sessie)) -> list[dict]:
        cyclus = s.get(Cyclus, cyclus_id)
        if cyclus is None or cyclus.academie_code != code:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "cyclus bestaat niet")
        s.delete(cyclus)
        s.commit()
        return _cycli(s, code)

    return router

