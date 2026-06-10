<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'AI Writer for CKEditor',
    'description' => 'Adds an AI Text Generator button to CKEditor using Azure OpenAI',
    'category' => 'be',
    'author' => 'Oliver Kroener',
    'author_email' => 'ok@oliver-kroener.de',
    'author_company' => 'https://www.oliver-kroener.de',
    'state' => 'stable',
    'version' => '2.0.3',
    'constraints' => [
        'depends' => [
            'typo3' => '12.4.0-14.99.99',
            'rte_ckeditor' => '12.4.0-14.99.99',
            'ok_ai_base' => '1.0.0-1.99.99',
        ],
    ],
];
