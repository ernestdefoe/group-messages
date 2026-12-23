<?php

use ErnestDefoe\GroupMessages\Database\Tables;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

/*
 * Forums on Group Messages 2.2.1 or earlier: move our reactions and replies to their new names,
 * rows and all.
 *
 * The new table is made under its own name, so every key, index and sequence gets a name of its own
 * (never the old one, which fof/reactions 2.1.2's table now uses), the rows are copied, and the old
 * table is dropped only once every row is in the new one. Run again after breaking off, it carries on.
 *
 * Only a table that is OURS moves: one with all of $marks among its columns. fof/reactions'
 * dialog_message_reactions has dialog_message_id and reaction_id and is never read, renamed or dropped.
 */
$move = function (Builder $schema, string $old, string $new, array $marks, array $match, callable $define): void {
    if (! $schema->hasTable($old) || ! $schema->hasColumns($old, $marks)) {
        return;
    }

    if (! $schema->hasTable($new)) {
        $schema->create($new, fn (Blueprint $table) => $define($table, $schema));
    }

    $db = $schema->getConnection();

    // Rows copied before a break are skipped by the new table's keys.
    $db->table($old)->orderBy($match[0])->chunk(500, function ($rows) use ($db, $new) {
        $db->table($new)->insertOrIgnore($rows->map(fn ($row) => (array) $row)->all());
    });

    $missing = $db->table($old.' as o')
        ->whereNotExists(function (Query $query) use ($new, $match) {
            $query->select("n.$match[0]")->from($new.' as n');

            foreach ($match as $column) {
                $query->whereColumn("n.$column", "o.$column");
            }
        })
        ->count();

    if ($missing > 0) {
        throw new RuntimeException("Group Messages: $missing row(s) of $old did not reach $new, so $old was kept. Run `php flarum migrate` again.");
    }

    // Copied ids leave PostgreSQL's sequence behind; MySQL and SQLite move theirs on insert.
    if ($db->getDriverName() === 'pgsql' && $schema->hasColumn($new, 'id')) {
        $table = $db->getTablePrefix().$new;
        $db->statement("select setval(pg_get_serial_sequence(?, 'id'), coalesce((select max(id) from \"$table\"), 1), (select count(*) from \"$table\") > 0)", [$table]);
    }

    $schema->drop($old);
};

return [
    'up' => function (Builder $schema) use ($move) {
        $move($schema, Tables::OLD_REACTIONS, Tables::REACTIONS, ['message_id', 'reaction'], ['message_id', 'user_id', 'reaction'], [Tables::class, 'reactions']);
        $move($schema, Tables::OLD_REPLIES, Tables::REPLIES, ['message_id', 'reply_to_id'], ['message_id'], fn ($table) => Tables::replies($table));
    },
    'down' => function (Builder $schema) {
        // Deliberately nothing: the old names may belong to another extension by now, and removing
        // Group Messages drops the new tables through their create migrations.
    },
];
