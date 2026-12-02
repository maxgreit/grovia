"""Tabellen van de beheerapp. Namen in het Nederlands, zoals de rest van het project."""
from datetime import date, datetime

from sqlalchemy import Boolean, CheckConstraint, Date, DateTime, Float, Index, Integer, String, func, text
from sqlalchemy.orm import DeclarativeBase, Mapped, mapped_column, validates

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
