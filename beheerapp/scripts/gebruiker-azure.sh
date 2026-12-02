#!/usr/bin/env bash
# Gebruiker van de beheerapp toevoegen, bijwerken of uitzetten, in de database in Azure.
#
#   beheerapp/scripts/gebruiker-azure.sh berry@voorbeeld.nl "Berry" beheerder
#   beheerapp/scripts/gebruiker-azure.sh --uitzetten berry@voorbeeld.nl
#   beheerapp/scripts/gebruiker-azure.sh --startdata 2627     (academies en maanden, GRO-127)
#   beheerapp/scripts/gebruiker-azure.sh --projectdata        (projecten en scope, GRO-130)
#
# Vereist: Docker, en de Azure CLI ingelogd op de Greit-tenant als Entra-beheerder van de SQL-server.
# Opent de firewall van de SQL-server even voor dit IP-adres en sluit hem daarna weer.
# Gebruikt het image dat nu in de Container App draait (of $IMAGE als die gezet is).
# Staat de Azure CLI op een ander abonnement, zet dan ABONNEMENT="greit abonnement": elk
# az-commando krijgt dat mee, zonder het standaardabonnement van de CLI te wijzigen.
set -euo pipefail

az() { command az "$@" ${ABONNEMENT:+--subscription "$ABONNEMENT"}; }

RG=grovia-beheer
APP=grovia-beheer

if [ "${1:-}" = "--uitzetten" ] && [ $# -eq 2 ]; then
  ARGS=(gebruiker-uitzetten "$2")
elif [ "${1:-}" = "--startdata" ] && [ $# -eq 2 ]; then
  ARGS=(startdata "$2")
elif [ "${1:-}" = "--projectdata" ] && [ $# -eq 1 ]; then
  ARGS=(projectdata)
elif [ $# -eq 3 ]; then
  ARGS=(gebruiker-toevoegen "$1" "$2" "$3")
else
  sed -n '2,8p' "$0"; exit 2
fi

SQLSERVER=$(az sql server list -g "$RG" --query "[0].name" -o tsv)
DATABASE=$(az sql db list -g "$RG" -s "$SQLSERVER" --query "[?name!='master'].name | [0]" -o tsv)
REGISTER=$(az acr list -g "$RG" --query "[0].name" -o tsv)
IMAGE=${IMAGE:-$(az containerapp show -n "$APP" -g "$RG" --query "properties.template.containers[0].image" -o tsv)}

REGEL="tijdelijk-beheer-$(date +%s)"
MIJN_IP=$(curl -fsS https://api.ipify.org)
az sql server firewall-rule create -g "$RG" -s "$SQLSERVER" -n "$REGEL" \
  --start-ip-address "$MIJN_IP" --end-ip-address "$MIJN_IP" -o none
trap 'az sql server firewall-rule delete -g "$RG" -s "$SQLSERVER" -n "$REGEL" -o none && echo "firewall weer dicht"' EXIT

case "$IMAGE" in *.azurecr.io/*) az acr login -n "$REGISTER" >/dev/null ;; esac
TOKEN=$(az account get-access-token --resource https://database.windows.net/ --query accessToken -o tsv)

docker run --rm --platform linux/amd64 --entrypoint python \
  -e GROVIA_OMGEVING=ontwikkeling \
  -e GROVIA_SQL_SERVER="$SQLSERVER.database.windows.net" \
  -e GROVIA_SQL_DATABASE="$DATABASE" \
  -e GROVIA_SQL_TOEGANGSTOKEN="$TOKEN" \
  "$IMAGE" -m app.beheer "${ARGS[@]}"
