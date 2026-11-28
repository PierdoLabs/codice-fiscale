# Security policy / Politica di sicurezza

[English](#english) · [Italiano](#italiano)

## English

### Supported versions

| Version | Supported |
|---|---|
| 1.0.x | ✅ |

Security fixes are released for the latest minor version. Please update to the latest release before reporting.

### Reporting a vulnerability

**Do not open a public issue, discussion or pull request.**

Report it privately in one of these ways:

1. **GitHub (preferred):** open the [Security tab](https://github.com/PierdoLabs/codice-fiscale/security) of this repository and click **Report a vulnerability**.
2. **Email:** [pierdolabs@protonmail.com](mailto:pierdolabs@protonmail.com).

Please include:

- the library version and the PHP version;
- a description of the problem and its impact;
- the steps or a minimal example to reproduce it, with invented data only.

### What happens next

PierdoLabs is maintained by one person in their spare time, so reports are handled on a best-effort basis. You will get an acknowledgement, then updates while the problem is being fixed. Once a fix is released, the vulnerability is disclosed in a GitHub security advisory, crediting you if you wish.

### Scope

Examples of vulnerabilities: code execution, reading files outside the intended paths, denial of service from crafted input (for example regular expressions with catastrophic backtracking), tampering with the bundled data.

A wrong result, such as a valid fiscal code rejected or an invalid one accepted, is a bug: report it in a normal issue.

## Italiano

### Versioni supportate

| Versione | Supportata |
|---|---|
| 1.0.x | ✅ |

Le correzioni di sicurezza escono per l'ultima versione minor. Prima di segnalare un problema, aggiorna all'ultima release.

### Segnalare una vulnerabilità

**Non aprire una issue, una discussione o una pull request pubblica.**

Segnalala in privato in uno di questi modi:

1. **GitHub (consigliato):** apri la [scheda Security](https://github.com/PierdoLabs/codice-fiscale/security) di questo repository e fai clic su **Report a vulnerability**.
2. **Email:** [pierdolabs@protonmail.com](mailto:pierdolabs@protonmail.com).

Indica:

- la versione della libreria e la versione di PHP;
- una descrizione del problema e del suo impatto;
- i passi o un esempio minimo per riprodurlo, solo con dati inventati.

### Cosa succede dopo

PierdoLabs è mantenuto da una sola persona nel tempo libero, quindi le segnalazioni sono gestite al meglio delle possibilità. Riceverai una conferma e poi aggiornamenti mentre il problema viene corretto. Dopo il rilascio della correzione, la vulnerabilità viene resa pubblica con un security advisory di GitHub, con il tuo nome se lo desideri.

### Cosa rientra

Esempi di vulnerabilità: esecuzione di codice, lettura di file fuori dai percorsi previsti, blocco del servizio con input costruiti apposta (per esempio espressioni regolari con backtracking catastrofico), manomissione dei dati inclusi.

Un risultato sbagliato, come un codice fiscale valido rifiutato o uno non valido accettato, è un bug: segnalalo con una normale issue.
