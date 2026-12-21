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
        'saved' => ':count cellen opgeslagen.',
        'copied' => ':count cellen gekopieerd.',
        'skipped' => ':count cellen zijn overgeslagen omdat ze niet gewijzigd kunnen worden.',
        'too_many' => 'Je kunt maximaal :limit cellen tegelijk wijzigen.',
        'failed' => 'Er is niets opgeslagen. Controleer de gemarkeerde cellen.',
    ],

    'pagination' => [
        'next' => 'Volgende',
        'page_of' => 'Pagina :current van :last',
        'per_page' => 'Per pagina',
        'previous' => 'Vorige',
        'showing' => ':from tot :to van :total resultaten',
    ],
];
