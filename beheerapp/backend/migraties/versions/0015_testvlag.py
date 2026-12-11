"""Testvlag op de gegevens uit WordPress (GRO-144)

test.grovia.nl en grovia.nl sturen naar dezelfde beheerapp. Wat van test komt, krijgt `test = 1`.
test.grovia.nl is een kopie van live, dus klant-, abonnement- en ordernummers en kind-uuid's kunnen op
beide sites gelijk zijn: de unieke sleutels gelden daarom per omgeving (test, woo-id).

Alles wat er vóór deze migratie staat, komt van test.grovia.nl: live stuurde nog niets (plugin 0.14 staat
alleen op test). De migratie markeert die rijen als test (aanname, ADR-039).

Revision ID: 0015
Revises: 0014
Create Date: 2026-12-11
"""
import sqlalchemy as sa
from alembic import op

revision = "0015"
down_revision = "0014"
branch_labels = None
depends_on = None

TABELLEN = ("ouder", "kind", "abonnement", "betaling", "inschrijving", "pauze")

# (index, tabel, kolom): uniek waar gevuld, nu per omgeving.
UNIEK = (
    ("ux_ouder_woo_klant_id", "ouder", "woo_klant_id"),
    ("ux_kind_wp_uuid", "kind", "wp_uuid"),
    ("ux_abonnement_woo_abonnement_id", "abonnement", "woo_abonnement_id"),
    ("ux_betaling_woo_order_id", "betaling", "woo_order_id"),
)


def _uniek(naam: str, tabel: str, kolommen: list[str], kolom: str) -> None:
    op.create_index(
        naam,
        tabel,
        kolommen,
        unique=True,
        mssql_where=sa.text(f"{kolom} IS NOT NULL"),
        sqlite_where=sa.text(f"{kolom} IS NOT NULL"),
    )


def upgrade() -> None:
    for tabel in TABELLEN:
        op.add_column(tabel, sa.Column("test", sa.Boolean(), nullable=False, server_default=sa.false()))
        op.execute(sa.text(f"UPDATE {tabel} SET test = 1"))

    for naam, tabel, kolom in UNIEK:
        op.drop_index(naam, table_name=tabel)
        _uniek(naam, tabel, ["test", kolom], kolom)
    with op.batch_alter_table("inschrijving") as tabel:
        tabel.drop_constraint("uq_inschrijving_woo_regel_id", type_="unique")
        tabel.create_unique_constraint("uq_inschrijving_woo_regel_id", ["test", "woo_regel_id"])


def downgrade() -> None:
    # Terug naar één omgeving: testrijen met hetzelfde nummer als een echte rij botsen dan. Verwijder eerst
    # de testgegevens (python -m app.beheer verwijder-testdata) als er ook live gegevens staan.
    with op.batch_alter_table("inschrijving") as tabel:
        tabel.drop_constraint("uq_inschrijving_woo_regel_id", type_="unique")
        tabel.create_unique_constraint("uq_inschrijving_woo_regel_id", ["woo_regel_id"])
    for naam, tabel, kolom in UNIEK:
        op.drop_index(naam, table_name=tabel)
        _uniek(naam, tabel, [kolom], kolom)

    for tabel in TABELLEN:
        if op.get_bind().dialect.name == "mssql":
            # SQL Server laat een kolom met een default pas los als die constraint eerst weg is.
            op.drop_column(tabel, "test", mssql_drop_default=True)
        else:
            with op.batch_alter_table(tabel) as batch:
                batch.drop_column("test")
