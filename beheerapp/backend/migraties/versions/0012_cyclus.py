"""cyclus: trainingscycli per academie en seizoen, voor de teamindeling (GRO-114)

Revision ID: 0012
Revises: 0011
Create Date: 2026-12-10
"""
import sqlalchemy as sa
from alembic import op

revision = "0012"
down_revision = "0011"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.create_table(
        "cyclus",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code"), nullable=False),
        sa.Column("seizoen", sa.String(10), nullable=False),
        sa.Column("code", sa.String(2), nullable=False),
        sa.Column("van", sa.Date(), nullable=False),
        sa.Column("tot", sa.Date(), nullable=False),
        sa.UniqueConstraint("academie_code", "seizoen", "code", name="uq_cyclus_academie_seizoen_code"),
        sa.CheckConstraint("code IN ('C1', 'C2', 'C3', 'C4')", name="ck_cyclus_code"),
        sa.CheckConstraint("van <= tot", name="ck_cyclus_periode"),
    )


def downgrade() -> None:
    op.drop_table("cyclus")
