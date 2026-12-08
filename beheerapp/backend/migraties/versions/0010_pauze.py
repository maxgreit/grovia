"""pauze: pauzeaanvragen van ouders, beslist door Grovia (GRO-112)

Revision ID: 0010
Revises: 0009
Create Date: 2026-12-08
"""

import sqlalchemy as sa
from alembic import op

revision = "0010"
down_revision = "0009"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.create_table(
        "pauze",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("woo_abonnement_id", sa.Integer(), nullable=False),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code"), nullable=False),
        sa.Column("kind_naam", sa.String(200), nullable=False),
        sa.Column("ouder_email", sa.String(254), nullable=False),
        sa.Column("reden", sa.String(20), nullable=False),
        sa.Column("toelichting", sa.String(1000)),
        sa.Column("van", sa.Date(), nullable=False),
        sa.Column("weken", sa.Integer(), nullable=False),
        sa.Column("tot", sa.Date(), nullable=False),
        sa.Column("status", sa.String(20), nullable=False),
        sa.Column("besluit_toelichting", sa.String(500)),
        sa.Column(
            "aangevraagd_op", sa.DateTime(), nullable=False, server_default=sa.func.current_timestamp()
        ),
        sa.Column("besloten_op", sa.DateTime()),
        sa.Column("besloten_door", sa.String(254)),
        sa.CheckConstraint("weken BETWEEN 1 AND 13", name="ck_pauze_weken"),
        sa.CheckConstraint("reden IN ('blessure', 'omstandigheden', 'anders')", name="ck_pauze_reden"),
        sa.CheckConstraint("status IN ('aangevraagd', 'goedgekeurd', 'afgewezen')", name="ck_pauze_status"),
    )
    op.create_index("ix_pauze_woo_abonnement_id", "pauze", ["woo_abonnement_id"])


def downgrade() -> None:
    op.drop_index("ix_pauze_woo_abonnement_id", table_name="pauze")
    op.drop_table("pauze")
