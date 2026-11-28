# Codice fiscale: implementation specification

**English** · [Italiano](ALGORITHM.it.md)

A language-independent specification, derived from DM 23/12/1976 and the rules of the Agenzia delle Entrate (Italian Revenue Agency). This document, together with `data/places.json` and `tests/vectors.json`, is all you need to port the library to another language.

## Structure (16 characters)

| Position (0-based) | Length | Content |
|---|---|---|
| 0-2   | 3 | surname |
| 3-5   | 3 | first name |
| 6-7   | 2 | year of birth (last 2 digits) |
| 8     | 1 | month of birth |
| 9-10  | 2 | day of birth, +40 for women |
| 11-14 | 4 | cadastral (Belfiore) code of the municipality, or `Z###` for a foreign state |
| 15    | 1 | check character |

Regular expression (after converting to upper case):

```
^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$
```

## Text normalization

1. Accented or special letters become the base letter: `À→A`, `É→E`, `Ñ→N`, `ß→SS`, `Æ→AE`, `Œ→OE` (the full table is `TRANSLITERATION` in `src/CodiceFiscale.php`).
2. Everything to upper case.
3. Everything that is not a letter `A-Z` is dropped: spaces, apostrophes, hyphens.

Vowels: `AEIOU`. Consonants: every other letter, including `X`, `Y`, `J`, `K` and `W`.

## Surname

Take the consonants in the order they appear, then the vowels, then `XXX`. The code is the first 3 characters.

- `ROSSI` → `RSS`
- `FO` → `FOX`
- `D'ANNUNZIO` → `DNN`

## First name

With 4 or more consonants, take the 1st, 3rd and 4th. Otherwise apply the surname rule.

- `GIANFRANCO` (consonants G N F R N C) → `GFR`
- `MARIO` → `MRA`

## Date and sex

- Year: the last 2 digits.
- Month: `ABCDEHLMPRST` for January…December.
- Day: 2 digits. For women add 40, so women range from 41 to 71.

## Check character

Add up the values of the first 15 characters: even positions (0, 2, 4, …, that is the 1st, 3rd, …) use the ODD table, the others use the EVEN table. The character is `chr(65 + sum % 26)`.

EVEN table: `0-9` are worth 0-9, `A-Z` are worth 0-25.

ODD table (a digit is worth as much as the matching letter: `0`=`A`, `1`=`B`, …, `9`=`J`):

```
A/0=1  B/1=0  C/2=5  D/3=7  E/4=9  F/5=13 G/6=15 H/7=17 I/8=19 J/9=21
K=2  L=4  M=18 N=20 O=11 P=3  Q=6  R=8  S=12 T=14 U=16 V=10 W=22 X=25 Y=24 Z=23
```

The check character is computed on the code as it is, even when it is omocodic.

## Omocodia

When two people would get the same code, the Agency replaces digits with letters, `0123456789` → `LMNPQRSTUV`. Substitutions follow this fixed order of positions (0-based), from right to left: **14, 13, 12, 10, 9, 7, 6**. The omocodia level is the number of replaced digits (0 to 7).

Validity rule: going through the positions in that order, a digit cannot come before a letter. For example `RSSMRA8NA01H501U` is not valid: position 7 is replaced while 14 is not.

To decode, turn the letters in omocodic positions back into digits. The base code obtained this way needs a new, recomputed check character.

## Validation

The checks and error codes are:

1. `EMPTY`: the string is empty.
2. `LENGTH`: the length is not 16.
3. `FORMAT`: the string does not match the regex. If one of these first three checks fails, validation stops there.
4. `OMOCODIA`: the substitutions are out of order.
5. `CHECK_CHAR`: the check character is wrong.
6. `SURNAME` / `NAME`: the triplet does not have the form `consonants* vowels* X*`. Example: `AXA`.
7. `DATE`: there is no valid date (see the century, below).
8. `PLACE`: the cadastral code is not in the register. The check can be replaced with a custom validator.

## Century

The code gives the year in 2 digits. Try `2000+yy`, then `1900+yy`, and drop future dates and dates that do not exist (29 February in a non-leap year). Among the candidates, the first one where the cadastral code was valid on the date of birth wins. If none is, the first candidate wins.

The limitation is inherent: without other information, a person born 100 or more years ago is decoded as born in the following century. The exception is when the municipality no longer existed, which the place validity check resolves.

## First name and surname

The first name and surname cannot be rebuilt from the code. You can only check that a given name produces the same triplet (`matchesName`).

## Places register (`data/places.json`)

```json
{ "H501": [["ROMA", "RM", "1884-09-11", "9999-12-31", [], null]],
  "A952": [["BOLZANO", "TN", "1920-10-16", "1927-01-11", ["BOZEN"], null],
           ["BOLZANO", "BZ", "1927-01-12", "9999-12-31", ["BOZEN"], null]],
  "Z112": [["GERMANIA", null, "1900-01-01", "9999-12-31", ["GERMANY"], "DEU"]] }
```

Each row has 6 fields: `[name, province|null, valid_from, valid_to, aliases[], iso3|null]`. Periods are sorted by date. A `null` province means a foreign state, whose codes start with `Z`.

Sources:

- municipalities: ANPR, historical register, abolished municipalities included;
- foreign states: ANPR, table 2;
- former states: `data/stati-cessati.csv`.

The file is rebuilt with `php bin/update-data.php`.
