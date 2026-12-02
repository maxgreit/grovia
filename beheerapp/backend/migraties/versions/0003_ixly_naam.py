"""ixly: naam van het kind bij kandidaat en score, tot er een kind-tabel is (GRO-128)

Revision ID: 0003
Revises: 0002
Create Date: 2026-12-02
"""
import sqlalchemy as sa
from alembic import op

revision = "0003"
down_revision = "0002"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.add_column("ixly_kandidaat", sa.Column("naam_kind", sa.String(200)))
    op.add_column("ixly_score", sa.Column("naam_kind", sa.String(200)))


def downgrade() -> None:
    with op.batch_alter_table("ixly_score") as tabel:
        tabel.drop_column("naam_kind")
    with op.batch_alter_table("ixly_kandidaat") as tabel:
        tabel.drop_column("naam_kind")
