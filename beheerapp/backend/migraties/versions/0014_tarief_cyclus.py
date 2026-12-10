"""tarief.vorm cyclus: prijs en afdracht per cyclus (GRO-123)

Revision ID: 0014
Revises: 0013
Create Date: 2026-12-10
"""
from alembic import op

revision = "0014"
down_revision = "0013"
branch_labels = None
depends_on = None


def upgrade() -> None:
    with op.batch_alter_table("tarief") as tabel:
        tabel.drop_constraint("ck_tarief_vorm", type_="check")
        tabel.create_check_constraint("ck_tarief_vorm", "vorm IN ('maand', 'jaar', 'los', 'cyclus')")


def downgrade() -> None:
    op.execute("DELETE FROM tarief WHERE vorm = 'cyclus'")
    with op.batch_alter_table("tarief") as tabel:
        tabel.drop_constraint("ck_tarief_vorm", type_="check")
        tabel.create_check_constraint("ck_tarief_vorm", "vorm IN ('maand', 'jaar', 'los')")
