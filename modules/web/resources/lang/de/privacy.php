<?php

return [
    'summary' => 'Seatplus ist auf Datenschutz ausgelegt und gibt Betreibern die technischen Mittel für einen DSGVO-konformen Betrieb.',
    'highlights' => [
        'identity' => 'Seatplus fragt weder nach E-Mail-Adresse noch nach Klarname oder Passwort. Du meldest dich mit EVE Online an.',
        'access' => 'Der Zugriff hängt von Rollen ab (RBAC) und ist auf einzelne Corporations, Allianzen und Charaktere begrenzt.',
        'scopes' => 'Der Betreiber legt fest, welche ESI-Scopes nötig sind. CCP fragt dich, bevor du sie freigibst.',
        'tokens' => 'Deine EVE-Tokens werden verschlüsselt gespeichert.',
        'services' => 'Seatplus nutzt keine Analyse- oder Werbedienste.',
        'hosting' => 'Jede Instanz wird von ihrem Betreiber gehostet. Das Seatplus-Projekt erhält keine Daten daraus.',
        'erasure' => 'Auf deine Anfrage kann der Betreiber deine Daten gezielt löschen.',
    ],
    'sections' => [
        'account' => [
            'title' => 'Dein Account',
            'text' => 'Seatplus speichert ID und Name jedes Charakters, mit dem du dich anmeldest, welche Charaktere zum selben Account gehören, einen Hash von CCP, der sich ändert, wenn ein Charakter den EVE-Account wechselt, deine Sprache, deine Rollen, die freigegebenen ESI-Scopes und den verschlüsselten EVE-Token.',
        ],
        'characters' => [
            'title' => 'Daten deiner Charaktere',
            'text' => 'Je nach freigegebenen Scopes importiert Seatplus Assets und ihre Orte, Kontakte, Contracts, Wallet, Skills und Skill-Warteschlange, Corporation-Rollen und EVE-Mails mit vollem Text. Darin können auch andere Spieler vorkommen, zum Beispiel der Absender einer Mail. Öffentliche Daten wie die Corporation-Historie werden ebenfalls importiert.',
        ],
        'corporations' => [
            'title' => 'Daten von Corporations',
            'text' => 'Mit dem Token eines berechtigten Mitglieds importiert Seatplus Daten einer Corporation: Wallets, Kontakte und die Mitgliederverfolgung. Diese enthält letzte An- und Abmeldung, Ort und Schiff jedes Mitglieds, auch von Mitgliedern, die Seatplus nie benutzt haben. Directors sehen dieselben Daten im Spiel.',
        ],
        'purposes' => [
            'title' => 'Wofür die Daten genutzt werden',
            'text' => 'Die Daten dienen dazu, Corporations und Allianzen zu verwalten, Zugriffe zu steuern, die nötigen Scopes der Mitglieder zu prüfen und Bewerbungen zu bearbeiten.',
        ],
        'access' => [
            'title' => 'Wer die Daten sieht',
            'text' => "Du siehst die Daten deiner eigenen Charaktere. Andere sehen Daten, wenn eine Rolle in Seatplus oder eine Corporation-Rolle im Spiel es erlaubt.\nRecruiter sehen die Charaktere einer offenen Bewerbung. Bewirbst du dich mit dem ganzen Account, können sie Seatplus auch in deinem Namen benutzen, solange die Bewerbung offen ist.\nSuperuser sehen alles und können Seatplus im Namen jedes Nutzers benutzen.",
        ],
        'recruitment' => [
            'title' => 'Bewerbungen',
            'text' => 'Seatplus speichert Bewerbungen, Kommentare und Entscheidungen der Recruiter und die Zeit deiner Mitgliedschaft. Diese Einträge bleiben nach der Entscheidung bestehen.',
        ],
        'recipients' => [
            'title' => 'Wer Daten erhält',
            'text' => 'CCP, das Unternehmen hinter EVE Online, wickelt die Anmeldung ab und beantwortet die Abfragen der EVE-Daten. Dein Browser lädt Porträts und Logos von images.evetech.net, einem Server von CCP, der dabei deine IP-Adresse erhält. Weitere Empfänger wie den Hoster nennt der Betreiber.',
        ],
        'storage' => [
            'title' => 'Wie lange die Daten bleiben',
            'text' => "Die meisten Daten haben kein Ablaufdatum. Widerrufst du den Zugriff bei CCP, kann Seatplus keine Daten dieses Charakters mehr importieren. Bereits gespeicherte Daten bleiben.\nLöscht der Betreiber deine Daten, sind sie in Backups enthalten, bis diese entfernt werden.\nGespeicherte Daten gehören zum Charakter. Wechselt ein Charakter den EVE-Account, kann sich der neue Besitzer anmelden und die Daten sehen.",
        ],
        'browser' => [
            'title' => 'Cookies und Logs',
            'text' => 'Seatplus setzt nur Cookies, die es braucht: für die Sitzung, zum Schutz von Formularen und damit du angemeldet bleibst. Dein Browser speichert außerdem Anzeigeeinstellungen wie den Dunkelmodus. Serverlogs können IP-Adressen, Charakter-IDs und Charakternamen enthalten.',
        ],
        'plugins' => [
            'title' => 'Plugins',
            'text' => 'Der Betreiber kann Plugins installieren, die weitere Daten verarbeiten. Er beschreibt sie selbst.',
        ],
        'rights' => [
            'title' => 'Deine Rechte',
            'text' => 'Gilt die DSGVO, kannst du vom Betreiber Auskunft über deine Daten verlangen, ebenso ihre Berichtigung, Löschung, Einschränkung oder Übertragung, und du kannst ihrer Nutzung widersprechen. Du kannst dich auch bei einer Datenschutzbehörde beschweren.',
        ],
    ],
    'suggested_text' => <<<'TEXT'
        Bitte prüfe diese Standardwerte einer Seatplus-Installation und ersetze den Text in Klammern.

        Rechtsgrundlage: [zum Beispiel berechtigte Interessen, und welche]
        Hosting: [Anbieter und Land]
        Weitere Empfänger und Übermittlung außerhalb der EU: [keine, oder welche]
        Datenschutzbehörde: [Name]

        Backups: Jedes Update erstellt ein Vollbackup der Datenbank. Neue Installationen löschen Backups nach 90 Tagen. Ältere Installationen behalten sie, bis der Betreiber eine Grenze setzt.
        Serverlogs: Die Logs sind nach Größe begrenzt, nicht nach Zeit (5 Dateien zu je 10 MB pro Container).
        Cookies: Die Sitzung endet nach 120 Minuten ohne Aktivität. Das Cookie, mit dem du angemeldet bleibst, gilt 400 Tage.
        TEXT,
];
