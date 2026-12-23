<?php

use ErnestDefoe\GroupMessages\Database\Tables;
use Illuminate\Database\Schema\Builder;

// Forums on 2.2.1 or earlier: move our reactions and replies to their new names, rows and all.
// Only a table that is ours moves (fof/reactions 2.1.2's dialog_message_reactions has other
// columns and is left alone), and a run that broke off carries on when migrate runs again.
return [
    'up' => function (Builder $schema) {
        Tables::move($schema, Tables::OLD_REACTIONS, Tables::REACTIONS, ['message_id', 'reaction'], ['message_id', 'user_id', 'reaction'], [Tables::class, 'reactions']);
        Tables::move($schema, Tables::OLD_REPLIES, Tables::REPLIES, ['message_id', 'reply_to_id'], ['message_id'], fn ($table) => Tables::replies($table));
    },
    // Nothing to undo: the old names may belong to another extension by now. Removing the
    // extension drops the new tables through their create migrations.
    'down' => function (Builder $schema) {
    },
];
