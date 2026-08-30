<?php

return [
    'ok_ai_writer_generate' => [
        'path' => '/ok-ai-writer/generate',
        'target' => \OliverKroener\OkAiWriter\Controller\AiTextController::class . '::generateAction',
        'access' => 'public',
    ],
    'ok_ai_writer_translate' => [
        'path' => '/ok-ai-writer/translate',
        'target' => \OliverKroener\OkAiWriter\Controller\AiTextController::class . '::translateAction',
        'access' => 'public',
    ],
    // Model + prompt lists for the AI Text dialog. Not public: only a logged-in
    // backend user may see which endpoints and prompts exist.
    'ok_ai_writer_options' => [
        'path' => '/ok-ai-writer/options',
        'target' => \OliverKroener\OkAiWriter\Controller\AiTextController::class . '::optionsAction',
    ],
];
