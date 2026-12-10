#!/usr/bin/env bash
# Bootstrap voor de Finn it-plugins (ADR-020). Staat in elke repo als .claude/hooks/finnit-plugins.sh
# en draait als SessionStart-hook vanuit .claude/settings.json van die repo.
#
# Alleen in de cloud (CLAUDE_CODE_REMOTE=true): een cloudomgeving installeert de plugins uit
# .claude/settings.json niet vanzelf. Dit script installeert ze, en zet omdat plugins pas bij
# de volgende start laden, deze sessie de regels en de skill-paden zelf in de context.
# Lokaal doet het niets: daar installeer je de plugins één keer met /plugin install.
# Bron: plugins/werkwijze/bootstrap/finnit-plugins.sh in git-finnit/claude. Niet hier aanpassen.
# Het setupscript van de cloudomgeving (cloud-setup.sh) roept hem ook aan vanuit ~/.claude/settings.json,
# met CLAUDE_PROJECT_DIR=$HOME, zodat hij de plugins uit de gebruikersinstellingen leest.

[ "${CLAUDE_CODE_REMOTE:-}" = "true" ] || exit 0
command -v claude >/dev/null 2>&1 || exit 0

# Draaien de hook van de repo en die uit ~/.claude/settings.json tegelijk, dan doet er één het werk.
slot="${TMPDIR:-/tmp}/finnit-plugins.lock"
find "$slot" -maxdepth 0 -mmin +5 -exec rmdir {} \; 2>/dev/null
mkdir "$slot" 2>/dev/null || exit 0
trap 'rmdir "$slot" 2>/dev/null' EXIT

repo="${CLAUDE_PROJECT_DIR:-$(pwd)}"
instellingen="$repo/.claude/settings.json"
[ -f "$instellingen" ] || exit 0
config="${CLAUDE_CONFIG_DIR:-$HOME/.claude}"
cache="$config/plugins/cache/finnit"

# Welke plugins legt de repo vast? ("naam@finnit": true)
plugins=$(grep -o '"[a-z-]*@finnit"[[:space:]]*:[[:space:]]*true' "$instellingen" | sed 's/"\([a-z-]*\)@finnit".*/\1/')
[ -n "$plugins" ] || exit 0

al_geladen=1
for p in $plugins; do
  ls -d "$cache/$p"/*/ >/dev/null 2>&1 || al_geladen=0
done
# Waren ze er al bij de start (setupscript of eerdere sessie), dan laden ze vanzelf.
[ "$al_geladen" = "1" ] && exit 0

export CLAUDE_CODE_PLUGIN_PREFER_HTTPS=1
log="$(mktemp)"
# GitHub-toegang kan bij de start nog even ontbreken: tot drie pogingen, met pauze.
for poging in 1 2 3; do
  {
    echo "== poging $poging"
    claude plugin marketplace list 2>/dev/null | grep -q finnit || claude plugin marketplace add git-finnit/claude
    for p in $plugins; do claude plugin install "$p@finnit"; done
  } >>"$log" 2>&1
  klaar=1
  for p in $plugins; do ls -d "$cache/$p"/*/ >/dev/null 2>&1 || klaar=0; done
  [ "$klaar" = "1" ] && break
  [ "$poging" -lt 3 ] && sleep $((poging * 10))
done

echo "# Finn it-plugins (bootstrap)"
echo
mislukt=""
for p in $plugins; do
  ls -d "$cache/$p"/*/ >/dev/null 2>&1 || mislukt="$mislukt $p"
done
if [ -n "$mislukt" ]; then
  echo "Installeren van de plugins is mislukt voor:$mislukt. Kopieer nooit .claude/ of de werkwijze uit een andere repo. Meld dit aan de gebruiker: is git-finnit/claude aan het project gekoppeld? Laatste regels van de installatie:"
  echo '```'; tail -5 "$log"; echo '```'
  rm -f "$log"; exit 0
fi
rm -f "$log"

echo "De plugins ($(echo $plugins | tr '\n' ' ')) zijn net geïnstalleerd en laden pas bij de volgende sessie. Deze sessie:"
echo "- Een skill \`<plugin>:<skill>\` (bv. \`werkwijze:handoff\`, \`coding:sessie\`) roep je niet via de Skill-tool aan: lees en volg het bestand \`<pad>/skills/<skill>/SKILL.md\`, met als pad:"
for p in $plugins; do
  pad=$(ls -d "$cache/$p"/*/ | sort | tail -1); pad="${pad%/}"
  echo "  - $p: \`$pad\`"
done
echo "- \`\${CLAUDE_PLUGIN_ROOT}\` in zo'n bestand is dat pad. De .env-blokkade van werkwijze is deze sessie niet actief: lees nooit .env-bestanden."
echo
for p in $plugins; do
  pad=$(ls -d "$cache/$p"/*/ | sort | tail -1); pad="${pad%/}"
  case "$p" in
    werkwijze) CLAUDE_PLUGIN_ROOT="$pad" bash "$pad/scripts/sessie-regels.sh" ;;
    bi) CLAUDE_PLUGIN_ROOT="$pad" bash "$pad/scripts/klant-repo-regel.sh" ;;
  esac
done
exit 0
