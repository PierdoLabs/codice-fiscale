# pierdolabs/codice-fiscale

[English](README.md) · **Italiano**

Libreria per **generare, validare e decodificare** il codice fiscale italiano delle persone fisiche. Funziona con chi è nato in Italia e con chi è nato all'estero.

- PHP puro, dalla versione **7.3 in poi**, senza dipendenze. Funziona con Laravel, Yii2, Symfony, CodeIgniter, Slim o con PHP senza framework.
- Include l'**archivio storico ANPR**: ~9.850 codici catastali di comuni, compresi i soppressi e i rinominati, con i periodi di validità. A questi si aggiungono ~220 stati esteri, compresi i cessati come URSS, Jugoslavia, Cecoslovacchia e DDR.
- Gestisce l'omocodia in modo rigoroso (DM 23/12/1976), il secolo di nascita, i nomi accentati e i comuni omonimi.
- Si porta facilmente in altri linguaggi: la specifica è in [docs/ALGORITHM.it.md](docs/ALGORITHM.it.md), i dati sono in JSON e i vettori di test, condivisi fra le versioni, sono in [tests/vectors.json](tests/vectors.json).

## Installazione

```bash
composer require pierdolabs/codice-fiscale
```

Per usare anche `suggestNames()` (nomi e cognomi più probabili) serve il pacchetto dati separato, di circa 24 MB:

```bash
composer require pierdolabs/codice-fiscale-names
```

Senza questo pacchetto tutte le altre funzioni restano disponibili; `suggestNames()` lancia una `RuntimeException` che spiega cosa installare, e `Names::isAvailable()` indica se i dati sono presenti.

## Uso

```php
use PierdoLabs\CodiceFiscale\CodiceFiscale;
use PierdoLabs\CodiceFiscale\InvalidCodiceFiscaleException;

// Generazione: il luogo si indica per denominazione o per codice catastale
CodiceFiscale::generate('Rossi', 'Mario', '1980-01-01', 'M', 'Roma');            // RSSMRA80A01H501U
CodiceFiscale::generate('Müller', 'Anna', '1990-05-20', 'F', 'Germania');        // MLLNNA90E60Z112E
CodiceFiscale::generate('Rossi', 'Mario', '1980-01-01', 'M', 'San Teodoro', 'NU'); // la provincia distingue i comuni omonimi
CodiceFiscale::generate('Rossi', 'Mario', new DateTime('1980-01-01'), 'M', 'H501');

// Validazione
CodiceFiscale::isValid('RSSMRA80A01H501U');      // true
CodiceFiscale::validate('RSSMRA80A01H501X');     // ['CHECK_CHAR' => 'Carattere di controllo errato']

// Decodifica
$d = CodiceFiscale::decode('DLCFNC01L46H50MJ');
$d->gender;                    // 'F'
$d->birthDate->format('Y-m-d'); // '2001-07-06'
$d->place->name;               // 'ROMA'
$d->place->province;           // 'RM'
$d->isForeignBorn();           // false
$d->omocodiaLevel;             // 1
$d->surnameCode;               // 'DLC'
$d->nameCode;                  // 'FNC'
$d->age();                     // età in anni
$d->toArray();                 // array, pronto per JSON

try {
    CodiceFiscale::decode('XXXXXXXXXXXXXXXX');
} catch (InvalidCodiceFiscaleException $e) {
    $e->getErrors(); // ['CHECK_CHAR' => '...', ...]
}

// Nome e cognome: non si ricavano dal codice, si possono solo verificare
CodiceFiscale::matchesName('RSSMRA80A01H501U', 'Rossi', 'Mario'); // true

// Omocodia
CodiceFiscale::omocodes('RSSMRA80A01H501U'); // le 7 varianti omocodiche
CodiceFiscale::baseCode('DLCFNC01L46H50MJ'); // DLCFNC01L46H501R: codice non omocodico, con controllo ricalcolato
```

### Luoghi

```php
use PierdoLabs\CodiceFiscale\Places;

Places::byCode('A952');                                   // BOLZANO (BZ), alias BOZEN
Places::byCode('A952', new DateTime('1925-01-01'));       // BOLZANO (TN): il periodo valido a quella data
Places::all('H501');                                      // tutti i periodi
Places::search('Bozen');                                  // [Place A952]
Places::search('Germany');                                // [Place Z112]: cerca anche le denominazioni inglesi
Places::search('San Teodoro');                            // 2 risultati (ME, NU)
Places::search('Georgia', 'EE');                          // solo stati esteri
```

### Configurazione

```php
// Per controllare i codici catastali sul proprio database invece che sull'archivio incluso
CodiceFiscale::setPlaceValidator(function (string $code, DateTimeImmutable $birthDate): bool {
    return MyComuni::exists($code);
});

// Per tradurre i messaggi di errore
CodiceFiscale::setMessages([CodiceFiscale::ERR_CHECK_CHAR => 'Invalid check character']);

// Per usare un archivio luoghi diverso (stesso formato di data/places.json)
Places::setDataFile('/path/places.json');
```

## Integrazione con i framework

### Laravel

```php
// Validazione inline
$request->validate([
    'codice_fiscale' => ['required', function ($attr, $value, $fail) {
        if (!\PierdoLabs\CodiceFiscale\CodiceFiscale::isValid($value)) {
            $fail('Il codice fiscale non è valido.');
        }
    }],
]);
```

Per riusare la regola, la si mette in una classe (`php artisan make:rule CodiceFiscaleRule`):

```php
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use PierdoLabs\CodiceFiscale\CodiceFiscale;

class CodiceFiscaleRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (CodiceFiscale::validate((string) $value) as $message) {
            $fail($message);
        }
    }
}
```

### Yii2

```php
public function rules()
{
    return [
        ['codice_fiscale', 'required'],
        ['codice_fiscale', function ($attribute) {
            foreach (\PierdoLabs\CodiceFiscale\CodiceFiscale::validate($this->$attribute) as $msg) {
                $this->addError($attribute, $msg);
            }
        }],
    ];
}
```

### Symfony

```php
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[Callback]
public function validateCf(ExecutionContextInterface $context): void
{
    foreach (\PierdoLabs\CodiceFiscale\CodiceFiscale::validate($this->codiceFiscale) as $msg) {
        $context->buildViolation($msg)->atPath('codiceFiscale')->addViolation();
    }
}
```

## Errori di validazione

| Codice | Significato |
|---|---|
| `EMPTY` | stringa vuota |
| `LENGTH` | lunghezza diversa da 16 |
| `FORMAT` | caratteri non ammessi |
| `OMOCODIA` | sostituzioni omocodiche non in ordine |
| `CHECK_CHAR` | carattere di controllo errato |
| `SURNAME` / `NAME` | tripletta non valida (es. `AXA`) |
| `DATE` | data inesistente (es. 30 febbraio, 29 febbraio in un anno non bisestile) |
| `PLACE` | codice catastale sconosciuto |

## Limiti

- **Nome e cognome non si ricavano dal codice**: il codice ne conserva solo 3 lettere ciascuno. Si ottengono i codici (`surnameCode`, `nameCode`) e si può verificare un nome con `matchesName()`.
- **Secolo**: l'anno ha solo 2 cifre. Si sceglie il secolo più recente che non porta a una data futura, poi si controlla che il luogo esistesse a quella data. Esempio: `25` con un comune soppresso nel 1927 dà 1925. Per chi ha 100 anni o più il secolo può risultare sbagliato. Per i test si può passare la data di riferimento come secondo argomento di `decode()` e `validate()`.
- Il codice fiscale **provvisorio** di 11 cifre (persone non fisiche o in attesa di assegnazione) non è supportato.

## Nomi e cognomi doppi

Spazi, apostrofi e trattini sono ignorati, quindi `Maria Grazia` e `Mariagrazia` danno lo stesso codice (`MGR`). Le conseguenze pratiche:

| Input | Codice |
|---|---|
| `Maria Grazia` / `Mariagrazia` | `MGR` |
| `Maria` | `MRA` (diverso: il secondo nome conta) |
| `Grazia Maria` | `GZM` (anche l'ordine conta) |
| `Anna Maria` / `Ana Maria` | `NMR` |
| `Gian Luca` / `Gianluca` | `GLC` |
| `Esposito Russo` / `Esposito` | `SPS` (il secondo cognome spesso non incide) |
| `De Luca` | `DLC` |

`matchesName()` non distingue quindi `Esposito` da `Esposito Russo`. Esempi completi: `composer examples` ([examples/esempi.php](examples/esempi.php)).

## Nomi e cognomi più probabili (`suggestNames`)

Il codice fiscale non contiene nome e cognome. `suggestNames()` restituisce una **classifica statistica** dei nomi compatibili con le sue triplette, filtrati per il sesso indicato nel codice:

```php
CodiceFiscale::suggestNames('SPSMGR78C55F839X', 5);
// [
//   'surnames' => [['name' => 'Esposito', 'score' => 0.76], ['name' => 'Sposito', 'score' => 0.02], ...],
//   'names'    => [['name' => 'Maria Grazia', 'score' => 0.72], ['name' => 'Margaret', 'score' => 0.08], ...],
// ]
```

- **Paese di nascita.** I nomi sono pesati sul paese di nascita: l'Italia, oppure lo stato estero indicato dal codice. Per uno spagnolo `GRC JLS` dà `García` e `José Luis`, per un rumeno `PPS` dà `Popescu`. Se per quel paese non ci sono dati, si usano i conteggi mondiali.
- **Provincia di nascita (solo nati in Italia).** Per i nati in Italia pesa anche la provincia di nascita, quanto il dato nazionale. La stessa tripletta `MNT` dà `Montemurro` a Matera e `Montanari` a Ravenna, `RSS` dà `Russo` a Palermo e `Rossi` a Milano. Per i nati all'estero il codice indica solo lo stato, quindi non c'è una provincia da pesare.
- **Come si calcola il punteggio.**
  - Ogni fonte contribuisce con la quota del nome nella tripletta: Wikidata del paese con peso 1, statistiche ufficiali del paese con peso 2, Wikidata della provincia di nascita con peso 1, open data dei comuni della provincia con peso 2, Wikidata mondiale con peso 0,1.
  - Le statistiche ufficiali pesano meno (0,5) per chi è nato prima dell'inizio della loro copertura: Italia 1999, Regno Unito 1996, Austria 1984.
  - Il punteggio è la quota del nome fra quelli presenti nel dizionario, non una probabilità certa.
- **Grafie equivalenti.** Le grafie che per il codice si equivalgono diventano una voce sola: `Mariagrazia` conta come `Maria Grazia`, `Hanspeter` come `Hans-Peter`.
- **Dizionario.** I dati sono nel pacchetto separato [`pierdolabs/codice-fiscale-names`](https://packagist.org/packages/pierdolabs/codice-fiscale-names), cartella `data/`: `<ISO3>.tsv` per ogni paese, `IT-<sigla>.tsv` per ogni provincia italiana e `WLD.tsv` per il mondo. In tutto sono circa 330 file, 24 MB. Si caricano solo i file necessari (mondo, paese e provincia) alla prima chiamata. Si rigenera con `composer build-names`, che scrive in `../codice-fiscale-names/data` o nella cartella indicata dalla variabile `CF_NAMES_DIR` (serve ext-zip; il primo download completo richiede qualche minuto, poi i file restano in cache per 7 giorni).
- **Limiti.** Wikidata censisce soprattutto persone note. Per i paesi senza statistiche ufficiali (la maggior parte, inclusi i Paesi Bassi e la Danimarca) la stima è quindi meno affidabile.

### Fonti dei nomi e attribuzioni

| Fonte | Paese | Dati | Licenza |
|---|---|---|---|
| Wikidata (via QLever) | tutti | persone per nome (con sesso) e cognome, per cittadinanza e, in Italia, per provincia del comune di nascita | CC0 |
| ISTAT, Contanomi | Italia | 50 nomi più frequenti per sesso fra i nati, dal 1999 | CC BY 4.0, © ISTAT |
| Open data comunali (Vittorio Veneto, Unione Valle Savio, Bergamo, Brescia, Matera, Lecce e 60 comuni della piattaforma Maggioli, tra cui Pescara, Taranto, Piacenza, Olbia, Lamezia Terme) | Italia | nomi di nati e residenti, cognomi dei residenti con cittadinanza italiana | CC0 / CC BY 4.0, © rispettivi Comuni |
| INSEE, Fichier des prénoms | Francia | nati per nome dal 1900 | Licence Ouverte 2.0, Source : Insee |
| INE, nombres y apellidos | Spagna | popolazione per nome | Fuente: INE (www.ine.es) |
| Statbel | Belgio | popolazione per nome e 10.000 cognomi principali | CC BY 4.0, Source: Statbel |
| BFS/OFS, STATPOP | Svizzera | popolazione per nome e cognome | Fonte: UST – STATPOP |
| SSB | Norvegia | nati per nome dal 1880 e cognomi | CC BY 4.0, Statistics Norway |
| SCB | Svezia | popolazione per nome d'uso e cognome (2020) | CC BY 4.0, Statistics Sweden |
| ONS | Inghilterra e Galles | nati per nome dal 1996 | Open Government Licence v3.0, Source: ONS |
| Statistik Austria | Austria | tutti i nomi dei nati dal 1984 | condizioni d'uso di Statistik Austria, "Fonte: STATISTIK AUSTRIA; dati elaborati" |
| UCI Gender by Name (DOI 10.24432/C55G7X) | USA, Canada, Australia | nati per nome: SSA 1880–2019, British Columbia, Australia | CC BY 4.0 |

Fonti escluse:
- **SSA e Census (USA):** bloccano i download automatici. I nomi SSA arrivano comunque tramite UCI, mentre per i cognomi USA resta Wikidata.
- **Cognomi INE (Spagna):** disponibili solo in formato `.xls` binario.
- **DST (Danimarca), CBS e Meertens (Paesi Bassi):** non offrono download massivi.
- **Dataset derivati da leak o scraping:** non usati per ragioni legali (vedi la sezione seguente).

### Perché non name-dataset e simili

Molti dataset derivano dal leak di 533 milioni di profili Facebook, raccolti nel 2019 e pubblicati nel 2021, o da altri scraping di social network:
- `philipperemy/name-dataset`;
- diversi dataset su Kaggle, ad esempio `erpel1/forenames-and-surnames…` e `jojo1000/facebook-last-names`.

Sono dati personali raccolti senza base giuridica (GDPR, artt. 5, 6 e 14). La licenza del codice (Apache, MIT) non rende lecito l'uso dei dati, e anche i soli conteggi aggregati restano di provenienza illecita. La libreria usa solo fonti pubbliche con licenza aperta.

## Prestazioni

Misure di `composer bench` (20.000 iterazioni, codici reali e omocodici):

| Operazione | PHP 8.2 (Windows, XAMPP) | PHP 7.4 (Docker Linux) |
|---|---|---|
| `generate` (luogo per codice) | ~7 µs | ~5,5 µs |
| `generate` (luogo per nome) | ~9 µs | ~6,5 µs |
| `isValid` / `validate` | ~10–11 µs | ~6,5–7 µs |
| `decode` | ~11 µs | ~7 µs |
| `matchesName` | ~1,2 µs | ~1,1 µs |
| `Places::byCode` | ~0,8 µs | ~0,4 µs |
| `suggestNames` (primo caricamento mondo + paese: ~27 ms, ~14 MB) | ~350 µs | n/d |
| Primo caricamento archivio (una volta per processo) | ~15 ms, ~8 MB | ~126 ms*, ~12 MB |
| Primo indice per nome (solo con ricerca per nome) | ~14 ms, +3 MB | ~30 ms, +5 MB |

\* rallentato dal volume Docker montato da Windows.

In pratica, circa 100.000 validazioni al secondo su un core. Il costo principale è il primo caricamento di `places.json`. Con PHP-FPM avviene una volta per richiesta; per uso massivo conviene un processo unico, ad esempio un worker o un comando batch.

## Aggiornare i dati

```bash
composer update-data   # scarica i dati ANPR e rigenera data/places.json (serve ext-zip)
```

Gli stati cessati non presenti in ANPR si aggiungono a mano in `data/stati-cessati.csv`.

## Test

```bash
composer install
composer test
```

## Contribuire

Leggi la [guida per contribuire](CONTRIBUTING.md) e il [codice di comportamento](CODE_OF_CONDUCT.md). Per le domande usa le [Discussions](https://github.com/orgs/PierdoLabs/discussions); per le vulnerabilità segui la [politica di sicurezza](SECURITY.md). Le modifiche di ogni versione sono nel [CHANGELOG](CHANGELOG.md).

## Licenza

MIT
