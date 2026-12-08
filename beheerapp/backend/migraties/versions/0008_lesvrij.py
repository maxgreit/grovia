"""lesvrij: lesvrije periodes per academie of voor alle academies (GRO-122)

Revision ID: 0008
Revises: 0007
Create Date: 2026-12-08
"""
import sqlalchemy as sa
from alembic import op

revision = "0008"
down_revision = "0007"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.create_table(
        "lesvrij",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code")),
        sa.Column("van", sa.Date(), nullable=False),
        sa.Column("tot", sa.Date(), nullable=False),
        sa.Column("omschrijving", sa.String(100), nullable=False),
        sa.CheckConstraint("van <= tot", name="ck_lesvrij_periode"),
    )
    op.create_index("ix_lesvrij_academie_code", "lesvrij", ["academie_code"])


def downgrade() -> None:
    op.drop_index("ix_lesvrij_academie_code", table_name="lesvrij")
    op.drop_table("lesvrij")
