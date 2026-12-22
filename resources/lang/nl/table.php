<?php

declare(strict_types=1);

return [
    'columns' => 'Kolommen',
    'no_results' => 'Geen resultaten gevonden.',
    'row' => 'rij',
    'rows' => 'rijen',
    'search' => 'Zoeken',

    'bulk_actions' => [
        'title' => 'Bulk acties',
        'selected_simple' => ':count :type geselecteerd',
        'selected_count' => ':count geselecteerd',
        'clear_selection' => 'Selectie wissen',
        'select_this_page' => 'Deze pagina selecteren (:count)',
        'select_all_results' => 'Alle :total resultaten selecteren',
        'confirm' => 'Weet je zeker dat je deze actie op de geselecteerde rijen wilt uitvoeren?',
        'error' => 'Er is iets misgegaan bij het uitvoeren van de actie.',
        'choose' => 'Maak een keuze',
        'apply' => 'Toepassen',
        'cancel' => 'Annuleren',
    ],

    'export' => [
        'button' => 'Exporteren',
        'yes' => 'Ja',
        'no' => 'Nee',
    ],

    'filters' => [
        'any' => 'Altijd',
        'custom' => 'Aangepaste periode',
        'from' => 'Van',
        'to' => 'Tot en met',
        'toggle' => 'Filters',
        'presets' => 'Snelfilters',
        'only' => 'Alleen',
        'only_option' => 'Alleen :label',
        'clear_all' => 'Alles wissen',
        'min' => 'Min',
        'max' => 'Max',
    ],

    'date_presets' => [
        'today' => 'Vandaag',
        'upcoming' => 'Komend',
        'past' => 'Verleden',
        'this_week' => 'Deze week',
        'last_week' => 'Vorige week',
        'next_week' => 'Volgende week',
        'this_month' => 'Deze maand',
        'last_month' => 'Vorige maand',
        'next_month' => 'Volgende maand',
        'this_year' => 'Dit jaar',
    ],

    'layout' => [
        'toggle' => 'Weergave',
        'table' => 'Lijst',
        'grid' => 'Tegels',
        'spreadsheet' => 'Rekenblad',
    ],

    'sort' => [
        'label' => 'Sorteren op',
        'default' => 'Standaardvolgorde',
        'asc' => ':column, oplopend',
        'desc' => ':column, aflopend',
    ],

    'select_row' => ':label selecteren',

    'row_actions' => [
        'error' => 'Er is iets misgegaan bij het uitvoeren van de actie.',
    ],

    'reorder' => [
        'error' => 'Er is iets misgegaan bij het opslaan van de nieuwe volgorde.',
    ],

    'inline_edit' => [
        'edit' => ':column bewerken',
        'error' => 'Er is iets misgegaan bij het opslaan van deze waarde.',
        'forbidden' => 'Je mag deze waarde niet wijzigen.',
        'not_found' => 'Deze rij bestaat niet meer of valt buiten bereik.',
    ],

    'spreadsheet' => [
        'label' => 'Rekenblad',
        'saved' => 'Cellen opgeslagen: :count.',
        'copied' => 'Cellen gekopieerd: :count.',
        'skipped' => 'Overgeslagen omdat ze niet gewijzigd kunnen worden: :count.',
        'too_many' => 'Je kunt maximaal :limit cellen tegelijk wijzigen.',
        'failed' => 'Er is niets opgeslagen. Controleer de gemarkeerde cellen.',
        'open_row' => 'Rij :number openen',
    ],

    'search_syntax' => [
        'help' => 'Zoeksyntax',
        'open_help' => 'Toon de zoeksyntax',
        'intro' => 'Typ een filter en een waarde om de resultaten te beperken, zoals:',
        'exclude' => 'Sluit uit met een min',
        'quote' => 'Zet waarden met spaties tussen aanhalingstekens',
        'either' => 'Scheid waarden met een komma voor de een of de ander',
        'value' => 'waarde',
        'suggestions' => 'Suggesties',
        'unknown_key' => 'Onbekend filter ":key".',
        'unknown_value' => 'Onbekende waarde ":value" voor :label.',
        'invalid_number' => '":value" is geen getal voor :label.',
        'invalid_date' => '":value" is geen datum voor :label.',
        'invalid_value' => '":value" is geen geldige waarde voor :label.',
        'did_you_mean' => 'Bedoelde je ":suggestion"?',
    ],

    'pagination' => [
        'next' => 'Volgende',
        'page_of' => 'Pagina :current van :last',
        'per_page' => 'Per pagina',
        'previous' => 'Vorige',
        'showing' => ':from tot :to van :total resultaten',
    ],
];
