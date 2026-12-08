"""les.lesvrij_id: uitval door een lesvrije periode in een al gefactureerde maand (GRO-121)

Revision ID: 0009
Revises: 0008
Create Date: 2026-12-08
"""
import sqlalchemy as sa
from alembic import op

revision = "0009"
down_revision = "0008"
branch_labels = None
depends_on = None


def upgrade() -> None:
    with op.batch_alter_table("les") as tabel:
        tabel.add_column(sa.Column("lesvrij_id", sa.Integer(), nullable=True))
        tabel.create_index("ix_les_lesvrij_id", ["lesvrij_id"])
        tabel.create_foreign_key("fk_les_lesvrij", "lesvrij", ["lesvrij_id"], ["id"])


def downgrade() -> None:
    with op.batch_alter_table("les") as tabel:
        tabel.drop_constraint("fk_les_lesvrij", type_="foreignkey")
        tabel.drop_index("ix_les_lesvrij_id")
        tabel.drop_column("lesvrij_id")
