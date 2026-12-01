# Beheerapp Grovia: één container, FastAPI levert /api en de React-build.

# --- 1. Frontend bouwen ---
FROM node:22-slim AS frontend
WORKDIR /bouw
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npm run build

# --- 2. Backend met ODBC Driver 18 voor Azure SQL ---
FROM python:3.12-slim-bookworm
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 ACCEPT_EULA=Y
RUN apt-get update \
 && apt-get install -y --no-install-recommends curl gnupg ca-certificates \
 && curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
 && curl -fsSL https://packages.microsoft.com/config/debian/12/prod.list -o /etc/apt/sources.list.d/mssql-release.list \
 && apt-get update \
 && apt-get install -y --no-install-recommends msodbcsql18 unixodbc \
 && apt-get purge -y curl gnupg && apt-get autoremove -y && rm -rf /var/lib/apt/lists/*

WORKDIR /app/backend
COPY backend/requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY backend/ .
COPY --from=frontend /bouw/dist /app/frontend/dist
COPY entrypoint.sh /app/entrypoint.sh

RUN useradd --create-home --uid 10001 grovia && chmod 755 /app/entrypoint.sh
USER grovia
ENV GROVIA_FRONTEND_MAP=/app/frontend/dist
EXPOSE 8000
ENTRYPOINT ["/app/entrypoint.sh"]
