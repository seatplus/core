<?php

return [
    'array' => '„:attribute“ muss eine Liste sein.',
    'boolean' => '„:attribute“ muss wahr oder falsch sein.',
    'exists' => 'Der Wert für „:attribute“ ist ungültig.',
    'filled' => '„:attribute“ muss ausgefüllt sein.',
    'in' => 'Der Wert für „:attribute“ ist ungültig.',
    'integer' => '„:attribute“ muss eine ganze Zahl sein.',
    'max' => [
        'array' => '„:attribute“ darf höchstens :max Einträge haben.',
        'numeric' => '„:attribute“ darf höchstens :max sein.',
        'string' => '„:attribute“ darf höchstens :max Zeichen haben.',
    ],
    'min' => [
        'array' => '„:attribute“ braucht mehr Einträge (mindestens :min).',
        'numeric' => '„:attribute“ muss mindestens :min sein.',
        'string' => '„:attribute“ braucht mindestens :min Zeichen.',
    ],
    'missing' => '„:attribute“ darf nicht angegeben werden.',
    'present' => '„:attribute“ muss angegeben werden.',
    'required' => '„:attribute“ muss ausgefüllt sein.',
    'required_if' => '„:attribute“ muss ausgefüllt sein, wenn „:other“ :value ist.',
    'required_unless' => '„:attribute“ muss ausgefüllt sein, außer „:other“ ist :values.',
    'string' => '„:attribute“ muss ein Text sein.',
    'unique' => '„:attribute“ ist bereits vergeben.',

    'custom' => [
        'explanation' => [
            'required_if' => 'Bitte begründe die Ablehnung.',
        ],
        'location_id' => [
            'unique' => 'Dieser Standort hat bereits einen Namen.',
        ],
    ],

    'attributes' => [
        'character_id' => 'Charakter',
        'character_ids' => 'Charaktere',
        'character_ids.*' => 'Charakter',
        'comment' => 'Kommentar',
        'corporation_id' => 'Corporation',
        'decision' => 'Entscheidung',
        'explanation' => 'Begründung',
        'expression' => 'Zeitplan',
        'job' => 'Job',
        'locale' => 'Sprache',
        'location_id' => 'Standort',
        'name' => 'Name',
        'permissions' => 'Berechtigungen',
        'permissions.*' => 'Berechtigung',
        'search' => 'Suche',
        'solar_system_id' => 'Sonnensystem',
        'stages' => 'Prüfungsstufen',
        'type' => 'Typ',
    ],
];
