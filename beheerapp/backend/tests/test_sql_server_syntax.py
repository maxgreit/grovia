"""SQL Server kent geen `IS 0` / `IS 1`: `.is_(True)` en `.is_(False)` geven daar een syntaxfout (500).

De tests draaien op SQLite, waar het wel werkt; deze test vangt het patroon in de broncode.
Gebruik `kolom == true()` of `kolom == false()` (sqlalchemy), dat wordt `= 1` / `= 0`.
"""

import re
from pathlib import Path

APP = Path(__file__).resolve().parent.parent / "app"
PATROON = re.compile(r"\.is_(?:not)?\(\s*(?:True|False)\s*\)")


def test_geen_is_true_of_false():
    fout = [
        f"{pad.name}:{nr}: {regel.strip()}"
        for pad in sorted(APP.rglob("*.py"))
        for nr, regel in enumerate(pad.read_text(encoding="utf-8").splitlines(), 1)
        if PATROON.search(regel)
    ]
    assert not fout, "Werkt niet op SQL Server, gebruik == true()/false():\n" + "\n".join(fout)
