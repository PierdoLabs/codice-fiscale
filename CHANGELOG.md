# Changelog

All notable changes are listed here, in English and Italian. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

Tutte le modifiche rilevanti sono elencate qui, in inglese e in italiano. Il formato segue [Keep a Changelog](https://keepachangelog.com/it-IT/1.1.0/) e il progetto usa il [versionamento semantico](https://semver.org/lang/it/).

## [Unreleased]

## [1.0.3] - 2026-11-30

### Changed / Modificato

- Minimum PHP version lowered from 7.4 to 7.3: the code never needed 7.4, and all tests pass on PHP 7.3.33 with PHPUnit 9.6. The CI now runs on PHP 7.3 too. / Versione minima di PHP abbassata da 7.4 a 7.3: il codice non ha mai richiesto la 7.4 e tutti i test passano su PHP 7.3.33 con PHPUnit 9.6. Ora la CI gira anche su PHP 7.3.

## [1.0.2] - 2026-11-28

### Added / Aggiunto

- English documentation: `README.md` and `docs/ALGORITHM.md` (the Italian versions are now `README.it.md` and `docs/ALGORITHM.it.md`). / Documentazione in inglese: `README.md` e `docs/ALGORITHM.md` (le versioni italiane ora sono `README.it.md` e `docs/ALGORITHM.it.md`).
- Community files: `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `SUPPORT.md`, issue and pull request templates. / File della community: `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `SUPPORT.md`, modelli per issue e pull request.
- Dependabot for GitHub Actions, `.editorconfig`. / Dependabot per GitHub Actions, `.editorconfig`.

### Fixed / Corretto

- CI workflow: YAML syntax and `actions/checkout` v7 (Node.js 24). / Workflow della CI: sintassi YAML e `actions/checkout` v7 (Node.js 24).

## [1.0.1] - 2026-11-28

### Added / Aggiunto

- CI with GitHub Actions on PHP 7.4–8.5. / CI con GitHub Actions su PHP 7.4–8.5.
- `pierdolabs/codice-fiscale-names` in `require-dev`, so the CI also runs the `suggestNames()` test. / `pierdolabs/codice-fiscale-names` in `require-dev`, così la CI esegue anche il test di `suggestNames()`.
- `homepage` and `support` links in `composer.json`. / Link `homepage` e `support` in `composer.json`.

### Fixed / Corretto

- Statistik Austria attribution: the data is used under the terms of use of their website, not CC BY 4.0. / Attribuzione di Statistik Austria: i dati si usano secondo le condizioni d'uso del sito, non con CC BY 4.0.

## [1.0.0] - 2026-11-28

### Added / Aggiunto

- First release: generation, validation and decoding of the fiscal code, including people born abroad, with the ANPR historical register of municipalities and foreign states, strict omocodia handling and `suggestNames()`. / Prima versione: generazione, validazione e decodifica del codice fiscale, anche per i nati all'estero, con l'archivio storico ANPR di comuni e stati esteri, gestione rigorosa dell'omocodia e `suggestNames()`.

[Unreleased]: https://github.com/PierdoLabs/codice-fiscale/compare/v1.0.3...HEAD
[1.0.3]: https://github.com/PierdoLabs/codice-fiscale/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/PierdoLabs/codice-fiscale/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/PierdoLabs/codice-fiscale/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/PierdoLabs/codice-fiscale/releases/tag/v1.0.0
