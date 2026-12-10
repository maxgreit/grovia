"""abonnement, abonnement_gebeurtenis, betaling, inschrijving en kind.wp_uuid: koppeling met WooCommerce (GRO-117)

Revision ID: 0011
Revises: 0010
Create Date: 2026-12-10
"""

import sqlalchemy as sa
from alembic import op

# Vaste kopie: een migratie mag niet meebewegen met latere wijzigingen in app.modellen.
ABONNEMENTSTATUSSEN = ("pending", "active", "on-hold", "pending-cancel", "cancelled", "expired")
ABONNEMENTVORMEN = ("maand", "jaar")
TARIEFSOORTEN = ("speler", "keeper")
GEBEURTENISSOORTEN = (
    "aangemaakt",
    "gestart",
    "wacht_op_betaling",
    "hervat",
    "opgezegd",
    "opzegging_ingetrokken",
    "geannuleerd",
    "verlopen",
    "verlengd",
    "mislukt",
    "gepauzeerd",
)
GEBEURTENISDOOR = ("ouder", "grovia", "systeem")
BETAALSTATUSSEN = (
    "pending",
    "processing",
    "on-hold",
    "completed",
    "cancelled",
    "refunded",
    "failed",
    "checkout-draft",
)
BETAALSOORTEN = ("start", "verlenging")


def _in(kolom: str, waarden: tuple[str, ...]) -> str:
    return f"{kolom} IN ({', '.join(repr(w) for w in waarden)})"


revision = "0011"
down_revision = "0010"
branch_labels = None
depends_on = None


def _nu():
    return sa.func.current_timestamp()


def _uniek_waar_gevuld(naam: str, tabel: str, kolom: str) -> None:
    op.create_index(
        naam,
        tabel,
        [kolom],
        unique=True,
        mssql_where=sa.text(f"{kolom} IS NOT NULL"),
        sqlite_where=sa.text(f"{kolom} IS NOT NULL"),
    )


def upgrade() -> None:
    with op.batch_alter_table("kind") as tabel:
        tabel.add_column(sa.Column("wp_uuid", sa.String(36), nullable=True))
    _uniek_waar_gevuld("ux_kind_wp_uuid", "kind", "wp_uuid")

    op.create_table(
        "abonnement",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("woo_abonnement_id", sa.Integer()),
        sa.Column("kind_id", sa.Integer(), sa.ForeignKey("kind.id"), nullable=False),
        sa.Column("ouder_id", sa.Integer(), sa.ForeignKey("ouder.id"), nullable=False),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code"), nullable=False),
        sa.Column("soort", sa.String(10), nullable=False),
        sa.Column("vorm", sa.String(10), nullable=False),
        sa.Column("status", sa.String(20), nullable=False),
        sa.Column("start_op", sa.Date(), nullable=False),
        sa.Column("volgende_betaling_op", sa.Date()),
        sa.Column("eind_op", sa.Date()),
        sa.Column("woo_gewijzigd_op", sa.DateTime()),
        sa.Column("aangemaakt_op", sa.DateTime(), nullable=False, server_default=_nu()),
        sa.Column("bijgewerkt_op", sa.DateTime(), nullable=False, server_default=_nu()),
        sa.CheckConstraint(_in("status", ABONNEMENTSTATUSSEN), name="ck_abonnement_status"),
        sa.CheckConstraint(_in("vorm", ABONNEMENTVORMEN), name="ck_abonnement_vorm"),
        sa.CheckConstraint(_in("soort", TARIEFSOORTEN), name="ck_abonnement_soort"),
    )
    _uniek_waar_gevuld("ux_abonnement_woo_abonnement_id", "abonnement", "woo_abonnement_id")
    op.create_index("ix_abonnement_kind_status", "abonnement", ["kind_id", "status"])
    op.create_index("ix_abonnement_ouder_id", "abonnement", ["ouder_id"])

    op.create_table(
        "abonnement_gebeurtenis",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("abonnement_id", sa.Integer(), sa.ForeignKey("abonnement.id"), nullable=False),
        sa.Column("moment", sa.DateTime(), nullable=False),
        sa.Column("soort", sa.String(30), nullable=False),
        sa.Column("door", sa.String(10), nullable=False),
        sa.Column("van_status", sa.String(20)),
        sa.Column("naar_status", sa.String(20)),
        sa.Column("tot_op", sa.Date()),
        sa.Column("reden", sa.String(500)),
        sa.CheckConstraint(_in("soort", GEBEURTENISSOORTEN), name="ck_abonnement_gebeurtenis_soort"),
        sa.CheckConstraint(_in("door", GEBEURTENISDOOR), name="ck_abonnement_gebeurtenis_door"),
    )
    op.create_index("ix_abonnement_gebeurtenis_moment", "abonnement_gebeurtenis", ["abonnement_id", "moment"])

    op.create_table(
        "betaling",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("woo_order_id", sa.Integer()),
        sa.Column("abonnement_id", sa.Integer(), sa.ForeignKey("abonnement.id"), nullable=False),
        sa.Column("soort", sa.String(10), nullable=False),
        sa.Column("bedrag_cent", sa.Integer(), nullable=False),
        sa.Column("korting_cent", sa.Integer(), nullable=False),
        sa.Column("status", sa.String(20), nullable=False),
        sa.Column("besteld_op", sa.DateTime(), nullable=False),
        sa.Column("betaald_op", sa.DateTime()),
        sa.CheckConstraint(_in("status", BETAALSTATUSSEN), name="ck_betaling_status"),
        sa.CheckConstraint(_in("soort", BETAALSOORTEN), name="ck_betaling_soort"),
    )
    _uniek_waar_gevuld("ux_betaling_woo_order_id", "betaling", "woo_order_id")
    op.create_index("ix_betaling_abonnement_id", "betaling", ["abonnement_id"])

    op.create_table(
        "inschrijving",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("woo_order_id", sa.Integer(), nullable=False),
        sa.Column("woo_regel_id", sa.Integer(), nullable=False),
        sa.Column("ouder_id", sa.Integer(), sa.ForeignKey("ouder.id"), nullable=False),
        sa.Column("kind_id", sa.Integer(), sa.ForeignKey("kind.id")),
        sa.Column("academie_code", sa.String(10), sa.ForeignKey("academie.code")),
        sa.Column("product", sa.String(200), nullable=False),
        sa.Column("inschrijving", sa.String(100)),
        sa.Column("soort", sa.String(10)),
        sa.Column("bedrag_cent", sa.Integer(), nullable=False),
        sa.Column("status", sa.String(20), nullable=False),
        sa.Column("besteld_op", sa.DateTime(), nullable=False),
        sa.Column("betaald_op", sa.DateTime()),
        sa.Column("woo_gewijzigd_op", sa.DateTime()),
        sa.UniqueConstraint("woo_regel_id", name="uq_inschrijving_woo_regel_id"),
        sa.CheckConstraint(_in("status", BETAALSTATUSSEN), name="ck_inschrijving_status"),
        sa.CheckConstraint(f"soort IS NULL OR {_in('soort', TARIEFSOORTEN)}", name="ck_inschrijving_soort"),
    )
    op.create_index("ix_inschrijving_woo_order_id", "inschrijving", ["woo_order_id"])
    op.create_index("ix_inschrijving_ouder_id", "inschrijving", ["ouder_id"])
    op.create_index("ix_inschrijving_kind_id", "inschrijving", ["kind_id"])

    with op.batch_alter_table("pauze") as tabel:
        tabel.add_column(sa.Column("abonnement_id", sa.Integer(), nullable=True))
        tabel.create_index("ix_pauze_abonnement_id", ["abonnement_id"])
        tabel.create_foreign_key("fk_pauze_abonnement", "abonnement", ["abonnement_id"], ["id"])


def downgrade() -> None:
    with op.batch_alter_table("pauze") as tabel:
        tabel.drop_constraint("fk_pauze_abonnement", type_="foreignkey")
        tabel.drop_index("ix_pauze_abonnement_id")
        tabel.drop_column("abonnement_id")
    op.drop_index("ix_inschrijving_kind_id", table_name="inschrijving")
    op.drop_index("ix_inschrijving_ouder_id", table_name="inschrijving")
    op.drop_index("ix_inschrijving_woo_order_id", table_name="inschrijving")
    op.drop_table("inschrijving")
    op.drop_index("ix_betaling_abonnement_id", table_name="betaling")
    op.drop_index("ux_betaling_woo_order_id", table_name="betaling")
    op.drop_table("betaling")
    op.drop_index("ix_abonnement_gebeurtenis_moment", table_name="abonnement_gebeurtenis")
    op.drop_table("abonnement_gebeurtenis")
    op.drop_index("ix_abonnement_ouder_id", table_name="abonnement")
    op.drop_index("ix_abonnement_kind_status", table_name="abonnement")
    op.drop_index("ux_abonnement_woo_abonnement_id", table_name="abonnement")
    op.drop_table("abonnement")
    op.drop_index("ux_kind_wp_uuid", table_name="kind")
    with op.batch_alter_table("kind") as tabel:
        tabel.drop_column("wp_uuid")
