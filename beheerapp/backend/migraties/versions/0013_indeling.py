"""indeling: instellingen en handmatige groepen van de teamindeling (GRO-136)

Revision ID: 0013
Revises: 0012
Create Date: 2026-12-10
"""
import sqlalchemy as sa
from alembic import op

revision = "0013"
down_revision = "0012"
branch_labels = None
depends_on = None

# Vaste kopie van de standaard uit de Sheet: de negen schalen tellen even zwaar, de leveltellingen niet.
STANDAARD_WEGINGEN = {
    "blocks_planning": 1.0,
    "blocks_flexibiliteit": 1.0,
    "rally_prestatie": 1.0,
    "rally_kwaliteit": 1.0,
    "rally_reactiesnelheid": 1.0,
    "rally_consistentie": 1.0,
    "rally_volgehouden_aandacht": 1.0,
    "rally_respons_inhibitie": 1.0,
    "rally_reactie_op_fouten": 1.0,
    "levels_voltooid": 0.0,
    "levels_perfect": 0.0,
}


def upgrade() -> None:
    weging = op.create_table(
        "indeling_weging",
        sa.Column("kolom", sa.String(50), primary_key=True),
        sa.Column("gewicht", sa.Float(), nullable=False),
        sa.CheckConstraint("gewicht >= 0", name="ck_indeling_weging_gewicht"),
    )
    op.bulk_insert(weging, [{"kolom": k, "gewicht": g} for k, g in STANDAARD_WEGINGEN.items()])
    op.create_table(
        "indeling_grens",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code")),
        sa.Column("soort", sa.String(10), nullable=False),
        sa.Column("geboortejaar", sa.Integer(), nullable=False),
        sa.UniqueConstraint("academie_code", "soort", name="uq_indeling_grens"),
        sa.CheckConstraint("soort IN ('speler', 'keeper')", name="ck_indeling_grens_soort"),
    )
    op.create_table(
        "indeling_groepsnaam",
        sa.Column("volgorde", sa.Integer(), primary_key=True, autoincrement=False),
        sa.Column("naam", sa.String(50), nullable=False),
    )
    op.create_table(
        "indeling_segment",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code"), nullable=False),
        sa.Column("leeftijd", sa.String(10), nullable=False),
        sa.Column("soort", sa.String(10), nullable=False),
        sa.Column("aantal", sa.Integer()),
        sa.Column("namen", sa.String(200)),
        sa.UniqueConstraint("academie_code", "leeftijd", "soort", name="uq_indeling_segment"),
        sa.CheckConstraint("leeftijd IN ('jong', 'oud')", name="ck_indeling_segment_leeftijd"),
        sa.CheckConstraint("soort IN ('speler', 'keeper')", name="ck_indeling_segment_soort"),
    )
    op.create_table(
        "indeling_groep",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code"), nullable=False),
        sa.Column("seizoen", sa.String(10), nullable=False),
        sa.Column("kind_id", sa.Integer(), sa.ForeignKey("kind.id"), nullable=False),
        sa.Column("groep", sa.String(50), nullable=False),
        sa.Column("bijgewerkt_door", sa.String(254)),
        sa.Column("bijgewerkt_op", sa.DateTime(), nullable=False, server_default=sa.func.current_timestamp()),
        sa.UniqueConstraint("academie_code", "seizoen", "kind_id", name="uq_indeling_groep"),
    )


def downgrade() -> None:
    for tabel in ("indeling_groep", "indeling_segment", "indeling_groepsnaam", "indeling_grens",
                  "indeling_weging"):
        op.drop_table(tabel)
