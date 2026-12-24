# Änderungen

## 1.36.0 (24. Dezember 2026)

Sicherheitsprüfung:

* Sonos: `getMediaURI`, `getMediaMetadata` und `getExtendedMetadata` antworten nur noch für Tracks, die eine Playlist in Sonos zeigt. Vorher bekam jeder, der Track-Nummern durchzählte, Titel und Dateiadresse aller Tracks, auch aus Playlists von Profil 2, aus inaktiven oder aus keiner. Eine Playlist in einer inaktiven Kategorie ist jetzt auch über ihre ID nicht mehr abrufbar. Ein Track, der aus der Playlist entfernt wurde, spielt damit auch aus einer alten Sonos-Warteschlange nicht mehr
* Anmeldung: Jeder Versuch zählt vor der Passwortprüfung, unter einer Sperre der Datenbank. Vorher kamen viele gleichzeitige Versuche an der Grenze von 5 vorbei. IPv6 zählt pro /64-Netz, ein Code gilt auch bei gleichzeitigen Anmeldungen genau einmal
* Anmeldung: Ein Gerät bekommt nach der ersten erfolgreichen Anmeldung das signierte Cookie `r1device` (1 Jahr, nur für die Verwaltung) und einen eigenen Zähler. Fehlversuche von Fremden sperren es nicht mehr aus. Ein neues Passwort oder TOTP-Geheimnis macht alle diese Cookies ungültig
* Tracks: Dateien mit unmöglichen Angaben im Kopf (etwa WAV mit 300 Kanälen) bekommen eine klare Meldung statt eines Datenbankfehlers
* Stream-Test, Logo-Abruf, Posting: Der Schutz vor internen Adressen vergleicht binär und kennt auch NAT64, 6to4, Teredo, IPv4 in IPv6-Schreibweise, Multicast und Testnetze. Hostnamen mit Prozent- oder Sonderzeichen werden abgelehnt, Umlaut-Domains bitte als `xn--…` eintragen
* Verwaltung: Ein Formular mit `csrf` als Liste führt zu „Sitzung abgelaufen“ statt zu einem Fehler 500
* hls.js 1.7.5, SortableJS 1.15.7. Keine Datenbank-Änderung
* Tests: neue Gruppe `auth`, auch mit 20 Anmeldungen zur selben Zeit in eigenen Prozessen. 413 Prüfungen

## 1.35.0 (3. Dezember 2026)

* Tracks: Die Bibliothek nimmt auch M4A, mit AAC (auch HE-AAC) oder ALAC, per Upload in der Verwaltung und über den FTP-Eingang. Dauer, Abtastrate, Bit und Kanäle kommen aus der Tonspur des MP4-Containers (bei HE-AAC die Rate nach SBR, bei ALAC aus dessen Konfiguration, auch über 65 kHz), Titel, Interpret (sonst Album-Interpret), Album und Cover aus den iTunes-Tags. Das Inhaltsverzeichnis darf vor oder nach dem Ton stehen. Abgelehnt werden Videos, kopiergeschützte Dateien und andere Codecs (etwa MP3 im MP4-Container)
* Sonos bekommt M4A als `audio/mp4`. Die Sonos-Doku für Musikdienste nennt AAC; ALAC spielt Sonos laut Doku aus der Musikbibliothek mit bis zu 24 Bit, über den Sonos-Dienst ist es ungetestet. Grenzen wie bisher: höchstens 48 kHz, Mono oder Stereo
* Verwaltung: Die Track-Angaben zeigen bei M4A den Codec, „M4A (AAC)“ oder „M4A (ALAC)“
* `/api/playlists`: `format` kann jetzt auch `m4a` sein
* Medienordner: `.m4a` mit MIME-Typ und langem Cache. Keine Datenbank-Änderung
* Tests: M4A-Dateien werden im Test gebaut (AAC, HE-AAC, ALAC mit 96 kHz, Index vorne und hinten, Video, Kopierschutz, MP3 im Container), der FTP-Eingang wird mit echten Dateien geprüft. 334 Prüfungen

## 1.34.0 (3. Dezember 2026)

* Tracks: Neben MP3 nimmt die Bibliothek FLAC und WAV (unkomprimiertes PCM), per Upload in der Verwaltung und über den FTP-Eingang. Dauer, Abtastrate, Bit und Kanäle kommen aus dem STREAMINFO von FLAC bzw. dem Format- und Datenblock von WAV; Titel, Interpret, Album und Cover aus den Vorbis-Kommentaren und dem eingebetteten Bild von FLAC, aus der INFO-Liste oder einem ID3-Block von WAV. WAV mit Fließkomma oder komprimiert wird abgelehnt
* Sonos spielt höchstens 48 kHz, FLAC mit bis zu 24 Bit, WAV mit 16 Bit, Mono oder Stereo. Dateien darüber kommen trotzdem in die Bibliothek und in `/api/playlists` für die App; die Verwaltung markiert sie mit „Spielt nicht auf Sonos“ und dem Grund, Sonos lässt sie aus (eine Playlist nur aus solchen Tracks fehlt dort ganz)
* Sonos bekommt je Track den passenden MIME-Typ (`audio/flac`, `audio/wav`). Die Sonos-Doku für Musikdienste nennt FLAC, aber kein WAV; WAV über den Sonos-Dienst ist ungetestet
* `/api/playlists`: neues Feld `format` je Track (`mp3`, `flac`, `wav`)
* Medienordner: `.flac` und `.wav` mit MIME-Typ und langem Cache wie `.mp3`. Schema 13, Tracks von vorher sind MP3
* Texte: „Tracks hochladen“ statt „MP3s hochladen“, in der Doku „Track-Playlists“ statt „MP3-Playlists“
* Tests: neue Gruppe `formats` mit selbst erzeugten FLAC-, WAV- und MP3-Dateien. 319 Prüfungen

## 1.33.0 (29. November 2026)

* Posting: Automatische Beiträge werden nach einer einstellbaren Zahl von Tagen bei Bluesky und Mastodon wieder gelöscht (Verwaltung, Posting, Bremsen: „Löschen nach“, 0 behält sie, höchstens 30). Das gilt auch für ältere Beiträge im Protokoll; Testbeiträge bleiben. Gelöscht wird nach und nach, höchstens 10 Beiträge je Viertelstunde, nach der Antwort auf Aufrufe der Web-App, von `/api/status` und auf Hörstatus-Meldungen, ohne Cron
* Ein schon von Hand gelöschter Beitrag zählt als gelöscht. Ein Beitrag einer anderen Mastodon-Instanz oder eines anderen Bluesky-Kontos wird nicht angefasst und als „nicht löschbar“ markiert. Fehler des Kontos (Anmeldung, Token, Bremse, Verbindung) warten auf den nächsten Lauf; andere Fehler zählen, nach 5 Versuchen bleibt der Beitrag stehen. Das Protokoll zeigt je Netzwerk „gelöscht am“ und den letzten Fehler
* Neue Beiträge speichern ihre ID bei Mastodon und ihre at://-Adresse bei Bluesky; ältere werden über ihre Adresse gefunden. Schema 12
* Tests: neue Gruppe `social`, Netzwerke als Stand-ins. 289 Prüfungen

## 1.32.4 (29. November 2026)

* Deezer-Playlists haben eine eigene Seite unter `/s/<id>` bzw. `/de/s/<id>` mit Link-Karte (Name, Beschreibung, Cover) und sich selbst als `canonical`. Die Seite zeigt die Kategorie der Playlist und öffnet den Hinweis mit dem Weg zu Deezer, im Player bleibt der erste Sender. Vorher zeigte der Link die Startseite

## 1.32.3 (29. November 2026)

* Senderseiten (`/s/<id>`, `/de/s/<id>`) nennen sich selbst als `canonical`, die Sprachvarianten zeigen auf dieselbe Senderseite in der anderen Sprache. Vorher war `canonical` die Startseite. Mastodon speichert eine Link-Karte unter dieser Adresse, deshalb überschrieb ein Post eines Senders die Karte der Startseite: Ein Link auf `1radioe.net/de/` zeigte danach Name, Beschreibung und Logo eines Senders

## 1.32.2 (25. November 2026)

Durchsicht der Issues #87 bis #98:

* YouTube: Am Ende eines Videos sprang die Web-App eins zu weit, das nächste Video wurde übersprungen. YouTube meldet das Ende doppelt (`onStateChange` und `infoDelivery`), beide lösten den Wechsel aus. Jetzt zählt das Ende einmal je Video und nur, wenn es gelaufen ist; ebenso eine Pause, damit eine verspätete Meldung des vorigen Videos das neue nicht anhält (#92)
* Radio, Wiederverbinden: Ein nicht erreichbarer Sender meldet seinen Fehler doppelt (Fehler-Ereignis und abgelehntes `play()`). Das plante zwei Versuche ein, zählte doppelt und konnte nach einer Pause in der ersten Sekunde doch noch neu verbinden. Jetzt wartet höchstens ein Versuch, und er entfällt, sobald der Stream von selbst weiterspielt (#89)
* Hörstatus: Während der Browser neu verbindet, meldet er nicht mehr „läuft“, nur bei echter Wiedergabe. Ein verpasster Herzschlag beim Puffern bleibt unter den 150 Sekunden, die ein Sender als laufend gilt; ein längerer Ausfall beendet die Sitzung von selbst und zählt nicht für „Zuletzt gehört“ oder Posting (#91)
* Ohne Senderliste (Datenbank nicht erreichbar oder kein Sender aktiv) bleiben Menü, Impressum, Datenverarbeitung, Sprachwahl und Links wie `/#impressum` nutzbar. Vorher startete das Menü nicht oder brach ab. Der Fuß zeigt die Links dann auch direkt (#90)
* Kategorie-Bilder: Das Raster aus Logos zeigt nur, was die jeweilige Liste in der Kategorie zeigt: die Web-App Ollis Sender, SoundCloud und Deezer, Sonos Ollis Sender und MP3-Playlists, die App die Einträge des gewählten Profils, der Admin alles Aktive. Jede Liste hat eine eigene Datei, keine löscht die einer anderen. Vorher konnten Logos von Cathys Sendern bei Olli erscheinen und umgekehrt. `stations.json` hat Format 4, damit Apps die neuen Bilder einmal laden (#87)
* YouTube-Sync: Je Playlist läuft ein Abgleich zur selben Zeit, der Admin wartet bis zu 30 Sekunden auf einen laufenden. Wird die Adresse während des Abrufs geändert oder die Playlist gelöscht, wird das Ergebnis verworfen (#93)
* Ein Eintrag mit dem Titel „Root“ bekommt die ID `root-2`: `root` ist die oberste Ebene in Sonos und der Web-App (#97)
* Status- und Titelabfragen der Web-App: höchstens eine Anfrage je Art zur selben Zeit, eine hängende gibt nach 15 Sekunden auf (#94)
* Bewusst nicht umgesetzt: Nach einem Deploy liefert eine alte Versionsadresse die neuen Module; das trifft nur einen Deploy im Moment des Ladens und bräuchte einen Build-Schritt (#95). Die YouTube-Zeitanzeige bleibt, der Aufwand ist nicht messbar (#96). Keine JavaScript-Testumgebung, die kritischen Fälle hängen am Browser (#98). Ein Video in zwei YouTube-Playlists (#88) folgt, sobald es eine zweite Playlist gibt
* Tests: neue Gruppe `covers`, dazu Sperre und Änderungen während des YouTube-Syncs und reservierte IDs. 250 Prüfungen

## 1.32.1 (25. November 2026)

Abschließender Audit (Code, Logik, Sicherheit, Leistung):

* Hörstatus und Posting nur für Ollis Sender: Ein Sender, der allein Cathy zugeordnet ist, setzte bisher „Olli hört“, wenn er auf anderem Weg gemeldet wurde (anonym über Sonos mit seiner ID, über Home Assistant mit Stream-Adresse oder Titel), und hätte danach gepostet. Jetzt nimmt `listen_report()` ihn nicht an, `/api/status` (laufend und zuletzt gehört) zeigt ihn nie, und `social_run()` postet nicht für ihn
* Senderseiten (`/s/<id>`): Die Weiterleitung nimmt nur einen sauberen Pfad dieser Seite, nie `//host` oder `/\host`, die Browser als andere Seite lesen. Über Apache war das praktisch nicht erreichbar, jetzt ist es ausgeschlossen
* Stream-Test, Logo-Abruf, Posting: Neben privaten und reservierten Netzen ist auch `100.64.0.0/10` (Carrier-NAT) gesperrt, das PHPs Filter durchließ
* `robots.txt`: `streams.xspf` wie `streams.m3u` ausgenommen
* Aufgeräumt: `/api/playlists` prüft die Tracks einmal statt zweimal, ein veralteter Kommentar in `app/catalog.php`, `json_logo()` war nur noch eine Hülle
* Geprüft und in Ordnung: Anmeldung (Passwort, TOTP mit Schutz gegen Wiederverwendung, Sperre nach Fehlversuchen, neue Sitzung beim Anmelden), CSRF bei jedem POST des Admins, Sitzungs-Cookies, Webhook (HMAC, ohne Secret kein Deploy), Schlüssel nur als SHA-256, Zugänge fürs Posting verschlüsselt (libsodium), Uploads (Größe, Sperre, Prüfung als MP3, zufällige Namen, keine Skripte im Medienordner), Text-Filter des Admins (nur erlaubte Tags, Links nur http, https, mailto oder relativ), SOAP ohne DTD, Ausgaben maskiert, keine HTML-Zeichenketten aus Daten in den Skripten, alle Anfragewerte typgeprüft. Lokal auf PHP 8.6 alle Seiten und Schnittstellen abgerufen, auch mit falschen Eingaben: keine Warnung, keine Deprecation
* Tests: 228 Prüfungen (neu: Adressfilter, Hörstatus nur für Ollis Sender)

## 1.32.0 (25. November 2026)

* Profile Olli und Cathy (für die Android-App 0.9): Jeder Sender und jede MP3-Playlist hat im Admin zwei Häkchen „Sichtbar für Olli / Cathy“, beide möglich; die Kacheln zeigen „+ Cathy“ bzw. „nur Cathy“. Alles Bisherige ist Ollis, Cathys Liste beginnt leer. Ollis Liste bleibt die öffentliche (Web-App, Sonos, `streams.m3u`, `streams.xspf`, `stations.json` ohne Profil), Cathys gibt es nur für die App. Kategorien folgen ihrem Inhalt, die Track-Bibliothek ist gemeinsam. Hörstatus, Posting und Datenverarbeitung bleiben Ollis. Neue Spalten `show_olli`, `show_cathy` (Schema 11), legt die App beim nächsten Aufruf selbst an
* `stations.json?profile=cathy`, ohne Schlüssel. Unbekanntes Profil: 400. Der ETag enthält das Profil. `sort` zählt jetzt zusammen mit den MP3-Playlists (Lücken, wo eine Playlist steht), Format 3
* Neu `/api/playlists` (Plan 0.8 der App): Playlists mit Tracks (Titel, Interpret, Album, Dauer, MP3-Adresse, Cover), in derselben Zählung wie die Sender. Immer mit dem Schlüssel des Profils: 401 ohne gültigen, 403 mit dem des anderen Profils. Leere Playlists und Tracks ohne Datei fehlen, wie in Sonos. ETag aus dem Inhalt
* Schlüssel mit Profil: Im Admin (Hörgeräte) wird ein Schlüssel für Olli (Hörstatus und Playlists) oder für Cathy (nur Playlists) erzeugt, die Liste nennt Cathys als „Schlüssel Cathy, nur Playlists“. Alle bisherigen Schlüssel sind Ollis. `POST /api/listen` mit Cathys Schlüssel: 403
* Seitentitel: „1radiœ · Ollis Lieblingsmusik“ bzw. „1radiœ · Ollie's favorite music“ statt „Radio, Mixe und Konzerte“
* Tests: neue Gruppe `profiles` (Zuordnung, Speichern und Prüfen im Admin, Listen beider Profile in Web-App, Sonos, XSPF und Katalog, Kategorien nach Inhalt, Playlists mit Tracks, gemeinsame Zählung, Schlüssel je Profil für Playlists und Hörstatus). 204 Prüfungen

## 1.31.1 (20. November 2026)

* Admin, System: Die öffentlichen Adressen nennen jetzt auch die Playlist für Eter (`/streams.xspf`)

## 1.31.0 (20. November 2026)

* Neu: `/streams.xspf`, alle Sender als XSPF-Playlist zum Import in Eter (Mac, iPad) und andere Player (#82). Dieselben Sender in derselben Reihenfolge wie `/streams.m3u`, in der Form, die Eter selbst exportiert: je Sender Name, Stream-Adresse und Logo. Sauberes XML auch bei Sonderzeichen und Steuerzeichen im Namen, `application/xspf+xml`, Dateiname `1radioe.xspf`, 5 Minuten Cache und ETag, 503 ohne halbe Datei, wenn die Datenbank fehlt. Ein Import ist eine Momentaufnahme, kein Abgleich
* Tests: neue Gruppe `xspf` (gültiges XML, Reihenfolge wie M3U, Sonderzeichen, nur aktive Streams, Logo nur wo vorhanden). 160 Prüfungen

## 1.30.2 (20. November 2026)

* `stations.json`: Kategorien tragen jetzt `description`, die Beschreibung aus dem Admin, damit die Android-App sie unter dem Namen zeigt wie die Web-App (API.md)
* Das ETag von `stations.json` enthält eine Formatnummer. Sie ändert sich einmalig mit diesem Update, damit Apps mit gespeicherter Liste die neue Fassung laden statt `304` zu bekommen

## 1.30.1 (20. November 2026)

* Lizenz: Apache License 2.0 statt MIT. Neu ist die Datei `NOTICE`: Wer 1radiœ weitergibt oder darauf aufbaut, muss sie mitliefern und damit 1radiœ von Oliver Eichhof als Ursprung nennen, außerdem geänderte Dateien kennzeichnen. Fassungen bis 1.30.0 bleiben für alle, die sie schon haben, unter MIT
* Vorgabetext „Über 1radiœ“: „Apache-Lizenz 2.0“ statt „MIT-Lizenz“ (live im Admin ebenso)

## 1.30.0 (19. November 2026)

Die beiden großen Skripte sind aufgeteilt, sichtbar ändert sich nichts:

* Web-App (`www/assets/app.js`, bisher rund 1.850 Zeilen) und Admin (`www/admin/assets/app.js`, rund 1.830 Zeilen) sind ES-Module ohne Build: `app.js` ist der Einstieg, die Teile liegen in `app/` (Web-App 13 Teile, Admin 8, je 40 bis 330 Zeilen). `core.js` hält, was alle brauchen, und importiert nichts. Jeder Teil deklariert beim Laden nur, seine Listener hängt `init()` an, der Einstieg ruft sie in der Reihenfolge auf, in der das alte Skript sie ausführte
* Version im Pfad statt in der Query: Der Einstieg kommt als `assets/v1.30.0/app.js`, `www/.htaccess` (und lokal `app/dev-router.php`) bildet das auf `assets/` ab. Die Module, die er relativ nachlädt, tragen so dieselbe Version, Browser behalten sie ein Jahr und mischen nach einem Deploy keine alten und neuen Teile. `modulepreload` für alle Teile spart die Wartezeit der Imports
* Die Teile verweisen nicht auf fremde Variablen beim Laden, außer auf `core` und im Admin auf den Bildeditor (der nur `core` braucht); eine Variable, die ein anderer Teil setzte (`mqPick`), liegt jetzt im gemeinsamen `state`
* CI: `node --check` prüft Module als Module
* Geprüft im Browser: Web-App auf Desktop und Handy (Skala, Liste, Kategorien, Abspielen, Tastatur, Info, Menü und Seiten, „Zuletzt von Olli gehört“, Balken mit Tooltip, YouTube mit laufender Zeit und nächstem Video) und Admin (Raster mit Tooltip, Editor mit Bildeditor, neuer YouTube-Eintrag, Kategorie, Tracks, Texte, Posting, System), ohne Fehler in der Konsole

## 1.29.1 (19. November 2026)

* Web-App: Das Fragezeichen mit den Tastenkürzeln steht jetzt unten rechts im Fuß, am rechten Rand des Inhalts. Daneben über der Senderskala war es zu eng mit „Zuletzt von Olli gehört“. Der Tooltip öffnet sich nach oben, rechtsbündig, der Pfeil zeigt auf den Knopf. Auf dem Handy bleibt es weg wie bisher

## 1.29.0 (19. November 2026)

* Täglicher Test der Streams: Der Server prüft jeden aktiven Sender einmal am Tag von selbst, mit demselben Test wie „Alle Streams prüfen“. Ohne Cron: Jeder Aufruf der Web-App und von `/api/status` testet nach der Antwort bis zu drei fällige Streams, nie getestete zuerst. Ein Fehlschlag wird sofort wiederholt, erst der zweite färbt den Punkt rot; ein roter Sender wird nach zwei Stunden erneut geprüft. Im Admin nennt der Tooltip am Punkt den Zeitpunkt, die Zeile unter „Sender“ die Zahl der Streams mit Problem
* Web-App: „Zuletzt von Olli gehört: <Sender>“, solange Olli gerade nichts hört. Auf breiten Bildschirmen rechts über der Senderskala, auf dem Handy über der Liste, der Name startet den Sender. Es zählt die neueste beendete Sitzung von mindestens fünf Minuten, kurzes Reinhören nicht. Aus den ohnehin gespeicherten Daten, ohne Verlauf und ohne Uhrzeit
* `/api/status` liefert dafür `last` (API.md)
* Tests: Auswahl und Ablauf des täglichen Tests (fällig, Reihenfolge, höchstens drei, Wiederholung, geänderte Adresse) und „zuletzt gehört“ (beendet, mindestens fünf Minuten, nicht laufend, nicht inaktiv). 146 Prüfungen

## 1.28.4 (19. November 2026)

Kleinigkeiten aus der vierten Durchsicht, nichts davon sichtbar:

* Upload: Prüfen und Anhängen eines Teils laufen unter einer Dateisperre. Kam derselbe Teil zweimal gleichzeitig an, hängten bisher beide an (die Datei war dann zu groß und der Upload scheiterte später). Jetzt kommt genau einer durch, der zweite bekommt „Upload unterbrochen“. Danach wird die Größe noch einmal geprüft (#72)
* Hörstatus: Die aufgelösten Streams aller Playlist-Sender kommen mit einer Abfrage statt einer je Sender (#70)
* `private_dir()` zeigt ohne `config.php` auf `1radioe-private/` im Checkout statt auf die Wurzel des Dateisystems (#73)
* Reihenfolge speichern nimmt jeden Sender nur einmal, an seiner ersten Stelle. „Jetzt läuft“ wartet höchstens zwei Sekunden, wenn gerade ein anderer Aufruf denselben Sender liest, und liefert sonst den letzten bekannten Titel (bisher bis zu acht Sekunden). Die Weiterleitung des Admins auf HTTPS nimmt nur einen gültigen Hostnamen (#75)
* Kommentar an der Sicherheitsrichtlinie der Web-App, warum `connect-src` HTTPS-Adressen erlauben muss: hls.js lädt HLS-Sender wie BBC Radio 1 in Firefox per Abruf (#74, bleibt so)
* YouTube: Steht ein Video zweimal in der Playlist, zählt es weiter einmal, jetzt aber mit dem Datum, an dem es zuletzt hinzugefügt wurde (bisher das des ersten Eintrags). Gefunden beim abschließenden Durchsehen
* Tests: neue Gruppe `stations` (Sender nach Stream-Adresse, aufgelöster Playlist und Titel, Reihenfolge mit Doppelten), `upload` prüft denselben Teil zweimal nacheinander und gleichzeitig aus zwei Prozessen. 127 Prüfungen

## 1.28.3 (19. November 2026)

* YouTube: Die Bilder der Videos heißen jetzt `yt-<id>-<hash>.jpg` (und `-s.jpg`), der Hash kommt vom Bild. Bisher behielten sie beim Neuladen nach 25 Tagen ihren Namen; hatte sich das Bild auf YouTube geändert, zeigten Browser bis zu ein Jahr lang das alte (Dateien in `media/` sind ein Jahr im Cache) und das Raster der Playlist blieb alt. Jetzt gibt es einen neuen Namen und damit ein neues Raster, das alte Bild wird gelöscht, sobald keine Playlist es mehr zeigt. Vorhandene Bilder bekommen den neuen Namen beim nächsten Neuladen (#65)
* Tests: `php tests/run.php`, einfaches PHP ohne Framework, mit eigener Datenbank und temporärem Ordner, ohne Netz. Geprüft werden Abgleich und Bilder der YouTube-Playlists mit nachgebauter API, auch ein neues Bild desselben Videos und geteilte Videos, dass YouTube nicht in Sonos, `streams.m3u` und `stations.json` landet, Uploads in Teilen und Adressen in Playlists. GitHub Actions lässt sie bei jedem PR und jedem Push auf `main` laufen, mit MariaDB 10.11 im Container (#67)
* `R1_CONFIG`: Auf der Kommandozeile nimmt die App eine andere `config.php`, nur für die Tests. Web-Aufrufe lesen die Variable nie

## 1.28.2 (19. November 2026)

* Web-App: Titel und Beschreibung nennen neben dem Radio auch DJ-Mixe und Konzerte („1radiœ · Ollis Radio, Mixe und Konzerte“, „1radiœ · Ollie's radio, mixes and concerts“), für Browser, Suchmaschinen und die Vorschau beim Teilen. Die Beschreibung sagt, dass alles im Browser spielt und das Radio auch auf Sonos und in VLC
* Vorgabetext „Über 1radiœ“ (gilt nur, solange im Admin nichts gespeichert ist): DJ-Mixe, Konzerte und Deezer-Playlists im ersten Absatz, YouTube neben SoundCloud bei den externen Diensten
* Vorgabetext „Datenverarbeitung“ ebenso: eigener Abschnitt zu YouTube (YouTube API Services, täglicher Abgleich über die Data API, Player erst nach dem Klick über youtube-nocookie.com, Links zur Datenschutzerklärung von Google und zu den Nutzungsbedingungen von YouTube), SoundCloud ist nicht mehr die einzige Ausnahme (#66). Live stand der Abschnitt schon seit 1.28.0 im Admin

## 1.28.1 (19. November 2026)

* Web-App, YouTube: Neben dem Kanal läuft beim Video im Player die Zeit mit, etwa „Kanal · 12:34 / 1:02:03“, auf der Bühne, im großen und im kleinen Player und in der Liste. Sie folgt dem, was der Player alle Viertelsekunde meldet, also auch einem Sprung im Video, pausiert ebenso. Vor dem Laden und bei den anderen Videos steht weiter die Länge
* Die Ziffern der Zeit haben eine Breite, damit die Zeile nicht zittert. Der Sperrbildschirm behält die feste Zeile

## 1.28.0 (19. November 2026)

YouTube-Playlists in der Web-App:

* Neu im Admin: „YouTube hinzufügen“ mit der Adresse einer Playlist. In der Web-App wird sie ein Stapel wie eine Kategorie, das zuletzt hinzugefügte Video zuerst, mit Kanal und Länge. Name, Beschreibung und Cover kommen aus dem Admin, ohne Cover ein Raster aus den ersten vier Videos
* Abgleich mit der YouTube Data API v3 einmal am Tag, nach der Antwort eines Seitenaufrufs, oder sofort mit „Jetzt abgleichen“. Private, gelöschte, nicht einbettbare und entfernte Videos fallen weg, bei einem Fehler bleibt die letzte Liste und der Editor nennt den Grund. Der API-Schlüssel steht verschlüsselt in der Datenbank wie die Zugänge fürs Posting
* Das Video spielt im Player von YouTube (`youtube-nocookie.com`) an der Stelle des Logos, 16:9 und mindestens 200 px hoch, wie YouTube es verlangt. Erst nach einem Klick auf „YouTube laden“, mit Link zu den Nutzungsbedingungen. Unsere Knöpfe und die Lautstärke steuern ihn über `postMessage`, ohne Skript von Google. Am Ende eines Videos folgt das nächste, ein nicht mehr verfügbares wird nach drei Sekunden übersprungen. Auf dem Handy pausiert es, wenn der große Player zugeht
* Bilder der Videos liegen in `media/` (`yt-<id>.jpg`, 640 × 360 px, und `-s.jpg`, 256 × 144 px), der Abgleich holt sie nach 25 Tagen neu (YouTube erlaubt solche Daten höchstens 30 Tage)
* Sonos, `streams.m3u` und `stations.json` lassen YouTube aus, kein Hörstatus, kein Posting
* Neue Tabelle `r1_youtube_videos` (Schema 10), legt die App beim nächsten Aufruf selbst an
* Kategorie-Raster nehmen die quadratische Mitte jedes Bildes, damit auch 16:9-Bilder passen
* Die Bühne bricht um, wenn Bild und Text nebeneinander keinen Platz haben

## 1.27.2 (19. November 2026)

* Web-App: „Alle Sender“ steht auf der obersten Ebene in derselben Pille wie der Weg zurück aus einer Kategorie. Bisher war es dort reiner Text, beim Öffnen einer Kategorie sprang die Seite um die Höhe der Pille
* Admin auf dem Handy: Die fünf Reiter passen in die Breite (weniger Abstand, etwas kleinere Schrift), auch auf 360 px breiten Handys. Bei großer Schrift auf dem Handy scrollt die Leiste seitlich, statt aus dem Bild zu laufen, der aktuelle Reiter bleibt sichtbar

## 1.27.1 (19. November 2026)

Aus einer zweiten Durchsicht (Issues #53 bis #60):

* Weiterleitungen beim Stream-Test, beim Auflösen von Playlists und beim Laden von Logos: Relative Ziele löst der Server jetzt auf wie ein Browser. `?token=x` behält den Pfad, bisher fiel der Dateiname weg. Endet die Adresse auf `/`, landet ein relatives Ziel in diesem Ordner statt einen darüber. `./` und `../` werden zusammengefasst (#58)
* HLS ohne `.m3u8` in der Adresse: Die Web-App lädt hls.js jetzt auch, wenn der Stream-Test HLS erkannt hat und die Adresse anders endet (`hls` in den Daten der Seite). Betrifft heute keinen Sender (#55)
* Hörstatus im eigenen Browser: Lehnt der Server eine Meldung ab, holt die Seite sofort den Status vom Server, statt bis zu 30 Sekunden „läuft“ zu zeigen. Ist der Schlüssel des Browsers im Admin widerrufen, meldet die Seite nichts mehr (#59)
* MP3-Upload: Der Server merkt sich beim Start die Größe der Datei (`<id>.size` neben `<id>.part`). Teile darüber hinaus lehnt er ab, importiert wird nur eine vollständige Datei (#54)
* HTTPS: `is_https()` und die Weiterleitung in `www/.htaccess` werten `X-Forwarded-Proto` nicht mehr aus. Den Header kann jeder schicken, und bei All-Inkl kümmert sich Apache selbst um TLS (#53)
* GitHub Actions prüft bei jedem PR und jedem Push auf `main` die Syntax aller PHP-Dateien (`php -l`) und der JavaScript-Dateien (`node --check`), siehe `.github/workflows/lint.yml` (#60)

## 1.27.0 (19. November 2026)

Aus dem Code-Audit, schnelleres Laden:

* Kleine Logos: Liste, Skala, Mini-Player und Dialoge zeigen Logos mit 44 bis 72 px, luden aber die Datei mit 600 px (bis 300 KB). Jetzt legt der Server beim ersten Aufruf daneben ein Bild mit 192 px an (`<name>-s.jpg` bzw. `.png`, 3 bis 5 KB), nur der große Player, der Sperrbildschirm, Sonos und die Link-Karten nehmen das große. Beim ersten Besuch spart das gut 1 MB. Ein neues Logo bekommt ein neues Bild, mit dem alten verschwindet auch sein kleines
* Schrift: Die Web-App lädt Mona Sans zugeschnitten als `R1Sans.woff2` (141 statt 301 KB): lateinische Zeichen, nur die genutzten Breiten (100 bis 112 %) und Gewichte (400 bis 900), ohne Stilsets. Die optische Größe bleibt, die Schrift sieht aus wie vorher. „Mona Sans“ ist ein reservierter Name der Lizenz (SIL OFL), deshalb heißt die veränderte Datei „R1 Sans“. Gebaut mit fontTools aus dem lokalen `design/build_font.py`
* Sender mit `.pls` oder `.m3u`: Ist die gemerkte Stream-Adresse älter als 6 Stunden, bekommt die Anfrage sofort die bekannte Adresse und der Server holt die Playlist erst nach der Antwort neu, nur eine Anfrage tut das. Bisher wartete die Seite (oder Sonos, `stations.json`, `streams.m3u`) bis zu 4 Sekunden pro Sender auf dessen Server
* Intern: `after_response()` in `app/bootstrap.php` erledigt Arbeit nach der Antwort, für das Posting und die Playlists

## 1.26.2 (19. November 2026)

Aus dem Code-Audit, kleine Fehler und Aufräumen:

* Web-App: Der Seitentitel bleibt der vom Server („1radiœ · Ollie's radio stations“, auf einer Senderseite der Sender). Bisher setzte das Skript ihn beim Laden und nach jeder Pause auf „1radiœ“, Suchmaschinen sahen dann den kurzen Titel. Während ein Sender spielt, nennt der Tab weiter den Sender
* Web-App ohne JavaScript: Der Hinweis zu Deezer erscheint nicht mehr als leerer Abschnitt unten auf der Seite
* Web-App: Skript, Stylesheet, Schrift und Icons kommen unter `/de/` von denselben Adressen wie auf der englischen Seite (`/assets/…` statt relativ). Wer die Sprache wechselt, lädt sie nicht noch einmal
* Browser-Cache: Dateien mit `?v=` in `assets/` und `admin/assets/` dürfen ein Jahr im Cache bleiben (sie bekommen mit jeder Version eine neue Adresse), alle anderen dort eine Woche. Bisher kamen sie ohne Angabe, Browser fragten dann oft neu nach
* `hreflang="x-default"` zeigt auf die englische Startseite
* Admin, Hörgeräte: Ein neuer Schlüssel erscheint allein (für die App) und als Zeile für `secrets.yaml` (Home Assistant), beide mit eigenem Kopieren-Button
* Texte im Admin: Links mit Backslash werden verworfen, Browser lesen `/\beispiel.de` als fremde Seite
* Ein gelöschter Sender lässt keine Zeilen für Hörstatus und Song mehr in der Datenbank zurück
* Aufgeräumt: veraltete Kommentare, zwei unbenutzte CSS-Regeln

## 1.26.1 (18. November 2026)

* Neue Datei `API.md`: die Schnittstellen für eine eigene App (Sender, Hörstatus lesen und melden, laufender Song) mit Beispielen, Feldern, Antwortcodes und Hinweisen
* `stations.json` nennt statt `ping_url` (eine Adresse, die es nie gab) jetzt `listen_url` (`/api/listen`)

## 1.26.0 (18. November 2026)

* Admin, Hörgeräte: Schalter „Nur Meldungen mit Schlüssel annehmen“. Ist er an, zählen für den Hörstatus nur Home Assistant, gemerkte Browser und Apps mit Schlüssel. Die anonymen Meldungen der Sonos-Lautsprecher (Start über `smapi.php`, Reporting Endpoint `report.php`) werden ignoriert, Wiedergabe und Antworten an Sonos bleiben unverändert. Schließt die Lücke, über die jeder einen Hörstatus und damit ein Posting hätte vortäuschen können. Standard aus, gespeichert in `r1_settings` (`listen.keyed_only`)

## 1.25.0 (18. November 2026)

**Für Suchmaschinen und Link-Karten**

* Startseite mit eigenem Titel („1radiœ · Ollis Radiosender“, englisch „1radiœ · Ollie's radio stations“) und ausführlicherer Beschreibung mit Senderbeispielen
* Vorschaubild `assets/og-image.png` (1200 × 630 px, Wortmarke auf Navy, aus Mona Sans) für die Startseite, als große Karte (`summary_large_image`). Senderseiten behalten ihr Logo als kleine Karte
* `canonical` je Sprache. Senderseiten (`?s=`) verweisen auf die Startseite ihrer Sprache, ihre Link-Karten bleiben
* Senderseiten tragen die Senderbeschreibung jetzt auch in der Beschreibung für Suchmaschinen
* `og:locale` (`de_DE`, `en_GB`) und ein Favicon in 192 px, weil Google Vielfache von 48 px will

## 1.24.6 (16. November 2026)

* Desktop: Der Tooltip eines Senders auf der Skala zeigt den vollen Namen und darunter die Beschreibung. Eine Kategorie zeigt ihre Beschreibung, ohne eine die Zahl der Sender

## 1.24.5 (16. November 2026)

* Desktop: Das Mausrad über Lautsprecher und Lautstärkeregler stellt die Lautstärke ein, eine Rastung sind 5 %, nach oben lauter. Ein Trackpad regelt in kleinen Schritten. Die Seite scrollt dabei nicht mit

## 1.24.4 (16. November 2026)

* Liste auf dem Handy: Eine Kategorie zeigt unter ihrem Namen ihre Beschreibung aus dem Admin, die Zahl der Sender nur noch, wenn sie keine Beschreibung hat. Screenreader hören die Zahl weiter
* Desktop: Das Mausrad scrollt die Senderskala seitwärts, wenn nicht alle Sender sichtbar sind, solange sie in die Richtung noch Platz hat. Am Ende und beim seitlichen Wischen auf dem Trackpad verhält sich die Seite wie gewohnt

## 1.24.3 (16. November 2026)

* `http://1radioe.net` leitet jetzt auf HTTPS weiter (301), nur für GET und HEAD, damit POST-Anfragen von Sonos oder Home Assistant ihren Inhalt nicht verlieren
* HSTS: HTTPS-Antworten tragen `Strict-Transport-Security: max-age=31536000`, ohne `includeSubDomains` und `preload`
* Datenverarbeitung neu geschrieben (im Admin, nicht im Code): Verantwortlicher, keine Server-Logs, kein Tracking, nur die Lautstärke im Browser, Abspielen direkt beim Sender, Hörstatus, SoundCloud mit Einwilligung per Klick, Deezer und andere Links, E-Mail über mailbox.org, Verwaltung, Hosting bei All-Inkl, Rechte und Beschwerde. Deutsch und Englisch

## 1.24.2 (15. November 2026)

* `rel="me"` für Ollies Mastodon-Profil (`https://norden.social/@olli`, Konstante `ME_LINKS` in `app/texts.php`): als `<link rel="me">` im Kopf der Web-App, auf Englisch und Deutsch. Damit kann Mastodon 1radioe.net im Profil als bestätigt anzeigen. Ein Link auf das Profil in den Texten aus dem Admin bekommt beim Speichern ebenfalls `rel="me"`

## 1.24.1 (15. November 2026)

* Hinweis zu den Balken unter „Über“: Der Satz „Mehr wird dabei nicht erfasst.“ (englisch „Nothing more is recorded.“) entfällt, er hat eher verwirrt

## 1.24.0 (15. November 2026)

**E-Mail-Adressen geschützt**

* E-Mail-Adressen in Über, Impressum und Datenverarbeitung stehen nicht mehr im HTML der Seite. Der Server ersetzt jede Adresse, ob `mailto:`-Link oder im Text, durch einen Platzhalter mit verschlüsselter Adresse (URL-kodiert, Base64, umgedreht), das Skript macht daraus beim Laden einen normalen `mailto:`-Link, im Fenster und im Menü. Adress-Sammler lesen ohne Skript und finden nichts, wie auf eichhof.me
* Im Admin bleibt alles gleich, die Adresse wird normal eingetragen. Ein Link mit eigenem Text behält ihn, Betreff im `mailto:` bleibt erhalten
* Ohne JavaScript steht an der Stelle „E-Mail-Adresse, sichtbar mit JavaScript“ (englisch „e-mail address, shown with JavaScript“)
* Deezer-Hinweis auf Deutsch: „Der Button öffnet sie …“ statt „Der Knopf …“

## 1.23.0 (15. November 2026)

**Lauftext für abgeschnittene Zeilen**

* Eine abgeschnittene Zeile läuft auf Abruf bis zum Ende, ruht kurz und springt zurück: am Desktop beim Darüberfahren oder bei Tastaturfokus (Zeilen der Liste, Songzeilen auf der Bühne), solange er dauert. Auf dem Handy laufen die Zeile des gewählten Senders in der Liste und die im angedockten Player einmal, sobald er spielt, die Songzeilen einmal beim Öffnen des großen Players
* Von selbst und dauerhaft bewegt sich nichts (WCAG 2.2.2), bei „Bewegung reduzieren“ gar nichts. Passt der Text, bewegt sich ebenfalls nichts
* Behoben: In der Liste auf dem Handy und im angedockten Player fehlte das „…“ am Ende abgeschnittener Zeilen, der Text war einfach gekappt. Die Zeilen waren Flex-Container, an denen `text-overflow` nicht greift
* Texte im Player werden nur noch neu gesetzt, wenn sie sich ändern, damit ein laufender Text nicht durch denselben Text zurückspringt

## 1.22.0 (15. November 2026)

**Für Suchmaschinen offen**

* `robots.txt` nach dem Vorbild von eichhof.me: Die Web-App darf gefunden werden, auf Englisch (`/`) und Deutsch (`/de/`). Gesperrt bleiben Admin, `/api/`, `smapi.php`, `/report/`, `deploy.php`, `streams.m3u` und die MP3-Tracks unter `/media/tracks/`, jeweils auch unter `/de/`. Wie bei eichhof.me ausgesperrt: Yandex, Baidu, Sogou, Ahrefs, Semrush, MJ12, DotBot, BLEXBot
* Der Header `X-Robots-Tag: noindex, nofollow` für die ganze Seite und das `noindex` der Web-App entfallen. Der Admin sagt weiter selbst `noindex`
* Keine PWA (Ollies Entscheidung): `icon-192.png` und `icon-512.png` entfallen wieder, das Icon für den Home-Bildschirm bleibt

## 1.21.1 (15. November 2026)

* Lange Beschreibungen unter dem Sendernamen liefen im großen Player auf dem Handy links und rechts aus dem Bildschirm. Jetzt bricht die Beschreibung um, höchstens auf zwei Zeilen, und endet dann mit „…“, auf dem Handy und am Desktop. Titel und Interpret eines Songs bleiben je eine Zeile und enden mit „…“, auch auf dem Handy

## 1.21.0 (15. November 2026)

**Herkunft der Sender**

* Neue Felder im Editor: „Land“ (Liste aller Länder, auf Deutsch benannt, gespeichert als ISO-Code) und „Ort“ (optional), für Sender und SoundCloud-Einträge. Datenbank Schema 9: Spalten `country` und `city`, beim ersten Aufruf angelegt
* „Über den Sender“ zeigt die Herkunft in einer eigenen Zeile mit Ortsmarke über der Website, etwa „Paris, Frankreich“. Den Ländernamen setzt der Browser in der Sprache der Seite ein (`Intl.DisplayNames`), auf Englisch „Paris, France“. Screenreader hören „Herkunft: …“. Ohne Eintrag fällt die Zeile weg
* `stations.json` hat die Felder `country` und `city`

## 1.20.0 (15. November 2026)

**Wortmarke und Icons**

* Die Wortmarke „1radiœ“ ist jetzt ein sauberes SVG mit echten Innenräumen, gebaut aus Mona Sans genau so, wie die Web-App sie bisher als Text gesetzt hat (Gewicht 900, Breite 100, Laufweite −0,035 em, Abstände aus HarfBuzz). „1radi“ in Textfarbe, das œ in Logo-Blau `#1a80b6`. Eingebettet über `brand_wordmark()` aus `app/brand.php`, ohne Abhängigkeit vom Laden der Schrift
* Web-App: oben links das SVG statt des Texts, gleich breit (106 px am Desktop, 94 px auf dem Handy), im hellen und dunklen Modus. Screenreader hören weiter „1radiœ, Startseite“
* Admin: dieselbe Wortmarke in der Leiste (führt zu „Sender“) und auf der Anmeldeseite, statt des alten Pixelbilds mit großer „1“. `www/admin/assets/logo.png` entfällt
* Icons: Favicon als SVG und PNG (weiße „1“ aus Mona Sans auf Navy, abgerundet), `apple-touch-icon.png` (180 px, volle Fläche, iOS rundet selbst) für den Home-Bildschirm, `icon-192.png` und `icon-512.png` für ein späteres PWA-Manifest. Gilt für Web-App und Admin

## 1.19.1 (15. November 2026)

* Deezer: Der Link aus der Web-App trägt wieder `universal_link=1`. Nur damit zeigt Deezer auf der Playlist-Seite „Playlist exportieren“ (zu Spotify, YouTube Music, Apple Music), das Bereinigen in 1.19.0 hatte das Angebot verschwinden lassen. Angehängt wird beim Ausliefern, gespeichert bleibt die reine Adresse, also gilt es auch für schon angelegte Einträge. Die Nutzernummer und das Tracking bleiben weg, sie braucht es dafür nicht
* Der Hinweis in der Web-App nennt jetzt Deezers eigenen Export statt TuneMyMusic und Soundiiz

## 1.19.0 (15. November 2026)

**Deezer-Playlists und ein Globus**

* Neue Eintragsart im Admin: „Deezer hinzufügen“, oben und in jeder Kategorie. Eingetragen wird der Link zur Playlist, auch der Teilen-Link aus der App (`link.deezer.com`). Der Server folgt ihm und speichert `https://www.deezer.com/playlist/<id>`, ohne Tracking-Parameter und ohne die Nutzernummer im Parameter `host`. Name, Cover und Beschreibung legt Ollie selbst fest. Kachel mit „↗ Deezer“
* Die Web-App spielt Deezer nicht ab. Die Kachel trägt einen Pfeil nach außen statt des Stapels, ein Klick öffnet einen Hinweis: die Playlist spielt bei Deezer, „Zu Deezer“ öffnet sie im neuen Tab oder in der App, und Werkzeuge wie TuneMyMusic oder Soundiiz übertragen sie in andere Dienste. Das Radio läuft weiter, Vor und Zurück überspringen Deezer-Einträge, eine Senderseite `/s/<id>` gibt es für sie nicht
* Sonos, `streams.m3u` und `stations.json` lassen Deezer aus, kein Hörstatus, kein Posting
* „Über den Sender“: Statt „Website:“ steht ein Globus mit Europa und Afrika vor der Adresse. Screenreader hören weiter „Website: …“
* Admin: SoundCloud und Deezer teilen sich ein Linkfeld mit eigener Beschriftung und Hilfe

## 1.18.4 (14. November 2026)

* Die Beschreibung des Senders steht immer unter dem Namen, auch vor dem Abspielen und beim Pausieren, auf der Bühne und im großen Player. Sobald der Stream einen Song meldet, ersetzen Titel und Interpret sie. Bisher erschien sie erst beim Spielen und nur bei Sendern ohne Song

## 1.18.3 (14. November 2026)

* Desktop: Der ⓘ-Knopf neben dem Sendernamen zeigt „Über den Sender“ im selben Tooltip wie das Fragezeichen mit den Tastaturkürzeln, statt im Tooltip des Browsers. Er erscheint rechts vom Knopf, damit er keinen zweizeiligen Namen verdeckt, und nur in zu schmalen Fenstern darunter. Sichtbar beim Darüberfahren und bei Fokus per Tastatur. Screenreader lesen den Text als Namen des Knopfs
* Der ⓘ-Knopf sitzt mittig zur Höhe des Namens, bei zweizeiligen Namen also zwischen den Zeilen statt auf der ersten

## 1.18.2 (14. November 2026)

* Handy: Die Überschrift „Alle Sender“ über der Liste ist ausgeblendet, sie hatte kein Gegenstück, weil Kategorien in der Liste aufklappen. Für Screenreader bleibt sie als Überschrift der Liste
* Desktop: „Über den Sender“ ist jetzt ein kleiner runder ⓘ-Knopf direkt neben dem Sendernamen, wie oben rechts im großen Player auf dem Handy. Die Pille unter dem Player entfällt, dort steht nur noch die Lautstärke

## 1.18.1 (14. November 2026)

**Tastatur und Screenreader**

* Die Ziffern 1 bis 0 wählen einen Sender nur noch, wenn der Fokus im Player oder in der Senderauswahl steht. Einzelne Zeichen als Kürzel würden sonst bei Spracheingabe Sender starten (WCAG 2.1.4). Leertaste, Pfeiltasten und Esc wirken weiter überall, das Fragezeichen erklärt es
* Screenreader hören jetzt, welcher Sender läuft: Eine Statusmeldung außerhalb von Bühne und großem Player sagt Sender und Zustand an („FIP, Verbindet“, dann „Live“), bei gleichem Sender nur den Zustand, einen zweiten Verbindungsversuch nicht doppelt. Beim Laden der Seite bleibt sie still. Bisher kam nur der Zustand, und auf dem Handy gar nichts, weil die Bühne dort ausgeblendet ist
* Der Lautstärkeregler nennt seinen Wert in Prozent (`aria-valuetext`)
* Der versteckte Text am Logo („1radiœ, Startseite“) ist auf der englischen Seite jetzt Englisch
* SoundCloud: Bühne und großer Player blenden Zurück, Play/Pause und Vor aus, der Player von SoundCloud hat eigene Knöpfe. Der angedockte Player auf dem Handy behält seine. Leertaste und Pfeiltasten wirken weiter. Stand der Fokus auf den ausgeblendeten Knöpfen, wandert er zum Knopf „SoundCloud laden“ oder auf den Platz des Players

## 1.18.0 (14. November 2026)

**SoundCloud in der Web-App**

* Neue Eintragsart im Admin: „SoundCloud hinzufügen“, oben und in jeder Kategorie. Eingetragen wird der Link zum Track, Name, Cover und Beschreibung legt Ollie selbst fest. Kurzlinks (`on.soundcloud.com`) löst der Server auf, Tracking-Parameter fallen weg. Kachel mit „☁ SoundCloud“
* Die Web-App spielt SoundCloud im offiziellen Player von SoundCloud. Vorher ein Hinweis mit „SoundCloud laden“, erst der Klick lädt den Player, die Zustimmung gilt für den Besuch und wird nicht gespeichert. „Mehr dazu“ öffnet die Datenverarbeitung. Am Desktop auf der Bühne, auf dem Handy im großen Player
* Die eigenen Knöpfe, die Leertaste, Vor und Zurück und die Lautstärke steuern den Player über `postMessage`, SoundClouds Skript wird nicht geladen. Am Ende eines Tracks folgt der nächste SoundCloud-Eintrag der Liste. Status „Spielt“, die Beschreibung steht wie bei Sendern ohne Song
* Kein Hörstatus, kein Posting, keine Songabfrage für SoundCloud. Sonos, `streams.m3u` und `stations.json` lassen die Einträge aus, die API-Bedingungen von SoundCloud erlauben dort nichts davon
* Sicherheitsrichtlinie der Web-App: `frame-src https://w.soundcloud.com`
* Standardtexte: Datenverarbeitung mit einem Abschnitt zu SoundCloud, Über 1radiœ nennt SoundCloud als einzige Ausnahme

## 1.17.1 (14. November 2026)

* Lautstärke am Desktop: Am Lautsprecher-Symbol stehen jetzt vier Schallwellen, je eine für ein Viertel der Lautstärke. Beim Ziehen am Regler wird die nächste Welle sichtbar und wächst ein Stück aus dem Lautsprecher heraus, die übrigen bleiben als blasser Umriss. Ohne Inline-Stile, die Sicherheitsrichtlinie der Seite bleibt, wie sie ist

## 1.17.0 (14. November 2026)

* Schickt ein Stream keinen Song mit, zeigt die Web-App stattdessen die Beschreibung des Senders aus dem Admin: im Player unter dem Namen, im angedockten Player und in der Liste statt „Live“ und auf dem Sperrbildschirm. Sie erscheint erst, wenn der Server geantwortet hat, damit bei Sendern mit Songs nicht kurz die Beschreibung aufblitzt. Ohne Beschreibung bleibt es bei „Live“

## 1.16.1 (13. November 2026)

* Die englische Seite ist jetzt ganz englisch: Status (Ready, Connecting, Live, Paused, No connection), „All stations“, „About the station“, die Tastenkürzel im Fragezeichen, Hinweise, Website und fehlende Beschreibung im Info-Fenster sowie die Vorlesetexte für Screenreader. Die Texte stehen in `app/webapp.php`, die des Skripts kommen über die Seitendaten. Nur die Senderbeschreibungen gibt es weiter nur einmal

## 1.16.0 (13. November 2026)

**Englisch und Deutsch, Menü auch am Desktop**

* `1radioe.net` ist Englisch, `1radioe.net/de/` Deutsch. `.htaccess` reicht jede Adresse unter `/de/` ohne `/de` weiter, die Seite liest die Sprache aus der Adresse. So funktionieren dort auch Senderseiten, Playlist und Abfragen. `/de` bekommt seinen Schrägstrich
* Ist Deutsch die erste Sprache des Browsers, leitet `1radioe.net` auf `/de/` um. Englisch im Menü führt auf `/?lang=en`, dort gibt es keine Umleitung. Kein Cookie
* Übersetzt sind Menü, Titel, Beschreibung, die Info an den Balken („Ollie is listening to …“) und die Texte aus dem Admin. Status, Knöpfe und Senderbeschreibungen bleiben vorerst, wie sie sind
* Das Menü gibt es jetzt auch am Desktop, 520 px breit, mit Über, Impressum, Datenverarbeitung und dem Sprachumschalter. Er nimmt den Sender im Player mit. „Über 1radiœ“ oben und die Links unten entfallen, die Links gibt es nur noch ohne JavaScript
* Englische Standardtexte für Über, Impressum (Legal notice) und Datenverarbeitung (Data processing). Ohne eigenen englischen Text zeigt die englische Seite den eigenen deutschen
* Posting: `{link}` zeigt bei Mastodon (Sprache `de`) auf `/de/s/<id>`, bei Bluesky (`en`) auf `/s/<id>`
* Senderseiten leiten mit vollständigem Pfad weiter (`/de/s/<id>` auf `/de/?s=<id>`)
* Kategorien: Das Stapel-Symbol ist größer, ragt über die Ecke und steht in Logo-Blau mit Rand, damit es auch auf dunklen Bildern auffällt

## 1.15.1 (13. November 2026)

* Web-App: Kategorien zeigen ihr eigenes Bild aus dem Admin statt eines Rasters aus den Logos darin. Ohne eigenes Bild zeigen sie die Collage, die der Server aus den ersten Logos baut, wie in Sonos. Ein kleines Stapel-Symbol oben rechts kennzeichnet sie als Kategorie, auf der Skala und in der Liste

## 1.15.0 (13. November 2026)

**Texte im Admin**

* Neuer Reiter „Texte“: Über 1radiœ, Impressum und Datenverarbeitung lassen sich im Admin bearbeiten, je auf Deutsch und Englisch. Ein schlichter Editor ohne fremde Bibliothek mit Absatz, Zwischenüberschrift, fett, kursiv, Listen und Links. Eingefügter Text kommt ohne Formatierung an
* Der Server bereinigt jeden Text (`app/texts.php`): erlaubt sind `p`, `h3`, `strong`, `em`, `a`, `ul`, `ol`, `li` und `br`. Links nur zu `http`, `https`, `mailto` oder relativ auf dieser Seite, externe öffnen in einem neuen Tab. Skripte, Bilder, Stile und Ereignis-Attribute fallen weg
* Gespeichert in `r1_settings`, ohne Änderung an der Datenbank. Ohne eigenen Text gilt der bisherige als Standard, „Auf Standard zurücksetzen“ stellt ihn wieder her. Englisch ist vorbereitet und gilt, sobald es die Web-App auf Englisch gibt
* Die Web-App zeigt die Texte in den Pop-ups am Desktop und im Menü auf dem Handy. Der Hinweis zu den Balken unter „Über“ steht jetzt am Ende und bleibt fest im Code, weil er das Symbol selbst zeigt

## 1.14.1 (13. November 2026)

* Web-App: Die Info „Olli hört gerade …“ an den Balken im Player steht jetzt rechts daneben statt darüber und verdeckt den Sendernamen nicht mehr. Ist rechts kein Platz, erscheint sie wie bisher oben. An der Skala und in der Liste bleibt sie oben
* Korrektur zu 1.12.0: Sonos meldet eine Pause doch, mit einem `final` wenige Sekunden danach (getestet am Büro-Lautsprecher). Der frühere Test lief an einem Lautsprecher, der schon vor dem Reporting Endpoint pausiert war. Es fehlt nur die Meldung jede Minute. `README.md` und der Hilfetext unter Hörstatus im Admin sagen das jetzt richtig

## 1.14.0 (13. November 2026)

* HLS-Streams (`.m3u8`, etwa BBC Radio 1) spielen jetzt auch in Firefox. Firefox kann HLS im `<audio>`-Element nicht, Safari, Chrome und die Handy-Browser schon. Für Firefox lädt die Web-App dann `www/assets/vendor/hls.light.min.js` (hls.js 1.7.4, Apache-2.0) von diesem Server nach, nur bei HLS-Sendern und nur in Browsern ohne eigene HLS-Wiedergabe. Der Ton kommt weiter direkt vom Sender
* Sicherheitsrichtlinie der Web-App: `connect-src` erlaubt zusätzlich `https:`, damit hls.js Playlist und Stücke beim Sender holen kann, `media-src` zusätzlich `blob:` für die Übergabe an `<audio>`
* `README.md`: Abschnitt zu HLS, hls.js bei den mitgelieferten Bibliotheken

## 1.13.0 (13. November 2026)

* Nur noch eine Playlist: `/streams.m3u`. M3U mit Namen verstehen VLC, Apple Music, foobar2000 und praktisch alle Player. `/streams.pls` entfällt, manche Apps lasen eine PLS mit mehreren Einträgen ohnehin als einen Sender mit Ersatz-Streams. Ebenso entfällt `/s/<id>.m3u`, die Playlist eines einzelnen Senders, seit 1.12.3 nirgends mehr verlinkt. Beide Adressen antworten mit 410
* „Über 1radiœ“, Admin unter „Öffentliche Adressen“ und `README.md` nennen nur noch `streams.m3u`
* Web-App am Desktop: Die Namen unter den Logos auf der Skala dürfen zwei Zeilen lang sein, abgeschnitten wird erst danach. „BBC Radio 1 Dance“, „lounge-radio.com“ und „Seven Inch Soul“ sind so ganz lesbar

## 1.12.3 (13. November 2026)

* In der deutschen Web-App heißt es jetzt „Olli“ statt „Ollie“: „Olli hört gerade“ an den Balken und in der Info dazu, „Ollis Radiosender“ in Titel und Beschreibung, „Ein Projekt von Olli.“ unter Über und „nur für Olli selbst“ unter Datenverarbeitung. Die englische Fassung wird „Ollie“ schreiben
* `README.md` ebenso
* „Über den Sender“ zeigt keinen Link „Als Playlist für VLC“ mehr. Die Zeile darunter erscheint nur noch, wenn der Sender eine Website hat. Die Adresse `/s/<id>.m3u` funktioniert weiter, die Listen aller Sender unter „Über 1radiœ“ bleiben

## 1.12.2 (13. November 2026)

* Fehler behoben: Die Web-App zeigte auf 1radioe.net nie, dass Ollie einen Sender hört. Ihre Abfrage `GET /api/status` mit `Accept: application/json` bekam von Apache 406, weil MultiViews die Adresse ohne Endung selbst `status.php` zuordnete und den Dateityp mit dem `Accept`-Header verglich, bevor die Weiterleitung griff. `www/.htaccess` schaltet MultiViews jetzt ab. Lokal fiel das nicht auf, weil der eingebaute PHP-Server MultiViews nicht kennt

## 1.12.1 (13. November 2026)

* Hörstatus über Home Assistant: Der Server erkennt einen Sender jetzt auch am Titel. Der erste echte Test lief ins Leere, weil FluxFM von `channels.fluxfm.de` auf wechselnde Streaming-Server umleitet und der Lautsprecher die neue Adresse meldet. Sonos zeigt Sender aus 1radiœ als „<Titel> • <Beschreibung>“, Home Assistant liefert das als `media_channel`. `POST /api/listen` nimmt dafür `title` an, die Adresse hat weiter Vorrang
* `README.md`: `rest_command` schickt `title` mit, die Automation meldet Adresse und Titel und vermeidet Warnungen bei fehlenden Attributen

## 1.12.0 (13. November 2026)

**Hörstatus über Home Assistant**

* Der Test mit echten Lautsprechern zeigte: Sonos meldet über den Reporting Endpoint bei Live-Streams nur ein `update` kurz nach dem Start und ein `final` beim Senderwechsel. Die Meldung jede Minute bleibt aus, Pause und Stopp meldet Sonos gar nicht. Einstellen lässt sich das weder im Portal noch in `getMediaURI`
* Neu: Home Assistant meldet den Hörstatus. `POST /api/listen` nimmt dafür einen Schlüssel im Header `X-1radioe-Token` an und statt der Senderkennung auch eine `url`, wie sie ein Sonos-Lautsprecher spielt. Der Server findet den Sender über die Sonos-Adresse oder die Stream-Adresse, auch mit Vorsätzen wie `aac://` und bei Playlist-Stationen über den aufgelösten Stream. Eine Adresse, die zu keinem Sender gehört, wird mit `{"station": null}` beantwortet
* Admin, System, Hörgeräte: „Schlüssel erzeugen“ legt einen Schlüssel für Home Assistant an. Er erscheint nur einmal, fertig als Zeile für `secrets.yaml`. Die Tabelle zeigt, ob ein Gerät ein Browser ist oder einen Schlüssel hat
* Mit eingeschaltetem Diagnose-Log steht jede Meldung von Home Assistant im Log, mit Gerät, Adresse und erkanntem Sender
* `README.md`: Einrichtung in Home Assistant mit `rest_command` und Automation, der Abschnitt zu Sonos beschreibt, was Sonos wirklich meldet

## 1.11.2 (13. November 2026)

* Menü auf dem Handy: Über, Impressum und Datenverarbeitung öffnen sich jetzt im Menü selbst statt als Pop-up. Der Pfeil oben links führt zurück zur Übersicht, das X schließt das Menü. Die Leiste mit Pfeil und X bleibt beim Scrollen stehen
* Escape und die Zurück-Geste unter Android führen von einem Text erst zur Übersicht, dann schließt das Menü
* Links wie `/#impressum` öffnen auf dem Handy das Menü mit diesem Text, am Desktop wie bisher das Pop-up. Wird das Fenster breiter, während ein Text im Menü offen ist, wechselt er ins Pop-up
* Das Menü ist etwas breiter (bis 420 px), damit sich die Texte gut lesen
* Die Texte stehen weiter nur einmal in `www/index.php`, das Menü übernimmt sie aus den Pop-ups

## 1.11.1 (13. November 2026)

* Web-App auf dem Handy: Oben rechts sitzt statt „Über“ ein Burger-Menü. Es fährt von rechts herein und enthält Über, Impressum und Datenverarbeitung. Geschlossen wird es mit dem drehenden X wie bei den Pop-ups, mit Escape oder einem Tipp daneben
* Ein Link im Menü schiebt das Menü hinaus und öffnet dann das Pop-up. Dieses Verhalten ist vorläufig
* Die Links unten auf der Seite entfallen auf dem Handy, am Desktop bleiben sie
* „Datenschutz“ heißt jetzt überall „Datenverarbeitung“. Das Pop-up ist unter `/#datenverarbeitung` erreichbar, alte Links auf `/#datenschutz` öffnen es weiterhin

## 1.11.0 (13. November 2026)

**Hörstatus über die Wiedergabe-Meldungen von Sonos**

* Der erste echte Test zeigte: Sonos meldet den Start über `getMediaURI`, schickt danach aber kein `reportPlaySeconds` mehr. Diese SMAPI-Meldungen sind bei Sonos abgekündigt, neue Integrationen bekommen sie nicht. Der Hörstatus erlosch deshalb nach zweieinhalb Minuten, obwohl der Sender weiterlief
* Neu: `report.php` unter `https://1radioe.net/report/v2.3` nimmt die Meldungen an, die Sonos an den Reporting Endpoint der Integration schickt (`POST …/timePlayed`). Ein `update` hält den Sender auf „läuft“, ein `final` beendet den Status. Der Sender wird über `id`, `objectId`, `contextId` oder die Kennung in `mediaUrl` erkannt
* Das Diagnose-Log zeigt jede Meldung mit allen Feldern, die Sonos schickt, und der Adresse. Wie Sonos Live-Streams meldet, lässt die Dokumentation offen, der erste Test zeigt es
* Admin, System: Die Werte für das Portal nennen jetzt auch den Reporting Endpoint
* `DEPLOY-SETUP.md` Schritt 8 und `README.md`: Reporting Endpoint mit Version 2.3 eintragen

## 1.10.3 (13. November 2026)

* Posting: Bluesky und Mastodon haben je einen eigenen Text und eine eigene Sprache, zum Beispiel Englisch für Bluesky und Deutsch für Mastodon. Das Sprachkürzel geht als `langs` an Bluesky und als `language` an Mastodon. Die Platzhalter-Knöpfe fügen in den zuletzt bearbeiteten Text ein, die Hashtags bleiben gemeinsam
* Bisher gespeicherter Text und Sprache gelten nach dem Update für beide Netze, bis sie geändert werden. Neu eingerichtet beginnt Bluesky mit einem englischen Text
* Ohne Beschreibung am Sender heißt die Link-Karte bei Bluesky in anderen Sprachen als Deutsch „Listen live on 1radiœ“
* Ein falsches Sprachkürzel wird jetzt gemeldet, statt still durch `de` ersetzt zu werden

## 1.10.2 (13. November 2026)

* Admin, System: Neuer Bereich „Sonos-Adressen“ zeigt, unter welcher Adresse Sonos den Dienst aufruft, wann zuletzt und wie oft. Er zählt auch ohne Diagnose-Log und ohne IP-Adressen. So sieht man, wann eine alte Adresse wie `eichhof.co/1radioe/smapi.php` nicht mehr gebraucht wird
* Das Diagnose-Log hat eine Spalte „Adresse“. Einträge ohne Adresse stammen von einer älteren Version, zum Beispiel der alten Installation
* Datenbank: Schema 8 mit der Spalte `endpoint` im Log und der Tabelle `r1_endpoints`. Die alte Installation an derselben Datenbank läuft weiter
* `DEPLOY-SETUP.md`: Die alte `smapi.php` wird in Schritt 8 durch eine Datei ersetzt, die den neuen Code einbindet. Damit bekommen Lautsprecher an alten Adressen sofort den neuen Stand, und in Schritt 9 kann die alte Installation bis auf diese Datei weg

## 1.10.1 (13. November 2026)

* Web-App: Die Leertaste ist jetzt immer Play und Pause, auch direkt nach einem Klick auf einen Knopf. Bisher blieb der Fokus nach einem Klick auf „Nächster Sender“ auf dem Knopf, und die Leertaste sprang einen Sender weiter. Wer per Tab-Taste auf einem Knopf steht, drückt ihn mit der Leertaste wie gewohnt. Gedrückt halten schaltet nicht mehr mehrfach um, und nach dem Verstellen der Lautstärke greift die Leertaste ebenfalls

## 1.10.0 (12. November 2026)

**Song im Player, Info am Hörstatus**

* Schickt ein Stream Titel und Interpret mit (ICY-Metadaten), zeigt die Web-App beides beim Hören: im Player unter dem Sendernamen, im angedockten Player und in der Liste statt „Live“, auf dem Sperrbildschirm und in den Mediensteuerungen
* Der Server liest die Titel aus dem Stream (`/api/nowplaying?id=<id>`), weil Browser sie nicht aus dem Audio holen können. Höchstens alle 20 Sekunden je Sender, Streams ohne Titel nur alle 5 Minuten, parallele Anfragen warten auf eine Abfrage. HLS wird übersprungen
* Robust gegen leere Titel vor dem eigentlichen Song, Latin-1, Apostrophe im Namen und zusätzliche Felder wie `json=`. Ein Titel, der nur den Sendernamen wiederholt, wird nicht gezeigt, der Sendername als Interpret entfällt
* `stations.json` nennt die Adresse als `nowplaying_url`
* Die Mint-Balken „Ollie hört gerade“ zeigen beim Darüberfahren eine Info mit dem Sender, an Kategorien mit dem Sender darin. Auf Touch-Geräten zeigt ein Tipp auf die Balken die Info, statt den Sender zu starten
* Datenbank-Schema 7, wieder nur ergänzend

## 1.9.0 (12. November 2026)

**Posting zu Bluesky und Mastodon**

* Neuer Bereich „Posting“ im Admin. Läuft ein Sender nach einer Wartezeit noch, egal ob auf Sonos oder im Browser, geht ein Beitrag an Bluesky und Mastodon
* Bremsen: Schalter „Automatisch posten“, Wartezeit (Standard 3 Minuten), Sperrfrist je Sender (6 Stunden), Höchstzahl pro Tag (4). Im Sender-Editor lässt sich ein Sender vom Posten ausnehmen und mit eigenen Hashtags versehen
* Textvorlage mit `{sender}`, `{link}`, `{website}` und `{hashtags}`, Vorschau für beide Netzwerke mit Längenprüfung. Zu lange Beiträge verlieren Hashtags von hinten
* Bluesky mit Handle, App-Passwort und frei wählbarem PDS, Links und Hashtags als Facets, Link-Karte mit Senderlogo. Mastodon mit Instanz und Access-Token, Sichtbarkeit wählbar, Zeichengrenze wird von der Instanz gelesen
* App-Passwort und Token verschlüsselt gespeichert (libsodium, Schlüssel `secret_key` in `config.php`)
* „Verbindung prüfen“ und „Testbeitrag senden“, Protokoll der letzten Beiträge mit Links und Fehlern
* Der Beitrag läuft nach der Antwort an Sonos oder den Browser, eine Meldung wartet nie auf Bluesky oder Mastodon
* Senderseiten: `1radioe.net/s/<smapi_id>` öffnet die Web-App mit diesem Sender im Player, mit Open-Graph-Tags für Link-Karten. Auf dem Handy steht der Sender gleich im angedockten Player, Kategorien öffnen sich
* Der Hörstatus merkt sich, seit wann ein Sender läuft. System → Hörstatus zeigt das an
* Die Skala springt beim Laden zuverlässig zum aktuellen Sender, auch wenn er außerhalb des sichtbaren Bereichs liegt
* Datenbank-Schema 6, wieder nur ergänzend

## 1.8.0 (12. November 2026)

**Hörzugang: Hören im Browser zählt für den Hörstatus**

* Nach dem Login bietet der Admin an, den Browser zum Hören zu merken, mit einem Namen wie „Firmenrechner“. Der Browser bekommt ein eigenes Cookie `r1listen` (180 Tage, verlängert sich bei Benutzung, `HttpOnly`, `SameSite=Lax`). Es erlaubt nur Meldungen an `/api/listen` und führt nie in die Verwaltung. Die Admin-Sitzung bleibt so kurzlebig wie bisher
* Gespeichert wird nur die Prüfsumme des Cookies. System → Hörgeräte zeigt alle Geräte mit „zuletzt benutzt“ und lässt sie widerrufen, auch „Hier nicht mehr merken“ für den aktuellen Browser
* Mit gemerktem Browser meldet der Player in der Web-App „läuft“ beim Start und jede Minute, „aus“ bei Pause, Fehler, Senderwechsel und beim Schließen des Tabs. Der eigene Status erscheint sofort, ohne auf die nächste Abfrage zu warten
* Nur in diesem Browser zeigt die Web-App oben „Hören wird erfasst“. Ein Klick pausiert die Erfassung für die laufende Sitzung
* `POST /api/listen` prüft Cookie und Herkunft (`Origin`), „läuft“ braucht zusätzlich den Header `X-1radioe: 1`. „aus“ kommt auch ohne ihn an, weil `sendBeacon` beim Schließen keine eigenen Header senden kann
* Besucher ohne Cookie melden nie etwas
* Auf der Skala endet die Nadel jetzt über den Status-Balken statt sie zu verdecken

## 1.7.0 (12. November 2026)

**Web-App mit Player auf 1radioe.net**

* Startseite mit allen aktiven Sendern. Am Desktop steht der Player in der Mitte, darunter die Sender als Skala mit Nadel. Kategorien öffnen eine eigene Skala, „Alle Sender“ führt zurück. Passen nicht alle Sender in die Breite, erscheinen Pfeile zum Blättern
* Auf dem Handy eine Liste mit aufklappbaren Kategorien, nach dem ersten Start ein angedockter Player, der sich zur Vollansicht aufziehen lässt
* Player: Play/Pause, Vor/Zurück mit Umlauf innerhalb der Ebene, auf der der Sender gestartet wurde, Lautstärke (bleibt im Browser gespeichert, auf iOS ausgeblendet, weil Seiten sie dort nicht ändern dürfen), „Über den Sender“ mit Beschreibung, Website und Einzel-Playlist
* Robuste Wiedergabe: Pausieren legt auf, Abspielen verbindet neu am Live-Punkt. Bei Abbruch, Fehler oder Stillstand verbindet der Player mit wachsendem Abstand neu (1, 2, 5, dann alle 10 Sekunden, rund zwei Minuten lang) und zeigt „Verbindet“
* Media Session: Medientasten, Mediensteuerung von Chrome und Sperrbildschirm mit Sendername und Logo
* Tastatur am Desktop: Leertaste Play/Pause, Pfeiltasten Vor/Zurück, 1 bis 0 Direktwahl, Esc zurück zu allen Sendern. Erklärt im (?) über der Skala
* Hörstatus: kleine Mint-Balken am Sender, den Ollie gerade hört, auch am Ordner einer Kategorie und im Player. Abfrage alle 30 Sekunden und beim Zurückkehren zum Tab
* Pop-ups „Über 1radiœ“, Impressum und Datenschutz, Impressum und Datenschutz noch mit Platzhaltern. Direkt verlinkbar als `/#impressum`, `/#datenschutz`, `/#about`
* Hell als Grundversion, im Dark Mode automatisch Navy. Schrift Mona Sans (SIL OFL 1.1), lokal eingebunden
* Ohne JavaScript eine schlichte Liste mit Links zu den Streams
* Strenge Content Security Policy, keine externen Ressourcen, `Referrer-Policy: no-referrer`, `noindex`

## 1.6.0 (12. November 2026)

**Playlist-Dateien und Sender als JSON**

* `/streams.m3u` und `/streams.pls`: alle aktiven Sender in der Reihenfolge des Admins, zum Beispiel für VLC unter „Netzwerkstream öffnen“. Die Einträge zeigen direkt auf die Original-Streams, `.pls` und `.m3u` der Sender sind aufgelöst
* `/s/<id>.m3u`: ein einzelner Sender als Playlist
* `/api/stations.json`: alle aktiven Sender mit Beschreibung, Website, Kategorie, Reihenfolge, Stream und Logo samt Prüfsumme, für eine eigene App. Mit `If-None-Match` kommt `304`, solange sich nichts geändert hat
* MP3-Playlists und Tracks bleiben Sonos vorbehalten und erscheinen in keiner dieser Ausgaben
* Neues Feld „Website des Senders“ im Editor, für „Über den Sender“ in der Web-App
* Der Stream-Test prüft, ob ein Stream per HTTPS erreichbar ist. Bei `http://` probiert er dieselbe Adresse mit `https://` und bietet sie zur Übernahme an. „Alle Streams prüfen“ speichert das Ergebnis, Sender ohne HTTPS tragen im Raster die Marke „HTTP“
* Systemseite: neuer Bereich „Öffentliche Adressen“ mit Kopier-Knopf

## 1.5.0 (12. November 2026)

**Hörstatus, Kern und Sonos**

* Die App merkt sich, welche Sender gerade laufen: je Sender nur der Zeitpunkt der letzten Meldung und ob danach „aus“ kam. Kein Gerät, keine Quelle, keine IP-Adresse, keine Haushaltskennung von Sonos
* Ein Sender gilt als laufend, solange seine letzte Meldung jünger als 150 Sekunden ist. Fehlt das „aus“, erlischt der Status von selbst
* Sonos meldet über SMAPI: `getMediaURI` für einen Sender startet den Status, `reportPlaySeconds` wird jetzt mit `interval` 60 beantwortet und hält ihn am Leben, `reportPlayStatus` beendet ihn. Tracks und Playlists lösen nichts aus
* `GET /api/status` liefert die laufenden Sender als JSON, ungecacht
* Admin, System: Tabelle „Hörstatus“ zum Testen, aktualisiert sich alle 10 Sekunden
* Das Diagnose-Log zeigt bei Wiedergabe-Meldungen die übergebenen Werte (`seconds`, `status`) und ob der Status gesetzt wurde
* Datenbank Version 5: Spalten `website` und `https_ok` für Sender, Tabellen `r1_listen_status` und `r1_listen_devices`. Alles additiv, die alte Installation läuft mit derselben Datenbank weiter
* Lokale Entwicklung: `app/dev-router.php` bildet die Adressen ohne Dateiendung für den eingebauten PHP-Server nach

**Noch mit echtem Sonos zu prüfen** (Diagnose-Log einschalten, einen Sender starten, ein paar Minuten laufen lassen, stoppen):

1. Kommt `reportPlaySeconds` bei Live-Streams überhaupt, und etwa jede Minute?
2. Muss dafür im Sonos-Entwicklerportal unter Service Configuration eine Reporting-Fähigkeit eingeschaltet werden?
3. Ruft Sonos `getMediaURI` auch ohne Wiedergabe auf, etwa beim Vorladen?
4. Was kommt beim Stoppen: `reportPlayStatus`, `setPlayedSeconds` oder nichts?

## 1.4.0 (12. November 2026)

**Umzug nach 1radioe.net, ohne neue Funktionen**

* Neue Struktur: Programmcode in `app/` außerhalb des Web-Verzeichnisses, Web-Verzeichnis `www/` mit Admin und SMAPI-Endpunkt. Logos, Cover und Tracks liegen in `www/media/` und gehören nie ins Repository
* Automatisches Ausrollen: Ein Push auf `main` ruft per GitHub-Webhook `deploy.php` auf. Nach geprüfter Signatur bringt `git reset --hard` den Server auf den neuen Stand, Uploads bleiben unberührt. Secret und Deploy-Log liegen in `1radioe-private`, die Einrichtung steht in `DEPLOY-SETUP.md`
* Keine Indexierung: `robots.txt` sperrt Suchmaschinen, dazu der Header `X-Robots-Tag: noindex, nofollow`
* Die Systemseite zeigt fehlende Logo-, Cover- und Track-Dateien, praktisch nach dem Kopieren der Medien
* `base_url` darf leer bleiben, die Adresse ergibt sich dann aus der Anfrage. So teilen sich alte und neue Installation während des Umzugs eine Config
* Die Config-Vorlage liegt als `config.sample.php` im Hauptordner des Repositorys
* Der automatische Umzug von Medien aus 1.0 und 1.1.0 entfällt
* MIT-Lizenz

## 1.3.0 (8. November 2026)

* **Kategorien:** Sender und Playlists lassen sich in Kategorien wie „Lounge“ zusammenfassen. In Sonos erscheint eine Kategorie als Ordner mit ihren Einträgen. Im Admin gibt es dafür eine eigene Ansicht mit Drag & Drop, „Vorhandene zuordnen“ und das Feld „Kategorie“ im Editor. Ohne eigenes Bild bekommt eine Kategorie ein Raster aus den ersten vier Logos. Leere Kategorien zeigt Sonos nicht an, beim Löschen einer Kategorie bleiben ihre Einträge erhalten. Favoriten und Wecker in Sonos laufen weiter, weil sich die Kennungen der Sender nicht ändern
* Kleine Akzentschrift auf Navy (zum Beispiel „♫ 3 Tracks“, „Playlist“, Links) in Mint `#9ac7bf` aus der Farbpalette von oliver eichhof, alles Klickbare bleibt im Logo-Blau `#1a80b6`

## 1.2.1 (8. November 2026)

* Alle Blautöne der Oberfläche sind jetzt das Logo-Blau `#1a80b6`: auch Beschriftungen wie „♫ 3 Tracks“ und „Playlist“ (vorher ein helleres `#4db0e6`) und der Zuschnittrahmen im Bildeditor (vorher das Standardblau von Cropper.js). Beim Überfahren behält der Hauptknopf seine Farbe und hebt sich leicht an

## 1.2.0 (8. November 2026)

**Oberfläche**

* Logo und Favicon neu aus der Vorlage erstellt, die Farben der Oberfläche stammen jetzt aus dem Logo: Navy `#0b1328`, Weiß `#fcfcfd`, Blau `#1a80b6`
* Logo und Favicon tragen die Version in der Adresse, damit der Browser nach einem Update nicht das alte Bild zeigt
* Leere Playlists erscheinen ausgegraut mit „leer“, weil Sonos sie nicht anzeigt
* Nach einer Änderung der Stream-Adresse erinnert der Editor an den Stream-Test

**Fehler behoben**

* „Logo entfernen“ für einen nicht vorhandenen Sender endete mit einem internen Fehler
* Scheiterte nach dem Speichern eines neuen Senders der Logo-Upload, legte erneutes Speichern den Sender doppelt an
* Eine geänderte Stream-Adresse behielt das Testergebnis und die Playlist-Markierung der alten Adresse
* MP3-Tags mit ungültigem UTF-8 oder Steuerzeichen konnten die Trackliste leer bleiben lassen oder die Antwort an Sonos unlesbar machen
* Scheiterte beim Import das Speichern in der Datenbank, blieb die MP3 verwaist im Track-Ordner und fehlte im FTP-Eingang
* Fehlte eine Logo-Datei auf dem Server, bekam Sonos eine leere Bildadresse

**Verbesserungen**

* Doppelte MP3s werden am Inhalt erkannt und nicht zweimal gespeichert. Fehlt die Datei eines Tracks auf dem Server, stellt ein erneuter Upload derselben MP3 sie wieder her
* MP3-Tags in Windows-1252 und fälschlich als Latin-1 markiertes UTF-8 werden richtig gelesen
* Der FTP-Import überspringt Dateien, die gerade noch hochgeladen werden
* Die Größe der Upload-Teile richtet sich nach den Grenzen des Servers
* Sonos bekommt keine leeren Playlists und keine Tracks mehr, deren Datei fehlt
* Ein Stream-Test im Editor wird beim Speichern übernommen, auch bei neuen Sendern
* Logos, Cover und MP3s dürfen ein Jahr im Cache bleiben, ihre Dateinamen ändern sich bei jeder Änderung
* Das Datenbank-Update läuft auch über den Sonos-Endpunkt und ist gegen parallele Aufrufe gesperrt
* Die Bildverarbeitung prüft vorher den Speicherbedarf, und bricht der Server trotzdem ab, kommt eine verständliche Meldung statt einer leeren Antwort
* Kein HSTS-Header mehr: die App legt keine Regeln für die ganze Domain fest
* Stream-Test und Logo-Download prüfen auch IPv6-Adressen auf interne Netze
* Die Systemseite prüft zusätzlich die PHP-Erweiterung `mbstring`

## 1.1.1 (8. November 2026)

* Logos, Cover und Tracks liegen in `1radioe-media` neben der App, FTP-Eingang und Upload-Puffer in `1radioe-private`. Vorhandene Dateien zieht die App beim ersten Aufruf automatisch um, ein Update darf den Ordner `1radioe` also komplett ersetzen
* Fehlende Dateien werden als fehlend angezeigt statt als kaputtes Bild

## 1.1.0 (8. November 2026)

* Playlists aus eigenen MP3s: Upload in Teilen oder per FTP, Titel, Interpret, Album und Cover aus den MP3-Tags, Reihenfolge per Drag & Drop, Bibliothek mit Tracks in mehreren Playlists

## 1.0.0 (7. November 2026)

* SMAPI-Dienst mit Verwaltung: Sender anlegen, Stream-Test mit Formaterkennung, Logo-Editor, Reihenfolge per Drag & Drop, Login mit Passwort und TOTP, Diagnose-Log
