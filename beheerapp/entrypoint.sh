#!/bin/sh
# Eerst migreren; mislukt dat, dan start de app niet en houdt Azure de vorige revisie aan.
set -e
cd /app/backend
alembic upgrade head
exec uvicorn app.main:maak_app --factory --host 0.0.0.0 --port 8000 --proxy-headers --forwarded-allow-ips='*'
