"""project.zichtbaar: verborgen projecten voor werk van een later project (GRO-130)

Revision ID: 0006
Revises: 0005
Create Date: 2026-12-02
"""
import sqlalchemy as sa
from alembic import op

revision = "0006"
down_revision = "0005"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.add_column("project", sa.Column("zichtbaar", sa.Boolean(), nullable=False, server_default=sa.true()))


def downgrade() -> None:
    if op.get_bind().dialect.name == "mssql":
        # SQL Server laat een kolom met een default pas los als die constraint eerst weg is.
        op.drop_column("project", "zichtbaar", mssql_drop_default=True)
    else:
        with op.batch_alter_table("project") as tabel:
            tabel.drop_column("zichtbaar")
