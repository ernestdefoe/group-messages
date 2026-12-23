<?php

use ErnestDefoe\GroupMessages\Database\Tables;
use Flarum\Database\Migration;

// Reply references: a message can point at an earlier message in the same dialog. Until 2.3 this
// made dialog_message_replies, a name flarum/messages could well take for a feature of its own;
// a new install makes group_messages_replies. (2026_12_22_000000 moves an existing forum's table.)
// Quoting is a frontend-only composer action and needs no storage.
return Migration::createTable(Tables::REPLIES, fn ($table) => Tables::replies($table));
