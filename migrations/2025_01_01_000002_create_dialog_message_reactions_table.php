<?php

use ErnestDefoe\GroupMessages\Database\Tables;
use Flarum\Database\Migration;

// Emoji reactions on dialog messages (group and direct dialogs). Until 2.3 this made
// dialog_message_reactions, a name fof/reactions 2.1.2 now uses for a table of its own: a new
// install makes group_messages_reactions straight away, and never touches fof's table.
// (2026_12_22_000000 moves an existing forum's table.)
return Migration::createTable(Tables::REACTIONS, [Tables::class, 'reactions']);
