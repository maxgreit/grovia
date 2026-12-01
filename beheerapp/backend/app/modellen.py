"""Tabellen van de beheerapp. Namen in het Nederlands, zoals de rest van het project."""
from datetime import datetime

from sqlalchemy import Boolean, CheckConstraint, DateTime, Integer, String, func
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
