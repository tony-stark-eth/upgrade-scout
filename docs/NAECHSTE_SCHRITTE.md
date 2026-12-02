# Nächste Schritte (upgrade-scout)

Auftrag (2026-12-02): Open-Source-Werkzeug planen und bauen, das ein fremdes Legacy-PHP-Projekt
beim ersten Kontakt prüft und den Einstieg in die Modernisierung vorbereitet.

## Vorgaben von Kevin (2026-12-02)

- Werkzeuge beim ersten Kontakt: PHPStan, Rector, phpat, Psalm Taint, ShipMonk-Werkzeuge.
- Feste Muster erkennen und nach und nach durch Symfony-Komponenten ablösen.
- Zwei Zonen mit gleichem Namespace: `src/app` (Legacy) und `src/app2026` (neu).
- Unit-Tests für die Legacy-Zone sind meist sinnlos. Nur neuer Code bekommt Unit-Tests,
  geprüft mit Infection.
- Refactoring immer mit KI, mindestens Opus 5.5, erst Plan, dann Umsetzung.
- Merge Requests höchstens 50 geänderte Dateien, Commits einzeln prüfbar.
- Quality Gate für Legacy sind E2E-Tests. Eine KI mit Zugriff auf Code und Browser schreibt
  Szenario-Daten, die der Mensch prüft, der sonst von Hand testet.
- PHPStan: Legacy-Zone moderates Level mit Baseline. Neue Zone max mit Bleeding Edge und den
  Regeln von Tomas Votruba (Rector, Symplify) und ShipMonk.

## Stand

- `scan`: 7 Prüfungen, Bericht als Markdown und JSON. Läuft im Container ohne Netz, Projekt
  nur lesend.
- `init`: Zwei-Zonen-Kit aus `resources/kit/`. An einem Testprojekt (`var/kitcheck`, nicht im
  Repo) wirklich ausgeführt: beide PHPStan-Konfigurationen, Zonen-Regel (phpat), Rector, ECS,
  PHPUnit, Infection, beide Gate-Skripte und der E2E-Runner im echten Browser.
- Werkzeuge liegen je in einem eigenen Composer-Projekt unter `tools/`. Grund: PHPStan nimmt
  sonst die Abhängigkeiten des Scanners als Quelle für Klassen des geprüften Projekts.
- Image läuft auf PHP 8.5 (`PHP_VERSION` als Build-Argument).
- Geprüft am 2026-12-02: `make qa` grün (ECS, PHPStan max, Rector, 159 Tests), `make e2e` grün,
  Scan von `~/Projects/news-aggregator` mit allen 7 Prüfungen in 19 Sekunden.
- Bekannte Schwäche: Die Abhängigkeitsprüfung meldet Symfony-Bundles als ungenutzt.
- Öffentlich seit 2026-12-02: https://github.com/tony-stark-eth/upgrade-scout (Freigabe von Kevin).
  Noch ohne CI für das Repo selbst und ohne Image in einer Registry.

## Offen, nach Wert sortiert

1. Framework-Wissen für den Scan: `phpstan-symfony`/`phpstan-doctrine` und das
   Psalm-Symfony-Plugin zuschalten, wenn das Projekt Symfony nutzt. Ohne sie fehlen
   Taint-Quellen aus Request-Objekten.
2. `composer outdated` und `composer audit` als Prüfung mit Netz (eigener Schalter, da der
   Scan sonst ohne Netz läuft). Dazu `composer why-not php <ziel>` für blockierende Pakete.
3. Upgrade-Pfad im Bericht: Schritte PHP und Symfony (z. B. 4.4, 5.4, 6.4, 7.4) mit den
   Paketen, die jeden Schritt blockieren.
4. phpat im Scan: generische Schichtregeln (Entity hängt nicht von Controller ab) als Zahl.
5. Projekte ohne `vendor/`: Kopie anlegen und dort `composer install --no-scripts` ausführen.
6. HTML-Bericht.
7. Veröffentlichung: Docker-Image in einer Registry, damit kein Klonen nötig ist.

## Arbeitsweise

- Auf dem Host gibt es kein PHP. Alles läuft über `make` in Docker.
- `make qa` vor jedem Stand, `make e2e` nach Änderungen an Prüfungen oder Kit.
- Änderungen am Kit immer an `var/kitcheck` gegenprüfen (Kit erzeugen, Gates dort ausführen).
