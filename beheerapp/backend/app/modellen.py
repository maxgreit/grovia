"""Tabellen van de beheerapp. Namen in het Nederlands, zoals de rest van het project."""
from datetime import date, datetime, time

from sqlalchemy import (
    Boolean,
    CheckConstraint,
    Date,
    DateTime,
    Float,
    ForeignKey,
    Index,
    Integer,
    SmallInteger,
    String,
    Time,
    UniqueConstraint,
    func,
    select,
    text,
)
from sqlalchemy.orm import DeclarativeBase, Mapped, Session, mapped_column, relationship, validates

ROLLEN = ("beheerder", "lezer")


class Base(DeclarativeBase):
    pass


class Gebruiker(Base):
    """Wie in de app mag, en met welke rol. Inloggen gaat via Entra External ID."""

    __tablename__ = "gebruiker"
    __table_args__ = (
        CheckConstraint("rol IN ('beheerder', 'lezer')", name="ck_gebruiker_rol"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    email: Mapped[str] = mapped_column(String(254), unique=True, nullable=False)
    naam: Mapped[str] = mapped_column(String(200), nullable=False)
    rol: Mapped[str] = mapped_column(String(20), nullable=False)
    actief: Mapped[bool] = mapped_column(Boolean, nullable=False, default=True)
    aangemaakt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )

    @validates("email")
    def _normaliseer_email(self, _sleutel: str, waarde: str) -> str:
        return waarde.strip().lower()


# --- Ixly (GRO-126): een kopie van wat de Functions doen; de Sheet blijft voorlopig de bron.

IXLY_BRONNEN = ("api", "handmatig", "import")

# De negen genormeerde schalen, met dezelfde kolomnamen als het tabblad "Ixly Scores".
IXLY_SCHALEN = (
    "blocks_planning",
    "blocks_flexibiliteit",
    "rally_prestatie",
    "rally_kwaliteit",
    "rally_reactiesnelheid",
    "rally_consistentie",
    "rally_volgehouden_aandacht",
    "rally_respons_inhibitie",
    "rally_reactie_op_fouten",
)


class IxlyKandidaat(Base):
    """Eén aanmelding bij Ixly, per WooCommerce-order."""

    __tablename__ = "ixly_kandidaat"

    order_id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=False)
    candidate_uuid: Mapped[str | None] = mapped_column(String(64))
    school_code: Mapped[str | None] = mapped_column(String(10))
    # Tijdelijk: de naam zoals ingevuld bij de bestelling. Gaat naar de kind-tabel (GRO-127).
    naam_kind: Mapped[str | None] = mapped_column(String(200))
    af: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False)
    afgerond_op: Mapped[date | None] = mapped_column(Date)
    aangemaakt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )
    bijgewerkt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )


class IxlyTaak(Base):
    """Een game die de kandidaat moet spelen (Blocks, Rally), met de laatst bekende status."""

    __tablename__ = "ixly_taak"

    assignment_uuid: Mapped[str] = mapped_column(String(64), primary_key=True)
    # Geen foreign key: een statusupdate kan binnenkomen voor een order die nog niet gespiegeld is.
    order_id: Mapped[int] = mapped_column(Integer, nullable=False, index=True)
    naam: Mapped[str] = mapped_column(String(100), nullable=False)
    status: Mapped[str | None] = mapped_column(String(50))
    afgerond_op: Mapped[datetime | None] = mapped_column(DateTime)
    bijgewerkt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )


class IxlyScore(Base):
    """
    Genormeerde scores (1-10). Uit de API: per order. Uit de Sheet-import: per seizoen en
    naam-slug (de Sheet kent geen order-ID). Beide sleutels zijn uniek waar ze gevuld zijn.
    """

    __tablename__ = "ixly_score"
    __table_args__ = (
        CheckConstraint("bron IN ('api', 'handmatig', 'import')", name="ck_ixly_score_bron"),
        Index(
            "ux_ixly_score_order",
            "order_id",
            unique=True,
            mssql_where=text("order_id IS NOT NULL"),
            sqlite_where=text("order_id IS NOT NULL"),
        ),
        Index(
            "ux_ixly_score_seizoen_slug",
            "seizoen",
            "naam_slug",
            unique=True,
            mssql_where=text("seizoen IS NOT NULL AND naam_slug IS NOT NULL"),
            sqlite_where=text("seizoen IS NOT NULL AND naam_slug IS NOT NULL"),
        ),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    order_id: Mapped[int | None] = mapped_column(Integer)
    seizoen: Mapped[str | None] = mapped_column(String(20))
    naam_slug: Mapped[str | None] = mapped_column(String(200))
    # Tijdelijk, uit de Sheet-import; gaat naar de kind-tabel (GRO-127).
    naam_kind: Mapped[str | None] = mapped_column(String(200))
    blocks_planning: Mapped[float | None] = mapped_column(Float)
    blocks_flexibiliteit: Mapped[float | None] = mapped_column(Float)
    rally_prestatie: Mapped[float | None] = mapped_column(Float)
    rally_kwaliteit: Mapped[float | None] = mapped_column(Float)
    rally_reactiesnelheid: Mapped[float | None] = mapped_column(Float)
    rally_consistentie: Mapped[float | None] = mapped_column(Float)
    rally_volgehouden_aandacht: Mapped[float | None] = mapped_column(Float)
    rally_respons_inhibitie: Mapped[float | None] = mapped_column(Float)
    rally_reactie_op_fouten: Mapped[float | None] = mapped_column(Float)
    levels_voltooid: Mapped[int | None] = mapped_column(Integer)
    levels_perfect: Mapped[int | None] = mapped_column(Integer)
    bron: Mapped[str] = mapped_column(String(20), nullable=False)
    opgehaald_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )


# --- Domein (GRO-127, stap 1): wat niet van de betaalstroom afhangt. ---------------
# Ontwerp: docs/superpowers/specs/2026-12-02-domeintabellen-design.md. Geld in centen,
# datums als echte datum, een eigen id per tabel; WooCommerce-ID's zijn koppelvelden.

TARIEFSOORTEN = ("speler", "keeper")
TARIEFVORMEN = ("maand", "jaar", "los", "cyclus")  # abonnementsvorm (addendum ADR-025); cyclus: GRO-123
LESSTATUSSEN = ("gepland", "gegeven", "uitgevallen")


class Ouder(Base):
    """Het account dat betaalt. Eén ouder per kind (besluit V3, 2 december)."""

    __tablename__ = "ouder"
    __table_args__ = (
        Index(
            "ux_ouder_woo_klant_id",
            "test",
            "woo_klant_id",
            unique=True,
            mssql_where=text("woo_klant_id IS NOT NULL"),
            sqlite_where=text("woo_klant_id IS NOT NULL"),
        ),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    woo_klant_id: Mapped[int | None] = mapped_column(Integer)
    # Van test.grovia.nl (GRO-144, ADR-039): telt standaard nergens mee.
    test: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False)
    voornaam: Mapped[str] = mapped_column(String(100), nullable=False)
    achternaam: Mapped[str] = mapped_column(String(100), nullable=False)
    email: Mapped[str] = mapped_column(String(254), nullable=False, index=True)
    telefoon: Mapped[str | None] = mapped_column(String(30))
    aangemaakt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )
    bijgewerkt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )

    kinderen: Mapped[list["Kind"]] = relationship(back_populates="ouder")

    @validates("email")
    def _normaliseer_email(self, _sleutel: str, waarde: str) -> str:
        return waarde.strip().lower()


class Kind(Base):
    """Vast profiel per kind; het id is de sleutel, de naam niet."""

    __tablename__ = "kind"
    __table_args__ = (
        Index(
            "ux_kind_wp_uuid",
            "test",
            "wp_uuid",
            unique=True,
            mssql_where=text("wp_uuid IS NOT NULL"),
            sqlite_where=text("wp_uuid IS NOT NULL"),
        ),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    ouder_id: Mapped[int] = mapped_column(ForeignKey("ouder.id"), nullable=False, index=True)
    voornaam: Mapped[str] = mapped_column(String(100), nullable=False)
    achternaam: Mapped[str] = mapped_column(String(100), nullable=False)
    geboortedatum: Mapped[date | None] = mapped_column(Date)
    club: Mapped[str | None] = mapped_column(String(100))
    team: Mapped[str | None] = mapped_column(String(50))
    # Alleen voor de overgang vanuit de Sheet (sleutel daar); hier geen sleutel.
    naam_slug: Mapped[str | None] = mapped_column(String(200), index=True)
    actief: Mapped[bool] = mapped_column(Boolean, nullable=False, default=True)
    aangemaakt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )
    bijgewerkt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )

    # Het id van het profiel in WordPress (user meta grovia_kinderen, ADR-029); koppeling sinds GRO-117.
    wp_uuid: Mapped[str | None] = mapped_column(String(36))
    # Van test.grovia.nl (GRO-144, ADR-039): telt standaard nergens mee.
    test: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False)

    ouder: Mapped[Ouder] = relationship(back_populates="kinderen")


class Academie(Base):
    __tablename__ = "academie"

    code: Mapped[str] = mapped_column(String(10), primary_key=True)
    naam: Mapped[str] = mapped_column(String(100), nullable=False)
    trainingsdag: Mapped[int | None] = mapped_column(SmallInteger)  # 1 = maandag … 7 = zondag
    trainingstijd: Mapped[time | None] = mapped_column(Time)
    locatie: Mapped[str | None] = mapped_column(String(200))
    actief: Mapped[bool] = mapped_column(Boolean, nullable=False, default=True)

    __table_args__ = (
        CheckConstraint("trainingsdag BETWEEN 1 AND 7", name="ck_academie_trainingsdag"),
    )


class Tarief(Base):
    """Prijs en afdracht per training, per academie, soort en abonnementsvorm, met ingangsdatum.

    Besluit V1 en het addendum op ADR-025: het tarief is een prijs per training (maand: het aantal
    trainingen in de maand × de prijs; jaar: 40 × de prijs). De afdracht aan de club is ook per training.
    Vorm cyclus (GRO-123): prijs en afdracht gelden per cyclus; Financieel rekent de afdracht terug naar
    de trainingen in die cyclus.
    """

    __tablename__ = "tarief"
    __table_args__ = (
        UniqueConstraint("academie_code", "soort", "vorm", "geldig_vanaf", name="uq_tarief_ingang"),
        CheckConstraint("soort IN ('speler', 'keeper')", name="ck_tarief_soort"),
        CheckConstraint("vorm IN ('maand', 'jaar', 'los', 'cyclus')", name="ck_tarief_vorm"),
        CheckConstraint("bedrag_cent >= 0 AND afdracht_cent >= 0", name="ck_tarief_bedragen"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    academie_code: Mapped[str] = mapped_column(ForeignKey("academie.code"), nullable=False)
    soort: Mapped[str] = mapped_column(String(10), nullable=False)
    vorm: Mapped[str] = mapped_column(String(10), nullable=False, default="maand", server_default="maand")
    bedrag_cent: Mapped[int] = mapped_column(Integer, nullable=False)  # per training
    afdracht_cent: Mapped[int] = mapped_column(Integer, nullable=False)  # per training
    geldig_vanaf: Mapped[date] = mapped_column(Date, nullable=False)

    @staticmethod
    def geldig_op(
        sessie: Session, academie_code: str, soort: str, op: date, vorm: str = "maand"
    ) -> "Tarief | None":
        """Het tarief dat op deze datum geldt: het laatste met geldig_vanaf <= op."""
        return sessie.scalar(
            select(Tarief)
            .where(Tarief.academie_code == academie_code, Tarief.soort == soort, Tarief.vorm == vorm,
                   Tarief.geldig_vanaf <= op)
            .order_by(Tarief.geldig_vanaf.desc())
            .limit(1)
        )


class Periode(Base):
    """Een kalendermaand (besluit V1). Niet factureren in de zomerstop."""

    __tablename__ = "periode"
    __table_args__ = (UniqueConstraint("maand", name="uq_periode_maand"),)

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    seizoen: Mapped[str] = mapped_column(String(10), nullable=False, index=True)
    maand: Mapped[date] = mapped_column(Date, nullable=False)  # eerste dag van de maand
    factureren: Mapped[bool] = mapped_column(Boolean, nullable=False, default=True)

    @validates("maand")
    def _eerste_van_de_maand(self, _sleutel: str, waarde: date) -> date:
        if waarde.day != 1:
            raise ValueError("maand moet de eerste dag van de maand zijn")
        return waarde


class Les(Base):
    __tablename__ = "les"
    __table_args__ = (
        UniqueConstraint("academie_code", "datum", name="uq_les_academie_datum"),
        CheckConstraint("status IN ('gepland', 'gegeven', 'uitgevallen')", name="ck_les_status"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    academie_code: Mapped[str] = mapped_column(ForeignKey("academie.code"), nullable=False)
    datum: Mapped[date] = mapped_column(Date, nullable=False)
    status: Mapped[str] = mapped_column(String(20), nullable=False, default="gepland")
    reden_uitval: Mapped[str | None] = mapped_column(String(500))
    periode_id: Mapped[int] = mapped_column(ForeignKey("periode.id"), nullable=False, index=True)
    # Uitgevallen door een lesvrije periode in een al gefactureerde maand (GRO-121); weg met de periode.
    lesvrij_id: Mapped[int | None] = mapped_column(ForeignKey("lesvrij.id"), index=True)


class LesvrijePeriode(Base):
    """Geen training, bijv. zomerstop of schoolvakantie (GRO-122). academie_code leeg = alle academies."""

    __tablename__ = "lesvrij"
    __table_args__ = (CheckConstraint("van <= tot", name="ck_lesvrij_periode"),)

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    academie_code: Mapped[str | None] = mapped_column(ForeignKey("academie.code"), index=True)
    van: Mapped[date] = mapped_column(Date, nullable=False)
    tot: Mapped[date] = mapped_column(Date, nullable=False)  # tot en met
    omschrijving: Mapped[str] = mapped_column(String(100), nullable=False)


PAUZEREDENEN = ("blessure", "omstandigheden", "anders")
PAUZESTATUSSEN = ("aangevraagd", "goedgekeurd", "afgewezen")


class Pauze(Base):
    """Pauzeaanvraag van een ouder voor een abonnement (GRO-112); Grovia keurt goed of af.

    Het abonnement staat nog in WooCommerce (GRO-120/127): de koppeling is het abonnementnummer daar.
    """

    __tablename__ = "pauze"
    __table_args__ = (
        CheckConstraint("weken BETWEEN 1 AND 13", name="ck_pauze_weken"),
        CheckConstraint("reden IN ('blessure', 'omstandigheden', 'anders')", name="ck_pauze_reden"),
        CheckConstraint("status IN ('aangevraagd', 'goedgekeurd', 'afgewezen')", name="ck_pauze_status"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    woo_abonnement_id: Mapped[int] = mapped_column(Integer, nullable=False, index=True)
    # Van test.grovia.nl (GRO-144, ADR-039): telt standaard nergens mee.
    test: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False)
    # Gevuld zodra het abonnement via de koppeling (GRO-117) in de beheerapp staat.
    abonnement_id: Mapped[int | None] = mapped_column(ForeignKey("abonnement.id"), index=True)
    academie_code: Mapped[str] = mapped_column(ForeignKey("academie.code"), nullable=False)
    kind_naam: Mapped[str] = mapped_column(String(200), nullable=False)
    ouder_email: Mapped[str] = mapped_column(String(254), nullable=False)
    reden: Mapped[str] = mapped_column(String(20), nullable=False)
    toelichting: Mapped[str | None] = mapped_column(String(1000))
    van: Mapped[date] = mapped_column(Date, nullable=False)
    weken: Mapped[int] = mapped_column(Integer, nullable=False)
    tot: Mapped[date] = mapped_column(Date, nullable=False)  # t/m
    status: Mapped[str] = mapped_column(String(20), nullable=False, default="aangevraagd")
    besluit_toelichting: Mapped[str | None] = mapped_column(String(500))
    aangevraagd_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )
    besloten_op: Mapped[datetime | None] = mapped_column(DateTime)
    besloten_door: Mapped[str | None] = mapped_column(String(254))


# --- Abonnementen en betalingen uit WooCommerce (GRO-117, ontwerp 2026-12-10). ---

# Letterlijk uit WooCommerce Subscriptions (besluit V4); de app vertaalt.
ABONNEMENTSTATUSSEN = ("pending", "active", "on-hold", "pending-cancel", "cancelled", "expired")
ABONNEMENTVORMEN = ("maand", "jaar")
# Wat er met een abonnement gebeurde. De koppeling leidt de eerste acht af uit statuswissels en
# betalingen; de pauzesoorten zijn voor de beheerapp zelf (GRO-112, later).
GEBEURTENISSOORTEN = (
    "aangemaakt",
    "gestart",
    "wacht_op_betaling",
    "hervat",
    "opgezegd",
    "opzegging_ingetrokken",
    "geannuleerd",
    "verlopen",
    "verlengd",
    "mislukt",
    "gepauzeerd",
)
GEBEURTENISDOOR = ("ouder", "grovia", "systeem")
# Letterlijk de WooCommerce-orderstatus van de start- of verlengingsorder.
BETAALSTATUSSEN = (
    "pending",
    "processing",
    "on-hold",
    "completed",
    "cancelled",
    "refunded",
    "failed",
    "checkout-draft",
)
BETAALSOORTEN = ("start", "verlenging")


def _in(kolom: str, waarden: tuple[str, ...]) -> str:
    return f"{kolom} IN ({', '.join(repr(w) for w in waarden)})"


class Abonnement(Base):
    """Een abonnement uit WooCommerce Subscriptions; WordPress stuurt de stand (GRO-117)."""

    __tablename__ = "abonnement"
    __table_args__ = (
        Index(
            "ux_abonnement_woo_abonnement_id",
            "test",
            "woo_abonnement_id",
            unique=True,
            mssql_where=text("woo_abonnement_id IS NOT NULL"),
            sqlite_where=text("woo_abonnement_id IS NOT NULL"),
        ),
        Index("ix_abonnement_kind_status", "kind_id", "status"),
        CheckConstraint(_in("status", ABONNEMENTSTATUSSEN), name="ck_abonnement_status"),
        CheckConstraint(_in("vorm", ABONNEMENTVORMEN), name="ck_abonnement_vorm"),
        CheckConstraint(_in("soort", TARIEFSOORTEN), name="ck_abonnement_soort"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    woo_abonnement_id: Mapped[int | None] = mapped_column(Integer)
    # Van test.grovia.nl (GRO-144, ADR-039): telt standaard nergens mee.
    test: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False)
    kind_id: Mapped[int] = mapped_column(ForeignKey("kind.id"), nullable=False)
    # De betaler; blijft staan als het kind ooit bij een andere ouder komt.
    ouder_id: Mapped[int] = mapped_column(ForeignKey("ouder.id"), nullable=False, index=True)
    academie_code: Mapped[str] = mapped_column(ForeignKey("academie.code"), nullable=False)
    soort: Mapped[str] = mapped_column(String(10), nullable=False)
    vorm: Mapped[str] = mapped_column(String(10), nullable=False, default="maand")
    status: Mapped[str] = mapped_column(String(20), nullable=False)
    start_op: Mapped[date] = mapped_column(Date, nullable=False)
    volgende_betaling_op: Mapped[date | None] = mapped_column(Date)
    eind_op: Mapped[date | None] = mapped_column(Date)
    # Laatste wijziging volgens WooCommerce: een oudere momentopname wordt overgeslagen.
    woo_gewijzigd_op: Mapped[datetime | None] = mapped_column(DateTime)
    aangemaakt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )
    bijgewerkt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )

    kind: Mapped[Kind] = relationship()
    ouder: Mapped[Ouder] = relationship()


class AbonnementGebeurtenis(Base):
    __tablename__ = "abonnement_gebeurtenis"
    __table_args__ = (
        Index("ix_abonnement_gebeurtenis_moment", "abonnement_id", "moment"),
        CheckConstraint(_in("soort", GEBEURTENISSOORTEN), name="ck_abonnement_gebeurtenis_soort"),
        CheckConstraint(_in("door", GEBEURTENISDOOR), name="ck_abonnement_gebeurtenis_door"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    abonnement_id: Mapped[int] = mapped_column(ForeignKey("abonnement.id"), nullable=False)
    moment: Mapped[datetime] = mapped_column(DateTime, nullable=False)
    soort: Mapped[str] = mapped_column(String(30), nullable=False)
    door: Mapped[str] = mapped_column(String(10), nullable=False, default="systeem")
    van_status: Mapped[str | None] = mapped_column(String(20))
    naar_status: Mapped[str | None] = mapped_column(String(20))
    tot_op: Mapped[date | None] = mapped_column(Date)  # bij een pauze
    reden: Mapped[str | None] = mapped_column(String(500))


class Betaling(Base):
    """De start- of verlengingsorder van een abonnement; de korting bij uitval staat erop (GRO-121)."""

    __tablename__ = "betaling"
    __table_args__ = (
        Index(
            "ux_betaling_woo_order_id",
            "test",
            "woo_order_id",
            unique=True,
            mssql_where=text("woo_order_id IS NOT NULL"),
            sqlite_where=text("woo_order_id IS NOT NULL"),
        ),
        CheckConstraint(_in("status", BETAALSTATUSSEN), name="ck_betaling_status"),
        CheckConstraint(_in("soort", BETAALSOORTEN), name="ck_betaling_soort"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    woo_order_id: Mapped[int | None] = mapped_column(Integer)
    # Van test.grovia.nl (GRO-144, ADR-039): telt standaard nergens mee.
    test: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False)
    abonnement_id: Mapped[int] = mapped_column(ForeignKey("abonnement.id"), nullable=False, index=True)
    soort: Mapped[str] = mapped_column(String(10), nullable=False)
    bedrag_cent: Mapped[int] = mapped_column(Integer, nullable=False)
    korting_cent: Mapped[int] = mapped_column(Integer, nullable=False, default=0)
    status: Mapped[str] = mapped_column(String(20), nullable=False)
    besteld_op: Mapped[datetime] = mapped_column(DateTime, nullable=False)
    betaald_op: Mapped[datetime | None] = mapped_column(DateTime)


class Inschrijving(Base):
    """Een losse aankoop per kind: cyclus, strippenkaart, seizoenkaart, proeftraining (GRO-117).

    Eén rij per orderregel. Voor de teamindeling (GRO-114) en om Ixly (gesleuteld op order-ID) aan een
    kind te hangen. Abonnementen staan in `abonnement`, niet hier.
    """

    __tablename__ = "inschrijving"
    __table_args__ = (
        UniqueConstraint("test", "woo_regel_id", name="uq_inschrijving_woo_regel_id"),
        CheckConstraint(_in("status", BETAALSTATUSSEN), name="ck_inschrijving_status"),
        CheckConstraint(f"soort IS NULL OR {_in('soort', TARIEFSOORTEN)}", name="ck_inschrijving_soort"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    woo_order_id: Mapped[int] = mapped_column(Integer, nullable=False, index=True)
    woo_regel_id: Mapped[int] = mapped_column(Integer, nullable=False)
    # Van test.grovia.nl (GRO-144, ADR-039): telt standaard nergens mee.
    test: Mapped[bool] = mapped_column(Boolean, nullable=False, default=False)
    ouder_id: Mapped[int] = mapped_column(ForeignKey("ouder.id"), nullable=False, index=True)
    # Leeg als de order geen kind noemt.
    kind_id: Mapped[int | None] = mapped_column(ForeignKey("kind.id"), index=True)
    # Leeg als de academie niet uit de productcategorie volgt.
    academie_code: Mapped[str | None] = mapped_column(ForeignKey("academie.code"))
    product: Mapped[str] = mapped_column(String(200), nullable=False)  # slug van het product
    inschrijving: Mapped[str | None] = mapped_column(String(100))  # pa_inschrijving, bijv. cyclus-2
    soort: Mapped[str | None] = mapped_column(String(10))
    bedrag_cent: Mapped[int] = mapped_column(Integer, nullable=False)
    status: Mapped[str] = mapped_column(String(20), nullable=False)
    besteld_op: Mapped[datetime] = mapped_column(DateTime, nullable=False)
    betaald_op: Mapped[datetime | None] = mapped_column(DateTime)
    woo_gewijzigd_op: Mapped[datetime | None] = mapped_column(DateTime)

    kind: Mapped[Kind | None] = relationship()



CYCLUSCODES = ("C1", "C2", "C3", "C4")


class Cyclus(Base):
    """Een trainingscyclus van een academie in een seizoen, van t/m tot (GRO-114).

    Een cyclusproduct (pa_inschrijving cyclus-N) geldt voor de trainingen in zijn cyclus; een
    seizoenkaart voor alle cycli van het seizoen. Grovia vult de periodes elk seizoen in.
    """

    __tablename__ = "cyclus"
    __table_args__ = (
        UniqueConstraint("academie_code", "seizoen", "code", name="uq_cyclus_academie_seizoen_code"),
        CheckConstraint(_in("code", CYCLUSCODES), name="ck_cyclus_code"),
        CheckConstraint("van <= tot", name="ck_cyclus_periode"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    academie_code: Mapped[str] = mapped_column(ForeignKey("academie.code"), nullable=False)
    seizoen: Mapped[str] = mapped_column(String(10), nullable=False)  # bijv. '2627'
    code: Mapped[str] = mapped_column(String(2), nullable=False)
    van: Mapped[date] = mapped_column(Date, nullable=False)
    tot: Mapped[date] = mapped_column(Date, nullable=False)  # tot en met


# --- Teamindeling (GRO-136): instellingen en handmatige groepen, zoals de Config van de Sheet. ---

LEEFTIJDSGROEPEN = ("jong", "oud")


class IndelingWeging(Base):
    """Gewicht per Ixly-kolom in de totaalscore (Config Y:Z). 0 = telt niet mee."""

    __tablename__ = "indeling_weging"
    __table_args__ = (CheckConstraint("gewicht >= 0", name="ck_indeling_weging_gewicht"),)

    kolom: Mapped[str] = mapped_column(String(50), primary_key=True)
    gewicht: Mapped[float] = mapped_column(Float, nullable=False)


class IndelingGrens(Base):
    """Geboortejaar vanaf waar een kind jong is, per soort; academie leeg = alle (Config AB:AC, AO:AQ)."""

    __tablename__ = "indeling_grens"
    __table_args__ = (
        UniqueConstraint("academie_code", "soort", name="uq_indeling_grens"),
        CheckConstraint(_in("soort", TARIEFSOORTEN), name="ck_indeling_grens_soort"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    academie_code: Mapped[str | None] = mapped_column(ForeignKey("academie.code"))
    soort: Mapped[str] = mapped_column(String(10), nullable=False)
    geboortejaar: Mapped[int] = mapped_column(Integer, nullable=False)


class IndelingSegment(Base):
    """Aantal groepen per segment (Config AG:AJ); academie leeg = alle. Groepen heten #1 (sterkst) t/m #N."""

    __tablename__ = "indeling_segment"
    __table_args__ = (
        UniqueConstraint("academie_code", "leeftijd", "soort", name="uq_indeling_segment"),
        CheckConstraint(_in("leeftijd", LEEFTIJDSGROEPEN), name="ck_indeling_segment_leeftijd"),
        CheckConstraint(_in("soort", TARIEFSOORTEN), name="ck_indeling_segment_soort"),
        CheckConstraint("aantal BETWEEN 1 AND 20", name="ck_indeling_segment_aantal"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    academie_code: Mapped[str | None] = mapped_column(ForeignKey("academie.code"))
    leeftijd: Mapped[str] = mapped_column(String(10), nullable=False)
    soort: Mapped[str] = mapped_column(String(10), nullable=False)
    aantal: Mapped[int] = mapped_column(Integer, nullable=False)


class IndelingGroep(Base):
    """De groep die Grovia met de hand koos, per academie, seizoen en kind; blijft staan bij herberekenen."""

    __tablename__ = "indeling_groep"
    __table_args__ = (UniqueConstraint("academie_code", "seizoen", "kind_id", name="uq_indeling_groep"),)

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    academie_code: Mapped[str] = mapped_column(ForeignKey("academie.code"), nullable=False)
    seizoen: Mapped[str] = mapped_column(String(10), nullable=False)
    kind_id: Mapped[int] = mapped_column(ForeignKey("kind.id"), nullable=False)
    groep: Mapped[str] = mapped_column(String(50), nullable=False)
    bijgewerkt_door: Mapped[str | None] = mapped_column(String(254))
    bijgewerkt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )

# --- Project (GRO-130): voortgang, uren, meerwerk en facturen van Max' werk voor Grovia. ---

ONDERDEELSTATUSSEN = ("open", "bezig", "klaar")
MEERWERKSTATUSSEN = ("voorgesteld", "akkoord", "afgewezen", "klaar")
AKKOORDSTATUSSEN = ("ter_akkoord", "akkoord", "afgewezen")


class Project(Base):
    __tablename__ = "project"

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    nummer: Mapped[int] = mapped_column(Integer, nullable=False, unique=True)
    naam: Mapped[str] = mapped_column(String(100), nullable=False)
    basis_minuten: Mapped[int] = mapped_column(Integer, nullable=False)  # het afgesproken maximum
    uurtarief_cent: Mapped[int] = mapped_column(Integer, nullable=False)  # excl. btw
    # Verborgen projecten (bijv. werk voor een later project) ziet alleen projectbeheer.
    zichtbaar: Mapped[bool] = mapped_column(Boolean, nullable=False, default=True)

    onderdelen: Mapped[list["ProjectOnderdeel"]] = relationship(order_by="ProjectOnderdeel.volgorde")
    meerwerk: Mapped[list["Meerwerk"]] = relationship(order_by="Meerwerk.id")


class ProjectOnderdeel(Base):
    __tablename__ = "project_onderdeel"
    __table_args__ = (
        UniqueConstraint("project_id", "code", name="uq_onderdeel_code"),
        CheckConstraint("status IN ('open', 'bezig', 'klaar')", name="ck_onderdeel_status"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    project_id: Mapped[int] = mapped_column(ForeignKey("project.id"), nullable=False)
    code: Mapped[str] = mapped_column(String(10), nullable=False)  # '1.1' … '2.8'
    volgorde: Mapped[int] = mapped_column(Integer, nullable=False)
    omschrijving: Mapped[str] = mapped_column(String(500), nullable=False)
    status: Mapped[str] = mapped_column(String(10), nullable=False, default="open")


class Meerwerk(Base):
    __tablename__ = "meerwerk"
    __table_args__ = (
        CheckConstraint(
            "status IN ('voorgesteld', 'akkoord', 'afgewezen', 'klaar')", name="ck_meerwerk_status"
        ),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    project_id: Mapped[int] = mapped_column(ForeignKey("project.id"), nullable=False)
    titel: Mapped[str] = mapped_column(String(200), nullable=False)
    omschrijving: Mapped[str | None] = mapped_column(String(2000))
    geschat_minuten: Mapped[int] = mapped_column(Integer, nullable=False)
    status: Mapped[str] = mapped_column(String(12), nullable=False, default="voorgesteld")
    besloten_door: Mapped[str | None] = mapped_column(String(254))
    besloten_op: Mapped[datetime | None] = mapped_column(DateTime)
    aangemaakt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )


class Urenregel(Base):
    """Uren in minuten (kwartieren). Op meerwerk: eerst akkoord van Grovia; binnen de scope niet."""

    __tablename__ = "urenregel"
    __table_args__ = (
        CheckConstraint("minuten > 0", name="ck_urenregel_minuten"),
        CheckConstraint(
            "akkoord_status IS NULL OR akkoord_status IN ('ter_akkoord', 'akkoord', 'afgewezen')",
            name="ck_urenregel_akkoord",
        ),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    project_id: Mapped[int] = mapped_column(ForeignKey("project.id"), nullable=False, index=True)
    meerwerk_id: Mapped[int | None] = mapped_column(ForeignKey("meerwerk.id"))
    datum: Mapped[date] = mapped_column(Date, nullable=False)
    minuten: Mapped[int] = mapped_column(Integer, nullable=False)
    omschrijving: Mapped[str] = mapped_column(String(500), nullable=False)
    ticket: Mapped[str | None] = mapped_column(String(20))
    akkoord_status: Mapped[str | None] = mapped_column(String(12))
    besloten_door: Mapped[str | None] = mapped_column(String(254))
    besloten_op: Mapped[datetime | None] = mapped_column(DateTime)
    aangemaakt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )


class Factuur(Base):
    """Een verstuurde factuur; zonder project geldt hij voor beide projecten (€ 750 per maand)."""

    __tablename__ = "factuur"
    __table_args__ = (
        CheckConstraint("bedrag_cent >= 0 AND minuten >= 0", name="ck_factuur_bedragen"),
    )

    id: Mapped[int] = mapped_column(Integer, primary_key=True, autoincrement=True)
    nummer: Mapped[str] = mapped_column(String(50), nullable=False, unique=True)
    datum: Mapped[date] = mapped_column(Date, nullable=False)
    project_id: Mapped[int | None] = mapped_column(ForeignKey("project.id"))
    bedrag_cent: Mapped[int] = mapped_column(Integer, nullable=False)  # excl. btw
    minuten: Mapped[int] = mapped_column(Integer, nullable=False)  # gedekte uren
    aangemaakt_op: Mapped[datetime] = mapped_column(
        DateTime, nullable=False, server_default=func.current_timestamp()
    )
