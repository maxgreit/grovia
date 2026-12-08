"""tarief.vorm: prijs per training per abonnementsvorm (GRO-129, addendum ADR-025)

Revision ID: 0007
Revises: 0006
Create Date: 2026-12-08
"""
import sqlalchemy as sa
from alembic import op

revision = "0007"
down_revision = "0006"
branch_labels = None
depends_on = None


def upgrade() -> None:
    with op.batch_alter_table("tarief") as tabel:
        tabel.add_column(sa.Column("vorm", sa.String(10), nullable=False, server_default="maand"))
        tabel.drop_constraint("uq_tarief_ingang", type_="unique")
        tabel.create_unique_constraint("uq_tarief_ingang", ["academie_code", "soort", "vorm", "geldig_vanaf"])
        tabel.create_check_constraint("ck_tarief_vorm", "vorm IN ('maand', 'jaar', 'los')")


def downgrade() -> None:
    # Vóór 0007 bestond alleen het maandtarief; jaar- en losse tarieven passen niet in de oude sleutel.
    op.execute("DELETE FROM tarief WHERE vorm <> 'maand'")
    with op.batch_alter_table("tarief") as tabel:
        tabel.drop_constraint("ck_tarief_vorm", type_="check")
        tabel.drop_constraint("uq_tarief_ingang", type_="unique")
        tabel.create_unique_constraint("uq_tarief_ingang", ["academie_code", "soort", "geldig_vanaf"])
    if op.get_bind().dialect.name == "mssql":
        op.drop_column("tarief", "vorm", mssql_drop_default=True)
    else:
        with op.batch_alter_table("tarief") as tabel:
            tabel.drop_column("vorm")
