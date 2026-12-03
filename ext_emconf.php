<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Update Status',
    'description' => 'Shows the latest TYPO3 update and the remaining support period for the currently installed version in the backend and provides the data via API.',
    'category' => 'be',
    'author' => 'Serjosha Brodesser',
    'state' => 'beta',
    'version' => '0.9.0',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.5.99',
            'typo3' => '13.4.0-14.3.99',
            'backend' => '13.4.0-14.3.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
