<?php

// Overrides of Filament's own panel strings (merged over the package's file, key by key).
return [

    'rich_editor' => [
        'tools' => [
            // The story editor's paperclip adds a picture (App\Filament\Support\StoryImages), not any file.
            'attach_files' => 'Picture',
        ],
    ],

];
