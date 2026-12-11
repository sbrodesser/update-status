<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Update Status',
    'description' => 'Shows the latest TYPO3 update and the remaining support period for the installed TYPO3 version in the backend. Provides information about releases and support periods of TYPO3 major versions via a PHP API.',
    'category' => 'be',
    'author' => 'Serjosha Brodesser',
    'state' => 'beta',
    'version' => '0.11.0',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.5.99',
            'typo3' => '13.4.0-14.3.99',
            'backend' => '13.4.0-14.3.99',
        ],
        'conflicts' => [],
        'suggests' => [
            'reports' => '13.4.0-14.3.99',
            'scheduler' => '13.4.0-14.3.99',
        ],
    ],
];
