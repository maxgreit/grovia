"""Beheercommando's: gebruikers toevoegen, bijwerken en uitzetten."""
import pytest
from sqlalchemy import select
from sqlalchemy.orm import Session

from app.beheer import zet_gebruiker, zet_uit
from app.modellen import Gebruiker


def test_toevoegen_en_bijwerken(engine):
    assert zet_gebruiker(engine, "Berry@Voorbeeld.nl", "Berry", "lezer") == "toegevoegd"
    assert zet_gebruiker(engine, "berry@voorbeeld.nl", "Berry M.", "beheerder") == "bijgewerkt"
    with Session(engine) as sessie:
        gebruiker = sessie.scalars(select(Gebruiker)).one()
    assert (gebruiker.email, gebruiker.naam, gebruiker.rol, gebruiker.actief) == (
        "berry@voorbeeld.nl", "Berry M.", "beheerder", True,
    )


def test_uitzetten_en_weer_aanzetten(engine):
    zet_gebruiker(engine, "jeffry@voorbeeld.nl", "Jeffry", "beheerder")
    assert zet_uit(engine, "JEFFRY@voorbeeld.nl") is True
    assert zet_uit(engine, "onbekend@voorbeeld.nl") is False
    zet_gebruiker(engine, "jeffry@voorbeeld.nl", "Jeffry", "beheerder")
    with Session(engine) as sessie:
        assert sessie.scalars(select(Gebruiker)).one().actief is True


def test_onbekende_rol(engine):
    with pytest.raises(ValueError, match="onbekende rol"):
        zet_gebruiker(engine, "x@voorbeeld.nl", "X", "baas")
