"""project: voortgang, uren, meerwerk en facturen (GRO-130)

Revision ID: 0005
Revises: 0004
Create Date: 2026-12-02
"""
import sqlalchemy as sa
from alembic import op

revision = "0005"
down_revision = "0004"
branch_labels = None
depends_on = None


def _nu():
    return sa.func.current_timestamp()


def upgrade() -> None:
    op.create_table(
        "project",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("nummer", sa.Integer(), nullable=False),
        sa.Column("naam", sa.String(100), nullable=False),
        sa.Column("basis_minuten", sa.Integer(), nullable=False),
        sa.Column("uurtarief_cent", sa.Integer(), nullable=False),
        sa.UniqueConstraint("nummer"),
    )

    op.create_table(
        "project_onderdeel",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("project_id", sa.Integer(), sa.ForeignKey("project.id"), nullable=False),
        sa.Column("code", sa.String(10), nullable=False),
        sa.Column("volgorde", sa.Integer(), nullable=False),
        sa.Column("omschrijving", sa.String(500), nullable=False),
        sa.Column("status", sa.String(10), nullable=False, server_default="open"),
        sa.UniqueConstraint("project_id", "code", name="uq_onderdeel_code"),
        sa.CheckConstraint("status IN ('open', 'bezig', 'klaar')", name="ck_onderdeel_status"),
    )

    op.create_table(
        "meerwerk",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("project_id", sa.Integer(), sa.ForeignKey("project.id"), nullable=False),
        sa.Column("titel", sa.String(200), nullable=False),
        sa.Column("omschrijving", sa.String(2000)),
        sa.Column("geschat_minuten", sa.Integer(), nullable=False),
        sa.Column("status", sa.String(12), nullable=False, server_default="voorgesteld"),
        sa.Column("besloten_door", sa.String(254)),
        sa.Column("besloten_op", sa.DateTime()),
        sa.Column("aangemaakt_op", sa.DateTime(), nullable=False, server_default=_nu()),
        sa.CheckConstraint(
            "status IN ('voorgesteld', 'akkoord', 'afgewezen', 'klaar')", name="ck_meerwerk_status"
        ),
    )

    op.create_table(
        "urenregel",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("project_id", sa.Integer(), sa.ForeignKey("project.id"), nullable=False),
        sa.Column("meerwerk_id", sa.Integer(), sa.ForeignKey("meerwerk.id")),
        sa.Column("datum", sa.Date(), nullable=False),
        sa.Column("minuten", sa.Integer(), nullable=False),
        sa.Column("omschrijving", sa.String(500), nullable=False),
        sa.Column("ticket", sa.String(20)),
        sa.Column("akkoord_status", sa.String(12)),
        sa.Column("besloten_door", sa.String(254)),
        sa.Column("besloten_op", sa.DateTime()),
        sa.Column("aangemaakt_op", sa.DateTime(), nullable=False, server_default=_nu()),
        sa.CheckConstraint("minuten > 0", name="ck_urenregel_minuten"),
        sa.CheckConstraint(
            "akkoord_status IS NULL OR akkoord_status IN ('ter_akkoord', 'akkoord', 'afgewezen')",
            name="ck_urenregel_akkoord",
        ),
    )
    op.create_index("ix_urenregel_project_id", "urenregel", ["project_id"])

    op.create_table(
        "factuur",
        sa.Column("id", sa.Integer(), primary_key=True, autoincrement=True),
        sa.Column("nummer", sa.String(50), nullable=False),
        sa.Column("datum", sa.Date(), nullable=False),
        sa.Column("project_id", sa.Integer(), sa.ForeignKey("project.id")),
        sa.Column("bedrag_cent", sa.Integer(), nullable=False),
        sa.Column("minuten", sa.Integer(), nullable=False),
        sa.Column("aangemaakt_op", sa.DateTime(), nullable=False, server_default=_nu()),
        sa.UniqueConstraint("nummer"),
        sa.CheckConstraint("bedrag_cent >= 0 AND minuten >= 0", name="ck_factuur_bedragen"),
    )


def downgrade() -> None:
    op.drop_table("factuur")
    op.drop_table("urenregel")
    op.drop_table("meerwerk")
    op.drop_table("project_onderdeel")
    op.drop_table("project")
