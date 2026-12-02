"""basis domein: ouder, kind, academie, tarief, periode, les (GRO-127, stap 1)

Wat niet van de betaalstroom afhangt. Abonnement, betaling en verrekening volgen na GRO-104.

Revision ID: 0004
Revises: 0003
Create Date: 2026-12-02
"""
import sqlalchemy as sa
from alembic import op

revision = "0004"
down_revision = "0003"
branch_labels = None
depends_on = None


def _nu():
    return sa.func.current_timestamp()


def upgrade() -> None:
    op.create_table(
        "academie",
        sa.Column("code", sa.String(10), primary_key=True),
        sa.Column("naam", sa.String(100), nullable=False),
        sa.Column("trainingsdag", sa.SmallInteger()),
        sa.Column("trainingstijd", sa.Time()),
        sa.Column("locatie", sa.String(200)),
        sa.Column("actief", sa.Boolean(), nullable=False, server_default=sa.true()),
        sa.CheckConstraint("trainingsdag BETWEEN 1 AND 7", name="ck_academie_trainingsdag"),
    )

    op.create_table(
        "ouder",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("woo_klant_id", sa.Integer()),
        sa.Column("voornaam", sa.String(100), nullable=False),
        sa.Column("achternaam", sa.String(100), nullable=False),
        sa.Column("email", sa.String(254), nullable=False),
        sa.Column("telefoon", sa.String(30)),
        sa.Column("aangemaakt_op", sa.DateTime(), nullable=False, server_default=_nu()),
        sa.Column("bijgewerkt_op", sa.DateTime(), nullable=False, server_default=_nu()),
    )
    op.create_index("ix_ouder_email", "ouder", ["email"])
    op.create_index(
        "ux_ouder_woo_klant_id",
        "ouder",
        ["woo_klant_id"],
        unique=True,
        mssql_where=sa.text("woo_klant_id IS NOT NULL"),
        sqlite_where=sa.text("woo_klant_id IS NOT NULL"),
    )

    op.create_table(
        "kind",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("ouder_id", sa.Integer(), sa.ForeignKey("ouder.id"), nullable=False),
        sa.Column("voornaam", sa.String(100), nullable=False),
        sa.Column("achternaam", sa.String(100), nullable=False),
        sa.Column("geboortedatum", sa.Date()),
        sa.Column("club", sa.String(100)),
        sa.Column("team", sa.String(50)),
        sa.Column("naam_slug", sa.String(200)),
        sa.Column("actief", sa.Boolean(), nullable=False, server_default=sa.true()),
        sa.Column("aangemaakt_op", sa.DateTime(), nullable=False, server_default=_nu()),
        sa.Column("bijgewerkt_op", sa.DateTime(), nullable=False, server_default=_nu()),
    )
    op.create_index("ix_kind_ouder_id", "kind", ["ouder_id"])
    op.create_index("ix_kind_naam_slug", "kind", ["naam_slug"])

    op.create_table(
        "tarief",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code"), nullable=False),
        sa.Column("soort", sa.String(10), nullable=False),
        sa.Column("bedrag_cent", sa.Integer(), nullable=False),
        sa.Column("afdracht_cent", sa.Integer(), nullable=False),
        sa.Column("geldig_vanaf", sa.Date(), nullable=False),
        sa.UniqueConstraint("academie_code", "soort", "geldig_vanaf", name="uq_tarief_ingang"),
        sa.CheckConstraint("soort IN ('speler', 'keeper')", name="ck_tarief_soort"),
        sa.CheckConstraint("bedrag_cent >= 0 AND afdracht_cent >= 0", name="ck_tarief_bedragen"),
    )

    op.create_table(
        "periode",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("seizoen", sa.String(10), nullable=False),
        sa.Column("maand", sa.Date(), nullable=False),
        sa.Column("factureren", sa.Boolean(), nullable=False, server_default=sa.true()),
        sa.UniqueConstraint("maand", name="uq_periode_maand"),
    )
    op.create_index("ix_periode_seizoen", "periode", ["seizoen"])

    op.create_table(
        "les",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code"), nullable=False),
        sa.Column("datum", sa.Date(), nullable=False),
        sa.Column("status", sa.String(20), nullable=False, server_default="gepland"),
        sa.Column("reden_uitval", sa.String(500)),
        sa.Column("periode_id", sa.Integer(), sa.ForeignKey("periode.id"), nullable=False),
        sa.UniqueConstraint("academie_code", "datum", name="uq_les_academie_datum"),
        sa.CheckConstraint("status IN ('gepland', 'gegeven', 'uitgevallen')", name="ck_les_status"),
    )
    op.create_index("ix_les_periode_id", "les", ["periode_id"])


def downgrade() -> None:
    op.drop_table("les")
    op.drop_table("periode")
    op.drop_table("tarief")
    op.drop_table("kind")
    op.drop_table("ouder")
    op.drop_table("academie")
