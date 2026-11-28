# Codice fiscale: specifica per l'implementazione

[English](ALGORITHM.md) · **Italiano**

Specifica indipendente dal linguaggio, ricavata dal DM 23/12/1976 e dalle regole dell'Agenzia delle Entrate. Basta questo documento, insieme a `data/places.json` e `tests/vectors.json`, per portare la libreria in un altro linguaggio.

## Struttura (16 caratteri)

| Posizione (0-based) | Lunghezza | Contenuto |
|---|---|---|
| 0-2   | 3 | cognome |
| 3-5   | 3 | nome |
| 6-7   | 2 | anno di nascita (ultime 2 cifre) |
| 8     | 1 | mese di nascita |
| 9-10  | 2 | giorno di nascita, +40 per le donne |
| 11-14 | 4 | codice catastale (Belfiore) del comune, oppure `Z###` per uno stato estero |
| 15    | 1 | carattere di controllo |

Espressione regolare (dopo il passaggio a maiuscolo):

```
^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$
```

## Normalizzazione del testo

1. Le lettere accentate o speciali diventano la lettera base: `À→A`, `É→E`, `Ñ→N`, `ß→SS`, `Æ→AE`, `Œ→OE` (la tabella completa è `TRANSLITERATION` in `src/CodiceFiscale.php`).
2. Tutto in maiuscolo.
3. Si scarta tutto ciò che non è una lettera `A-Z`: spazi, apostrofi, trattini.

Vocali: `AEIOU`. Consonanti: tutte le altre lettere, `X`, `Y`, `J`, `K` e `W` comprese.

## Cognome

Si prendono le consonanti nell'ordine in cui compaiono, poi le vocali, poi `XXX`. Il codice sono i primi 3 caratteri.

- `ROSSI` → `RSS`
- `FO` → `FOX`
- `D'ANNUNZIO` → `DNN`

## Nome

Con 4 o più consonanti si prendono la 1ª, la 3ª e la 4ª. Altrimenti si applica la regola del cognome.

- `GIANFRANCO` (consonanti G N F R N C) → `GFR`
- `MARIO` → `MRA`

## Data e sesso

- Anno: le ultime 2 cifre.
- Mese: `ABCDEHLMPRST` per gennaio…dicembre.
- Giorno: 2 cifre. Per le donne si aggiunge 40, per cui le donne vanno da 41 a 71.

## Carattere di controllo

Si sommano i valori dei primi 15 caratteri: le posizioni pari (0, 2, 4, … cioè la 1ª, la 3ª, …) usano la tabella DISPARI, le altre la tabella PARI. Il carattere è `chr(65 + somma % 26)`.

Tabella PARI: `0-9` valgono 0-9, `A-Z` valgono 0-25.

Tabella DISPARI (una cifra vale quanto la lettera corrispondente: `0`=`A`, `1`=`B`, …, `9`=`J`):

```
A/0=1  B/1=0  C/2=5  D/3=7  E/4=9  F/5=13 G/6=15 H/7=17 I/8=19 J/9=21
K=2  L=4  M=18 N=20 O=11 P=3  Q=6  R=8  S=12 T=14 U=16 V=10 W=22 X=25 Y=24 Z=23
```

Il controllo si calcola sul codice così com'è, anche quando è omocodico.

## Omocodia

Quando due persone avrebbero lo stesso codice, l'Agenzia sostituisce le cifre con lettere, `0123456789` → `LMNPQRSTUV`. Le sostituzioni seguono questo ordine fisso di posizioni (0-based), da destra a sinistra: **14, 13, 12, 10, 9, 7, 6**. Il livello di omocodia è il numero di cifre sostituite (da 0 a 7).

Regola di validità: scorrendo le posizioni in quell'ordine, una cifra non può comparire prima di una lettera. Per esempio `RSSMRA8NA01H501U` non è valido: la posizione 7 è sostituita mentre la 14 non lo è.

Per decodificare si riportano a cifre le lettere che si trovano nelle posizioni omocodiche. Il codice base così ottenuto ha bisogno di un nuovo carattere di controllo, ricalcolato.

## Validazione

I controlli e i codici di errore sono questi:

1. `EMPTY`: la stringa è vuota.
2. `LENGTH`: la lunghezza è diversa da 16.
3. `FORMAT`: la stringa non rispetta la regex. Se uno di questi primi tre controlli fallisce, la validazione si ferma lì.
4. `OMOCODIA`: le sostituzioni non seguono l'ordine.
5. `CHECK_CHAR`: il carattere di controllo è errato.
6. `SURNAME` / `NAME`: la tripletta non ha la forma `consonanti* vocali* X*`. Esempio: `AXA`.
7. `DATE`: non esiste una data valida (vedi il secolo, qui sotto).
8. `PLACE`: il codice catastale non è nell'archivio. Si può sostituire il controllo con un validatore personalizzato.

## Secolo

Il codice riporta l'anno su 2 cifre. Si prova `2000+yy`, poi `1900+yy`, e si scartano le date future e quelle inesistenti (29 febbraio in un anno non bisestile). Fra i candidati vince il primo in cui il codice catastale era valido alla data di nascita. Se nessuno lo è, vince il primo candidato.

Il limite è intrinseco: senza altre informazioni una persona nata 100 o più anni fa viene decodificata come nata nel secolo successivo. Fa eccezione il caso in cui il comune non esisteva più, che il controllo sulla validità del luogo risolve.

## Nome e cognome

Dal codice non si possono ricostruire nome e cognome. Si può solo verificare che un nome dato produca la stessa tripletta (`matchesName`).

## Archivio luoghi (`data/places.json`)

```json
{ "H501": [["ROMA", "RM", "1884-09-11", "9999-12-31", [], null]],
  "A952": [["BOLZANO", "TN", "1920-10-16", "1927-01-11", ["BOZEN"], null],
           ["BOLZANO", "BZ", "1927-01-12", "9999-12-31", ["BOZEN"], null]],
  "Z112": [["GERMANIA", null, "1900-01-01", "9999-12-31", ["GERMANY"], "DEU"]] }
```

Ogni riga ha 6 campi: `[denominazione, provincia|null, valido_dal, valido_al, alias[], iso3|null]`. I periodi sono ordinati per data. Una provincia `null` indica uno stato estero, i cui codici iniziano con `Z`.

Fonti:

- comuni: ANPR, archivio storico, comuni soppressi compresi;
- stati esteri: ANPR, tabella 2;
- stati cessati: `data/stati-cessati.csv`.

Il file si rigenera con `php bin/update-data.php`.
