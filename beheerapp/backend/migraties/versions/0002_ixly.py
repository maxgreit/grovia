"""ixly: kandidaten, taken en scores gespiegeld uit de Functions en de Sheet (GRO-126)

Revision ID: 0002
Revises: 0001
Create Date: 2026-12-02
"""
import sqlalchemy as sa
from alembic import op

revision = "0002"
down_revision = "0001"
branch_labels = None
depends_on = None

SCHALEN = (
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


def _nu():
    return sa.func.current_timestamp()


def upgrade() -> None:
    op.create_table(
        "ixly_kandidaat",
        sa.Column("order_id", sa.Integer(), primary_key=True, autoincrement=False),
        sa.Column("candidate_uuid", sa.String(64)),
        sa.Column("school_code", sa.String(10)),
        sa.Column("af", sa.Boolean(), nullable=False, server_default=sa.false()),
        sa.Column("afgerond_op", sa.Date()),
        sa.Column("aangemaakt_op", sa.DateTime(), nullable=False, server_default=_nu()),
        sa.Column("bijgewerkt_op", sa.DateTime(), nullable=False, server_default=_nu()),
    )

    op.create_table(
        "ixly_taak",
        sa.Column("assignment_uuid", sa.String(64), primary_key=True),
        sa.Column("order_id", sa.Integer(), nullable=False),
        sa.Column("naam", sa.String(100), nullable=False),
        sa.Column("status", sa.String(50)),
        sa.Column("afgerond_op", sa.DateTime()),
        sa.Column("bijgewerkt_op", sa.DateTime(), nullable=False, server_default=_nu()),
    )
    op.create_index("ix_ixly_taak_order_id", "ixly_taak", ["order_id"])

    op.create_table(
        "ixly_score",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("order_id", sa.Integer()),
        sa.Column("seizoen", sa.String(20)),
        sa.Column("naam_slug", sa.String(200)),
        *[sa.Column(schaal, sa.Float()) for schaal in SCHALEN],
        sa.Column("levels_voltooid", sa.Integer()),
        sa.Column("levels_perfect", sa.Integer()),
        sa.Column("bron", sa.String(20), nullable=False),
        sa.Column("opgehaald_op", sa.DateTime(), nullable=False, server_default=_nu()),
        sa.CheckConstraint("bron IN ('api', 'handmatig', 'import')", name="ck_ixly_score_bron"),
    )
    # Uniek waar gevuld: API-rijen per order, import-rijen per seizoen en naam-slug.
    op.create_index(
        "ux_ixly_score_order",
        "ixly_score",
        ["order_id"],
        unique=True,
        mssql_where=sa.text("order_id IS NOT NULL"),
        sqlite_where=sa.text("order_id IS NOT NULL"),
    )
    op.create_index(
        "ux_ixly_score_seizoen_slug",
        "ixly_score",
        ["seizoen", "naam_slug"],
        unique=True,
        mssql_where=sa.text("seizoen IS NOT NULL AND naam_slug IS NOT NULL"),
        sqlite_where=sa.text("seizoen IS NOT NULL AND naam_slug IS NOT NULL"),
    )


def downgrade() -> None:
    op.drop_table("ixly_score")
    op.drop_table("ixly_taak")
    op.drop_table("ixly_kandidaat")
