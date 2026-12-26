# GUIDA COMPLETA — FANTACICLISMO

## Indice
1. [Accessi](#1-accessi)
2. [Pannello Admin](#2-pannello-admin)
3. [Lato Giocatore](#3-lato-giocatore)
4. [Come si calcolano i punti](#4-come-si-calcolano-i-punti)
5. [Una stagione dall'inizio alla fine](#5-una-stagione-dallinizio-alla-fine)
6. [Formati dei file CSV](#6-formati-dei-file-csv)
7. [Impostazioni di gioco](#7-impostazioni-di-gioco)
8. [Sviluppo in locale e messa online](#8-sviluppo-in-locale-e-messa-online)
9. [Risoluzione problemi](#9-risoluzione-problemi)

---

## 1. Accessi

### Online (lega vera)
| Pagina | Link |
|--------|------|
| Home | https://fantaciclismo-app-production-xsuyxn.laravel.cloud |
| Registrazione giocatori | https://fantaciclismo-app-production-xsuyxn.laravel.cloud/register |
| Login giocatori | https://fantaciclismo-app-production-xsuyxn.laravel.cloud/login |
| **Pannello admin** | https://fantaciclismo-app-production-xsuyxn.laravel.cloud/admin |

L'admin online è l'email impostata nella variabile `ADMIN_EMAIL` su Laravel Cloud, con la password di `ADMIN_PASSWORD`. Solo quell'email può entrare nel pannello.

### In locale (prove sul Mac)
| Pagina | Link |
|--------|------|
| Home | http://localhost:8000 |
| Pannello admin | http://localhost:8000/admin |

Admin locale predefinito: `admin@test.com` / `password` (creato da `php artisan db:seed`).

### Nuovi giocatori
Si registrano da soli dalla pagina di registrazione. Dopo il primo login l'app li porta a creare la squadra. In alternativa l'admin li crea da **Users**.

---

## 2. Pannello Admin

### 2.1 Users
Crea, modifica ed elimina gli account.
- **Ultima attività**: "Collegato ora" (ultimi 5 minuti), "3 ore fa", "Mai entrato". La tabella è ordinata dai più recenti; passando sopra vedi data e ora esatte
- **Password**: non sono leggibili da nessuno, nemmeno dall'admin. In modifica il campo password si può lasciare vuoto: quella attuale resta
- **"Reimposta password"** sulla riga di un giocatore: crea una password provvisoria e la mostra una sola volta, da comunicargli. Lui potrà cambiarla dal suo Profilo

### 2.2 Squadre
- Crea una squadra e assegnala a un utente
- Modifica il budget
- Elimina una squadra: i suoi corridori tornano svincolati

### 2.3 Rider Categories (categorie corridori)
- Crea, rinomina, elimina
- Una categoria con corridori associati non si può eliminare (il pannello lo segnala)
- **Massimo in rosa**: quanti corridori di questa categoria può avere una squadra. Vuoto = nessun limite. Si imposta qui, per ogni categoria, anche per quelle nuove (es. "Under 25")
- Le categorie create in automatico dall'import CSV nascono **senza limite**: ricordati di compilarlo

### 2.4 Riders (corridori)
- Creazione manuale o **"Importa Corridori da CSV"** (formato nella sezione 6)
- Per ogni corridore:

| Campo | Significato |
|-------|-------------|
| Valore base | Valore di partenza, resta come riferimento storico |
| Valore corrente | Valore attuale, modificabile a mano; in tabella è verde se sopra il base, rosso se sotto |
| Prezzo pagato | Quanto l'ha pagato la squadra all'asta (automatico) |
| Anni contratto / rimanenti | Durata del contratto e quanto manca |
| Squadra | Squadra fantasy proprietaria |

### 2.5 Auctions (aste)
| Tipo | Quando | Contratto assegnato |
|------|--------|---------------------|
| `initial` | Inizio stagione | 2 anni |
| `repair` | Durante la stagione | 1 anno |

Imposti data e ora di inizio e fine: l'asta **si apre e si chiude da sola** (programmata → aperta → chiusa).

### 2.6 Gare
**Creare le gare:** una alla volta con "Nuovo", oppure tutto il calendario insieme con **"Importa gare da CSV"** (formato nella sezione 6.3, con anteprima prima di salvare).

**Aprire le formazioni di più gare insieme:** nell'elenco seleziona le gare con le caselle a sinistra e scegli **"Apri formazioni"**. Passano a "Formazioni aperte" solo le gare "In arrivo"; le tappe delle corse a tappe restano escluse.

**Scheda gara:**
| Campo | Note |
|-------|------|
| Tipo | Classica, Tappa, Cronometro: sceglie la tabella crediti |
| Importanza | Moltiplicatore dei crediti: ×0,5 gara minore, ×1 classica WorldTour, ×1,5 monumento, oppure un valore libero da 0,5 a 3 |
| Corridori schierabili | Massimo di corridori per formazione |
| Deadline formazione | Dopo questa data e ora le formazioni sono chiuse |
| Stato | In arrivo → Formazioni aperte → In corso → Completata |

**Risultati** (azione "Risultati" nella tabella gare):
1. **Import da ProCyclingStats**
   - *Da link*: incolla l'URL della pagina risultati (es. `https://www.procyclingstats.com/race/milano-sanremo/2026/result`)
   - *Incolla testo*: apri la pagina PCS nel browser, copia la classifica, incollala. Usalo se il link viene bloccato
   - Compare un'anteprima: posizione, nome PCS, corridore della lega abbinato (in verde) o "non in lega", crediti calcolati. Accenti, maiuscole e ordine nome/cognome non contano. I ritirati (DNF) vengono saltati
   - "Conferma import" salva solo i corridori in verde
   - Le gare a tappe si importano una tappa alla volta
2. **Import da CSV** (formato nella sezione 6)
3. **"Aggiungi Risultato"** per inserire o correggere a mano un singolo risultato
4. **"Distribuisci Crediti"**: aggiunge al budget di ogni squadra i crediti dei corridori che aveva in formazione e mette la gara in "Completata". Si usa **una sola volta** per gara: dopo diventa grigio ("Crediti già distribuiti")

### 2.6b Corse a tappe
Per Tour, Giro, Vuelta e corse di una settimana.

1. **Corse a tappe → Nuovo**: nome, percorso ProCyclingStats (es. `tour-de-france/2027`), numero di tappe, data della prima tappa, corridori schierabili, scadenza della formazione (prima della tappa 1), importanza
2. **"Genera tappe"**: crea una tappa al giorno più la gara **"Classifiche finali"**
3. Nell'elenco **Tappe** sotto la corsa: cambia in "Cronometro" le tappe a cronometro; con "Modifica" sistemi le date dopo i giorni di riposo
4. Importanza, corridori schierabili e scadenza si cambiano solo sulla corsa e valgono per tutte le tappe

**Ogni sera, nei Risultati della tappa:**
- sezione "Import da ProCyclingStats": il link della tappa è già proposto, carica e conferma l'ordine d'arrivo
- sezione **"Leader delle classifiche dopo la tappa"**: "Carica classifiche" legge leader di generale, punti, scalatori e giovani; conferma
- poi **"Distribuisci Crediti"** (importa prima risultati e classifiche: dopo la distribuzione i crediti non si aggiornano più)

**A fine corsa, nei Risultati di "Classifiche finali":** importa la generale finale (link già proposto), poi i podi di punti, scalatori e giovani nella sezione "Podi delle classifiche finali", poi "Distribuisci Crediti".

Se una classifica non viene letta da PCS, ogni sezione ha "Incolla testo".

### 2.7 Regole crediti
Le tabelle dei crediti per posizione, una per tipo di gara.
- Modifica i crediti di una posizione
- Aggiungi posizioni (es. premiare fino al 30°)
- Una posizione può comparire una sola volta per tipo di gara
- **"Ripristina tabelle predefinite"** riporta le posizioni standard ai valori originali; quelle aggiunte restano

### 2.8 Scambi
Tutti gli scambi tra squadre: chi propone, chi riceve, corridori offerti e richiesti, crediti, stato, motivo del rifiuto. Filtri per stato e per squadra.

### 2.9 Regole del Gioco (impostazioni)
Budget, rosa, contratti, svincoli, scambi, multe, svalutazione, stipendi. Elenco completo nella sezione 7.

### 2.10 Gestione Lega
**Statistiche** della lega (squadre, corridori, gare, scambi).

**Registrazione:** imposta un **codice di invito** (almeno 6 caratteri, oppure "Genera codice casuale"). Da quel momento, per registrarsi su /register serve il codice; maiuscole e spazi non contano. Campo vuoto = registrazione aperta a chiunque abbia il link. Gli account già creati non cambiano. Dopo 10 tentativi in un minuto la registrazione si blocca per un po'.

**Collegati ora:** chi ha usato l'app negli ultimi 5 minuti, con squadra e orario.

**Aggiornamenti di sicurezza:** ogni 2-3 mesi aggiorna le librerie (`composer update`), lancia `php artisan test` e, se tutto è verde, fai snapshot e deploy. `composer audit` mostra se ci sono problemi noti.

**Stagione e fase:** in alto vedi "Stagione N · Pre-stagione" o "Stagione in corso".
- **"Inizia la stagione"** / **"Torna in pre-stagione"** cambiano la fase. La fase decide quanto si recupera con uno svincolo (100% o 50%)
- Scambi, acquisti in riparazione e multe per riacquisto si contano per stagione
- **"Fine stagione completa"** passa da sola alla stagione successiva, in pre-stagione

**Azzeramenti:**
| Azione | Effetto |
|--------|---------|
| Reset budget | Tutte le squadre tornano al budget iniziale |
| Svincola tutti | Tutti i corridori tornano liberi |
| Elimina scambi | Cancella lo storico scambi |
| Elimina dati gare | Cancella formazioni e risultati; le gare tornano "In arrivo" e i crediti si possono ridistribuire |
| Elimina squadre | Cancella tutte le squadre |
| Reset completo | Scambi, dati gare, corridori svincolati, budget iniziali |

**Fine stagione:**
| Azione | Effetto |
|--------|---------|
| Decrementa contratti | −1 anno a tutti i contratti |
| Svincola scaduti | Libera i corridori con 0 anni rimanenti, senza rimborso |
| Applica svalutazione | Riduce il valore corrente della percentuale impostata (minimo 1M) |
| Deduci stipendi | Toglie dal budget di ogni squadra gli stipendi della rosa |
| **Fine stagione completa** | Tutte le operazioni in sequenza, poi azzera formazioni e gare |

---

## 3. Lato Giocatore

| Pagina | Indirizzo | Cosa fai |
|--------|-----------|----------|
| Crea squadra | `/create-team` | Scegli il nome (univoco), ricevi il budget iniziale |
| La mia squadra | `/dashboard` | Rosa con categoria, valore, prezzo pagato, anni di contratto; budget; svincolo |
| Asta | `/auction` | Compri corridori liberi quando un'asta è aperta |
| Mercato | `/market` | Proponi e gestisci scambi |
| Storico scambi | `/market/history` | Scambi conclusi, rifiutati, annullati |
| Gare | `/races` | Formazioni, risultati, classifica della gara; le corse a tappe in una sezione a parte |
| Corsa a tappe | `/stage-races/{id}` | Formazione unica, crediti tappa per tappa e totale |
| Classifica | `/leaderboard` | Classifica generale e dettaglio di ogni squadra |
| Statistiche | `/statistics` | Numeri della tua squadra |

### 3.1 Asta
- Vedi il tipo di asta (iniziale in blu, riparazione in arancione) e la durata del contratto che riceverai
- Il prezzo è il valore corrente del corridore
- In cima alla pagina un riepilogo: corridori in rosa sul massimo, posti occupati per ogni categoria, acquisti in riparazione rimasti
- L'acquisto è bloccato se il budget non basta, se la rosa è al completo, se hai già il massimo di quella categoria o, in un'asta di riparazione, se hai finito gli acquisti della stagione
- Ricomprare nella stessa stagione un corridore che avevi svincolato costa il prezzo più la multa (oggi 25M)
- Se due giocatori comprano lo stesso corridore nello stesso istante, lo prende solo il primo

### 3.2 Svincolo
Dalla dashboard. Recuperi una percentuale del **valore base**: 100% in pre-stagione, 50% a stagione in corso. Il corridore torna libero.

### 3.3 Scambi
- Scegli la squadra, i corridori che offri, quelli che chiedi, ed eventualmente crediti da offrire **o** da chiedere (non entrambi, non negativi)
- Chi riceve accetta o rifiuta (con motivo); chi propone può annullare finché è in attesa
- L'accettazione è bloccata se una delle due squadre supererebbe un limite di categoria o il massimo della rosa, se una delle due ha già fatto gli scambi consentiti nella stagione (oggi 5), se un corridore non è più disponibile o se il budget non basta

### 3.4 Gare e formazioni
- Quando una gara ha le formazioni aperte, scegli i corridori (fino al numero indicato) e salvi; puoi modificare fino alla deadline
- A gara conclusa vedi risultati, crediti della tua squadra e classifica della gara

---

## 4. Come si calcolano i punti

**Crediti di un corridore in una gara = crediti della tabella per la sua posizione × importanza della gara**

Tabelle predefinite (modificabili in Regole crediti):

| Posizione | Classica | Tappa | Cronometro |
|-----------|----------|-------|------------|
| 1° | 100 | 50 | 40 |
| 2° | 80 | 40 | 32 |
| 3° | 70 | 35 | 28 |
| 5° | 55 | 27 | 22 |
| 10° | 30 | 15 | 12 |
| 20° | 6 | 2 | — |
| oltre | 0 | 0 | 0 |

Esempi: vincitore della Sanremo (classica, ×1,5) = 150. Vincitore di una classica WorldTour (×1) = 100. Terzo di una gara minore (×0,5) = 35.

**Alla squadra arrivano solo i crediti dei corridori che aveva in formazione per quella gara.** Avere un corridore in rosa non basta.

### Corse a tappe
Una sola formazione per tutta la corsa, bloccata dopo la scadenza. Tutti i valori sono moltiplicati per l'importanza della corsa.

| Quando | Cosa | Crediti base |
|--------|------|--------------|
| Ogni tappa | Ordine d'arrivo | Tabella Tappa o Cronometro |
| Ogni tappa | Leader classifica generale | 5 |
| Ogni tappa | Leader punti, scalatori, giovani | 3 ciascuno |
| Fine corsa | Classifica generale finale, 1°–20° | 200, 160, 140, 120, 110, 100, 90, 80, 70, 60, 55, 50, 45, 40, 35, 30, 25, 20, 16, 12 |
| Fine corsa | Podio punti, scalatori, giovani | 60, 40, 25 ciascuna |

Esempio al Tour (×1,5): un corridore che vince una tappa in maglia gialla fa 50 × 1,5 + 5 × 1,5 = 75 + 8 = 83 crediti quel giorno.

I crediti vanno nel **budget della squadra** e nella **classifica generale**. Il **valore del corridore non cambia** con i risultati: cambia solo a mano (admin) o con la svalutazione di fine stagione.

---

## 5. Una stagione dall'inizio alla fine

1. **Preparazione (admin):** impostazioni, categorie, import corridori, controllo Regole crediti, creazione asta iniziale
2. **Asta iniziale (giocatori):** registrazione, creazione squadra, acquisti (contratti di 2 anni)
3. **Durante la stagione:**
   - Admin crea le gare con tipo e importanza, e apre le formazioni
   - Giocatori schierano le formazioni e fanno scambi
   - Admin importa i risultati e clicca "Distribuisci Crediti"
   - Se serve, admin apre un'asta di riparazione (contratti di 1 anno)
4. **Fine stagione (admin):** Gestione Lega → "Fine stagione completa"
5. **Nuova stagione:** eventuale ritocco dei valori, nuova asta, si riparte

---

## 6. Formati dei file CSV

### 6.1 Corridori (Riders → "Importa Corridori da CSV")
Separatore **punto e virgola**, prima riga con queste intestazioni esatte:
```csv
Cognome;Nome;Categoria;Prezzo;Team_Ufficiale
Pogacar;Tadej;GC;120;UAE Team Emirates
Vingegaard;Jonas;GC;115;Visma-Lease a Bike
Del Toro;Isaac;Next_Gen;65;UAE Team Emirates
```
| Colonna | Obbligatoria | Note |
|---------|--------------|------|
| Cognome, Nome | Sì | Salvato come "Cognome Nome" |
| Categoria | Sì | Se non esiste viene creata, senza limite di rosa |
| Prezzo | Sì | Valore base in milioni |
| Team_Ufficiale | No | Squadra reale |
| Contratto_Anni | No | Anni di contratto |
| Contratto_Rimanenti | No | Se manca, uguale a Contratto_Anni |

Salva il file come CSV UTF-8.

### 6.2 Risultati gara (Risultati → "Importa CSV")
Prima riga di intestazione (ignorata), poi nome, posizione, crediti. Separatore virgola o punto e virgola, riconosciuto da solo:
```csv
corridore;posizione;crediti
Pogacar Tadej;1;100
Vingegaard Jonas;2;80
```
Con il CSV i crediti sono quelli scritti nel file: tabelle e importanza non vengono applicate. Per il calcolo automatico usa l'import da ProCyclingStats.

### 6.3 Calendario gare (Gare → "Importa gare da CSV")
Separatore punto e virgola (o virgola), prima riga con le intestazioni:
```csv
Nome;Data;Tipo;Importanza;Corridori;Scadenza
Milano-Sanremo 2027;2027-03-20;classica;1.5;9;2027-03-20 10:00
Strade Bianche 2027;06/03/2027;classica;1;9;06/03/2027 10:00
Gran Premio minore 2027;2027-04-12;classica;0.5;6;2027-04-12 09:00
```
| Colonna | Obbligatoria | Note |
|---------|--------------|------|
| Nome | Sì | Una gara con lo stesso nome già presente viene saltata: reimportare il file non crea doppioni |
| Data | Sì | AAAA-MM-GG oppure GG/MM/AAAA |
| Tipo | Sì | classica, tappa o cronometro |
| Importanza | No | Da 0,5 a 3 (punto o virgola); se manca vale 1 |
| Corridori | No | Corridori schierabili; se manca 9 |
| Scadenza | No | Chiusura formazioni, AAAA-MM-GG HH:MM oppure GG/MM/AAAA HH:MM; se manca, il giorno della gara alle 10:00 |

Prima di creare le gare compare un'anteprima: le righe con errori vengono indicate e non create, le altre sì. Le gare nascono "In arrivo". Le corse a tappe non si importano da qui: si creano in "Corse a tappe" con "Genera tappe".

---

## 7. Impostazioni di gioco

Pannello admin → **Regole del Gioco**. La colonna **Stato** dice se una regola è **Attiva** o **Non ancora attiva**: quelle non attive si possono modificare, ma per ora non hanno effetto. Per i limiti numerici, **0 = nessun limite**.

**Regole attive**

| Chiave | Predefinito | Significato |
|--------|-------------|-------------|
| initial_budget | 700 | Budget iniziale (milioni) |
| team_size | 45 | Massimo di corridori in rosa: blocca acquisti e scambi che lo supererebbero |
| contract_duration_initial | 2 | Anni di contratto, asta iniziale |
| contract_duration_repair | 1.5 | Anni di contratto, asta di riparazione (si usa la parte intera: 1) |
| release_recovery_percentage_pre_season | 100 | % del valore base recuperata con uno svincolo in pre-stagione |
| release_recovery_percentage_mid_season | 50 | % del valore base recuperata con uno svincolo a stagione in corso |
| rebuy_penalty_amount | 25 | Multa se una squadra ricompra nella stessa stagione un corridore che aveva svincolato |
| max_trades_per_team | 5 | Scambi accettati per squadra in una stagione (conta sia chi propone sia chi accetta) |
| max_new_signings_from_free_agents | 5 | Acquisti nelle aste di riparazione per squadra in una stagione (l'asta iniziale non conta) |
| annual_devaluation_percentage | 20 | Svalutazione di fine stagione |
| salary_percentage | 20 | Stipendio = % del valore |
| min_salary_amount | 1 | Stipendio minimo |

**Non ancora attive:** max_postponed_payment_amount (pagamenti posticipati), forced_release_recovery_percentage (svincolo forzato), confirmations_* (conferme di fine stagione).

I **limiti per categoria** non sono qui: sono il campo "Massimo in rosa" di ogni categoria (sezione 2.3).

---

## 8. Sviluppo in locale e messa online

### Primo avvio sul Mac
```bash
cd ~/fantaciclismo
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan db:seed
npm install && npm run build
php artisan serve
```

### Aggiornare dopo una modifica
```bash
cd ~/fantaciclismo
git pull
php artisan migrate
php artisan serve
```
Per verificare che tutto funzioni: `php artisan test`.

### Portare online
```bash
git checkout main
git merge claude/analyze-export-game-6HSqK
git push origin main
```
Laravel Cloud rideploya ed esegue le migration da solo. Quando una modifica aggiunge dati di base (categorie, impostazioni, regole crediti), lancia anche `db:seed --force` dalla scheda **Commands** di Laravel Cloud: è sicuro rieseguirlo.

---

## 9. Risoluzione problemi

| Problema | Soluzione |
|----------|-----------|
| "Vite manifest not found" | `npm install && npm run build` |
| "no such table" o "no such column" | `php artisan migrate` |
| Regole crediti vuote, crediti sempre 0 | Regole crediti → "Ripristina tabelle predefinite", oppure `php artisan db:seed` |
| L'import da link PCS viene bloccato | Usa "Incolla testo" |
| Pagina bianca o errore 500 | `php artisan config:clear && php artisan cache:clear && php artisan view:clear` |

### Un giocatore ha dimenticato la password
Users → riga del giocatore → **"Reimposta password"** → comunicagli la password provvisoria che compare.

### Password admin dimenticata
- **Online:** cambia `ADMIN_PASSWORD` nelle variabili d'ambiente su Laravel Cloud, poi in Commands:
  `tinker --execute="App\Models\User::where('email', config('app.admin_email'))->update(['password' => bcrypt(config('app.admin_password'))]);"`
- **In locale:** `php artisan tinker`, poi
  `User::where('email', 'admin@test.com')->update(['password' => Hash::make('nuovapassword')]);`

### Ripartire da zero in locale
```bash
rm database/database.sqlite
touch database/database.sqlite
php artisan migrate
php artisan db:seed
```
